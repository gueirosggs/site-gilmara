<?php
/* Ações (POST) de Configurações, Paleta, Substituir, Importar pedido e Assistente IA. Incluído por index.php. */
declare(strict_types=1);

switch ($p) {
case 'config':
    $grupo = $_POST['grupo'] ?? '';
    $v = array_intersect_key($_POST, PARAM_PADRAO);
    if ($grupo === 'negocio') {
        $v['neg_whatsapp'] = preg_replace('/\D/', '', $v['neg_whatsapp'] ?? '');
        if ($v['neg_whatsapp'] !== '' && !preg_match('/^55\d{10,11}$/', $v['neg_whatsapp'])) ir('p=config', 'WhatsApp: use DDI+DDD+número, ex.: 5513999998888.');
        $v['neg_instagram'] = ltrim(trim($v['neg_instagram'] ?? ''), '@');
        if ($v['neg_instagram'] !== '' && !preg_match('/^[A-Za-z0-9._]{1,30}$/', $v['neg_instagram'])) ir('p=config', 'Instagram: só o usuário, sem @ e sem link.');
        if (($v['neg_email'] ?? '') !== '' && !filter_var($v['neg_email'], FILTER_VALIDATE_EMAIL)) ir('p=config', 'E-mail de contato inválido.');
    }
    if ($grupo === 'parametros') {
        $lim = ['senha_min' => [8, 64], 'anexo_mb' => [1, 50], 'dias_vencimento' => [7, 180], 'ia_limite_mes' => [0, 5000]];
        foreach ($lim as $k => [$a, $b]) if (isset($v[$k]) && (!ctype_digit($v[$k]) || $v[$k] < $a || $v[$k] > $b)) ir('p=config', "Parâmetro {$k} fora da faixa {$a}–{$b}.");
        if (isset($v['ia_modelo']) && !isset(IA_MODELOS[$v['ia_modelo']])) ir('p=config', 'Modelo inválido.');
        if (isset($v['ia_esforco']) && !isset(IA_ESFORCOS[$v['ia_esforco']])) ir('p=config', 'Esforço inválido.');
    }
    $antes = array_combine(array_keys($v), array_map('cfg', array_keys($v)));
    cfg_gravar($v);
    $mud = array_keys(array_diff_assoc($v, $antes));
    evento('Configurações', 'Alterou', $mud ? implode(', ', $mud) : 'nada');
    /* Se um dado de contato mudou, sugere trocar o valor antigo no site (a pessoa confere antes) */
    foreach (['neg_instagram', 'neg_email'] as $k)
        if (in_array($k, $mud, true) && $antes[$k] !== '' && site_ocorrencias($antes[$k]))
            ir('p=config&busca=' . urlencode($antes[$k]) . '&troca=' . urlencode($v[$k]) . '#substituir', 'Configurações salvas. O valor antigo aparece no site: confira abaixo e substitua.');
    ir('p=config', 'Configurações salvas.');

case 'paleta':
    $novas = [];
    foreach ((array)($_POST['cor'] ?? []) as $k => $c) if (preg_match('/^--[a-z0-9-]+$/', (string)$k)) $novas[$k] = (string)$c;
    if (!empty($_POST['preset']) && isset(PALETAS[$_POST['preset']])) $novas = PALETAS[$_POST['preset']];
    $n = paleta_gravar($novas);
    evento('Site', 'Paleta', $n ? "$n cor(es) alterada(s)" . (!empty($_POST['preset']) ? ' — ' . $_POST['preset'] : '') : 'sem mudança');
    ir('p=config#paleta', $n ? "Paleta aplicada ($n cores). A versão anterior do site.css ficou em Evolução." : 'Nenhuma cor mudou.');

case 'substituir':
    $b = (string)($_POST['busca'] ?? ''); $t = (string)($_POST['troca'] ?? '');
    if (mb_strlen($b) < 3) ir('p=config#substituir', 'Busque pelo menos 3 caracteres.');
    $n = site_substituir($b, $t);
    evento('Site', 'Substituiu', "“{$b}” → “{$t}” ($n ocorrências)");
    ir('p=config#substituir', "$n ocorrência(s) substituída(s). Versões anteriores guardadas em Evolução.");

case 'importar_pedido':
    $txt = trim((string)($_POST['texto'] ?? ''));
    $d = ler_pedido($txt);
    if (count($d) < 3) ir('p=importar', 'Não reconheci o formato. Cole a mensagem completa gerada pelo formulário do site.');
    $nome = trim((string)($_POST['nome'] ?? '')) ?: ($d['nome'] ?? '');
    if ($nome === '') ir('p=importar', 'Informe o nome do cliente.');
    $rot = ['imovel' => 'Imóvel', 'ambientes' => 'Ambientes', 'estilos' => 'Estilos', 'quem' => 'Quem vai usar', 'nao_pode' => 'Não pode faltar',
        'enviar' => 'Pode enviar depois', 'inicio' => 'Início', 'contato' => 'Contato', 'obs' => 'Observações'];
    $brief = implode("\n", array_filter(array_map(fn($k) => isset($d[$k]) ? "{$rot[$k]}: {$d[$k]}" : '', array_keys($rot))));
    db()->prepare('INSERT INTO clientes(nome,telefone,email,cidade,status,origem,servico,investimento,briefing,proximos_passos,criado_em,atualizado_em) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$nome, trim((string)($_POST['telefone'] ?? '')) ?: ($d['telefone'] ?? null), $d['email'] ?? null, $d['cidade'] ?? null, 'Lead', 'Formulário do site',
            $d['apoio'] ?? null, $d['investimento'] ?? null, $brief, 'Responder o pedido de orçamento' . (isset($d['inicio']) ? " (início desejado: {$d['inicio']})" : ''), agora(), agora()]);
    $id = (int)db()->lastInsertId();
    db()->prepare('INSERT INTO atendimentos(cliente_id,data,tipo,resumo,autor,criado_em) VALUES(?,?,?,?,?,?)')
        ->execute([$id, date('Y-m-d'), 'WhatsApp', "Pedido de orçamento recebido pelo site:\n" . $txt, $USUARIO, agora()]);
    evento('Clientes', 'Importou pedido do site', $nome);
    ir("p=cliente&id=$id", 'Pedido importado como Lead. Confira os dados e responda pelo Assistente IA.');

case 'ia':
    $tarefa = (string)($_POST['tarefa'] ?? '');
    if (!isset(IA_TAREFAS[$tarefa])) ir('p=ia', 'Tarefa inválida.');
    $_SESSION['ia_form'] = $_POST;
    $rid = ia_gerar($tarefa, ia_montar_pedido($tarefa, $_POST));
    ir('p=ia&tarefa=' . $tarefa . '&r=' . $rid, 'Texto gerado. Revise antes de usar.');
}
