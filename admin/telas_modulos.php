<?php
/* Telas de Configurações, Sistema, Assistente IA e Importar pedido. Incluído por index.php (dentro do ob_start). */
declare(strict_types=1);

function campo(string $k, string $rot, string $tipo = 'text', string $ajuda = ''): string {
    return '<label><span>' . $rot . '</span><input type="' . $tipo . '" name="' . $k . '" value="' . h(cfg($k)) . '">' . ($ajuda ? '<small>' . $ajuda . '</small>' : '') . '</label>';
}
function escolha(string $k, string $rot, array $op): string {
    $o = ''; foreach ($op as $v => $r) $o .= '<option value="' . h($v) . '"' . (cfg($k) === $v ? ' selected' : '') . '>' . h($r) . '</option>';
    return '<label><span>' . $rot . '</span><select name="' . $k . '">' . $o . '</select></label>';
}

switch ($p) {
case 'config':
    echo '<h1>Configurações</h1><p class="ajuda">Tudo que muda aqui fica registrado em <a href="./?p=evolucao&area=Configurações">Evolução</a>. Mudanças no site guardam a versão anterior.</p>';
    echo '<div class="abas"><a href="#negocio">Dados do negócio</a><a href="#servicos">Serviços</a><a href="#paleta">Paleta do site</a><a href="#substituir">Localizar e substituir</a><a href="#parametros">Parâmetros</a></div>';

    echo '<form method="post" action="./?p=config" class="ficha" id="negocio">' . csrf_campo() . '<input type="hidden" name="grupo" value="negocio"><fieldset><legend>Dados do negócio</legend>'
        . campo('neg_nome', 'Nome de exibição') . campo('neg_profissao', 'Profissão') . campo('neg_area', 'Área de atendimento')
        . campo('neg_whatsapp', 'WhatsApp (DDI+DDD+número)', 'text', 'Ex.: 5513999998888 — usado no Assistente IA e nos links')
        . campo('neg_instagram', 'Instagram (só o usuário)', 'text', 'Sem @ e sem link') . campo('neg_email', 'E-mail de contato', 'email') . campo('neg_horario', 'Horário de atendimento')
        . '</fieldset><div class="acoes"><button class="btn">Salvar dados</button></div></form>';
    $pend = marcadores_pendentes();
    if ($pend) {
        echo '<section><h2>Marcadores esquecidos no site</h2><p class="ajuda">Textos entre colchetes que deviam ter sido trocados por dados reais.</p><ul class="lista">';
        foreach ($pend as $m => $arqs) echo '<li><b>' . h($m) . '</b> <span>' . h(implode(', ', array_map(fn($a, $n) => "$a ($n)", array_keys($arqs), $arqs))) . '</span> <a href="./?p=config&busca=' . urlencode($m) . '#substituir">Substituir…</a></li>';
        echo '</ul></section>';
    }

    echo '<form method="post" action="./?p=config" class="ficha" id="servicos">' . csrf_campo() . '<input type="hidden" name="grupo" value="servicos"><fieldset><legend>Catálogo de serviços</legend>'
        . '<label class="largo"><span>Um serviço por linha: <code>Nome | preço base</code> (o preço é opcional)</span><textarea name="servicos" rows="7">' . h(cfg('servicos')) . '</textarea>'
        . '<small>Aparece como sugestão no campo “Serviço contratado” do cliente. O Assistente IA só cita preços preenchidos aqui.</small></label>'
        . '</fieldset><div class="acoes"><button class="btn">Salvar serviços</button></div></form>';

    $pal = paleta_ler();
    echo '<section id="paleta"><h2>Paleta do site</h2>';
    if (!$pal) echo '<p class="vazio">Não encontrei o bloco :root em css/site.css.</p>';
    else {
        $bg = $pal['--bg'] ?? '#FFFFFF';
        echo '<p class="ajuda">Troca só as cores do bloco <code>:root</code> de css/site.css. O painel usa as mesmas cores, então muda junto. Contraste conforme WCAG 2.1, critério 1.4.3 (texto ≥ 4,5:1).</p>';
        echo '<form method="post" action="./?p=paleta" class="ficha">' . csrf_campo() . '<fieldset><legend>Cores atuais</legend>';
        foreach ($pal as $k => $v) {
            if (!preg_match('/^#[0-9a-f]{3,6}$/i', $v)) continue;
            $v6 = strlen($v) === 4 ? '#' . $v[1] . $v[1] . $v[2] . $v[2] . $v[3] . $v[3] : $v;
            $cr = in_array($k, ['--ink', '--muted', '--accent', '--accent-dark'], true) ? contraste($v6, $bg) : null;
            echo '<label><span>' . h($k) . '</span><input type="color" name="cor[' . h($k) . ']" value="' . h(strtolower($v6)) . '">'
                . ($cr !== null ? '<small class="' . ($cr < 4.5 ? 'alerta' : '') . '">contraste com o fundo ' . number_format($cr, 2, ',', '') . ':1' . ($cr < 4.5 ? ' — fraco para texto' : '') . '</small>' : '') . '</label>';
        }
        echo '</fieldset><div class="acoes"><button class="btn">Aplicar estas cores</button></div></form>';
        echo '<form method="post" action="./?p=paleta" class="paletas" onsubmit="return confirm(\'Aplicar esta paleta no site? A versão atual fica guardada.\')">' . csrf_campo();
        foreach (PALETAS as $nome => $cores) {
            $faltam = array_diff_key($cores, $pal);
            echo '<div class="pal"><b>' . h($nome) . '</b><div>';
            foreach ($cores as $k => $c) echo '<i style="background:' . h($c) . '" title="' . h("$k $c") . '"></i>';
            $t = contraste($cores['--ink'], $cores['--bg']); $m = contraste($cores['--muted'], $cores['--bg']); $a = contraste($cores['--accent'], $cores['--bg']);
            echo '</div><small>texto ' . number_format($t, 1, ',', '') . ':1 · secundário ' . number_format($m, 1, ',', '') . ':1' . ($m < 4.5 ? ' ⚠' : '') . ' · destaque ' . number_format($a, 1, ',', '') . ':1' . ($a < 4.5 ? ' ⚠' : '') . '</small>'
                . ($faltam ? '<small>Variáveis ausentes no site: ' . h(implode(', ', array_keys($faltam))) . '</small>' : '')
                . '<button class="btn sec" name="preset" value="' . h($nome) . '">Aplicar</button></div>';
        }
        echo '</form>';
        $fix = cores_fixas();
        if ($fix) echo '<p class="ajuda">Cores escritas direto no CSS (não mudam com a paleta; troque em “Localizar e substituir” se precisar): '
            . implode(' ', array_map(fn($c, $n) => '<code><i class="amostra" style="background:' . h($c) . '"></i>' . h($c) . ' ×' . $n . '</code>', array_keys(array_slice($fix, 0, 15)), array_slice($fix, 0, 15))) . '</p>';
    }
    echo '</section>';

    $busca = (string)($_GET['busca'] ?? ''); $troca = (string)($_GET['troca'] ?? '');
    echo '<section id="substituir"><h2>Localizar e substituir em todo o site</h2>'
        . '<form method="get" class="filtro"><input type="hidden" name="p" value="config"><input name="busca" value="' . h($busca) . '" placeholder="Texto a localizar" required><input name="troca" value="' . h($troca) . '" placeholder="Trocar por"><button class="btn sec">Localizar</button></form>';
    if ($busca !== '') {
        $oc = site_ocorrencias($busca);
        if (!$oc) echo '<p class="vazio">Nenhuma ocorrência.</p>';
        else {
            echo '<ul class="lista">' . implode('', array_map(fn($a, $n) => '<li>' . h($a) . '<span>' . $n . '×</span></li>', array_keys($oc), $oc)) . '</ul>';
            echo '<form method="post" action="./?p=substituir" onsubmit="return confirm(\'Substituir ' . array_sum($oc) . ' ocorrência(s)?\')">' . csrf_campo()
                . '<input type="hidden" name="busca" value="' . h($busca) . '"><input type="hidden" name="troca" value="' . h($troca) . '">'
                . '<button class="btn">Substituir “' . h($busca) . '” por “' . h($troca) . '” (' . array_sum($oc) . ')</button></form>';
        }
    }
    echo '</section>';

    echo '<form method="post" action="./?p=config" class="ficha" id="parametros">' . csrf_campo() . '<input type="hidden" name="grupo" value="parametros"><fieldset><legend>Parâmetros do sistema</legend>'
        . campo('senha_min', 'Tamanho mínimo de senha', 'number', '8 a 64') . campo('anexo_mb', 'Limite de anexo (MB)', 'number', '1 a 50')
        . campo('dias_vencimento', 'Alerta de vencimento (dias)', 'number', '7 a 180')
        . '</fieldset><fieldset><legend>Assistente IA</legend>'
        . escolha('ia_modelo', 'Modelo', IA_MODELOS) . escolha('ia_esforco', 'Esforço', IA_ESFORCOS)
        . campo('ia_limite_mes', 'Limite de pedidos por mês', 'number', '0 desliga o assistente; controla o custo')
        . '<p class="ajuda largo">Chave da API: ' . (ia_chave() !== '' ? '<b>configurada</b>' : '<b class="alerta">não configurada</b>') . ' (arquivo no servidor, nunca exibido aqui). SDK: ' . (ia_sdk() ? 'instalado' : '<b class="alerta">não instalado</b>') . '.</p>'
        . '</fieldset><div class="acoes"><button class="btn">Salvar parâmetros</button></div></form>';
    break;

case 'sistema':
    echo '<div class="topo"><h1>Sistema</h1><a class="btn" href="./?p=copia">Baixar cópia de segurança</a></div>';
    echo '<p class="ajuda">A cópia traz o banco do painel (clientes, atendimentos, versões, configurações) e os anexos, em .tar.gz. O site e o arquivo de usuários têm backup próprio no servidor.</p>';
    echo '<table><thead><tr><th>Verificação</th><th>Situação</th><th>Detalhe</th></tr></thead><tbody>';
    foreach (verificacoes() as [$n, $ok, $d]) echo '<tr><td>' . h($n) . '</td><td>' . ($ok ? '✅ ok' : '⚠️ atenção') . '</td><td><small>' . h($d) . '</small></td></tr>';
    echo '</tbody></table>';
    $cont = [];
    foreach (['clientes', 'atendimentos', 'versoes', 'eventos', 'ia_uso'] as $t) $cont[] = $t . ': ' . db()->query("SELECT COUNT(*) FROM $t")->fetchColumn();
    echo '<p class="ajuda">Registros — ' . h(implode(' · ', $cont)) . '</p>';
    $u = db()->query('SELECT quando, autor, tarefa, modelo, entrada, saida FROM ia_uso ORDER BY id DESC LIMIT 15')->fetchAll();
    echo '<section><h2>Últimos usos do Assistente IA</h2>' . ($u ? '<table><thead><tr><th>Quando</th><th>Quem</th><th>Tarefa</th><th>Modelo</th><th>Tokens (entrada/saída)</th></tr></thead><tbody>'
        . implode('', array_map(fn($r) => '<tr><td>' . dtbr($r['quando']) . '</td><td>' . h($r['autor']) . '</td><td>' . h(IA_TAREFAS[$r['tarefa']][0] ?? $r['tarefa']) . '</td><td>' . h($r['modelo']) . '</td><td>' . $r['entrada'] . ' / ' . $r['saida'] . '</td></tr>', $u)) . '</tbody></table>' : '<p class="vazio">Nenhum uso ainda.</p>') . '</section>';
    break;

case 'importar':
    echo '<div class="topo"><h1>Importar pedido do site</h1><a href="./?p=clientes">← Clientes</a></div>';
    echo '<p class="ajuda">Cole a mensagem que chegou pelo WhatsApp a partir do formulário de orçamento do site (começa com “Olá, Gilmara! Vim pelo seu site…”). O painel cria o cliente como <b>Lead</b>, preenche o briefing e registra a mensagem no histórico.</p>';
    echo '<form method="post" action="./?p=importar_pedido" class="ficha">' . csrf_campo() . '<fieldset><legend>Pedido</legend>'
        . '<label><span>Nome do cliente *</span><input name="nome" placeholder="Se a mensagem não trouxer o nome"></label><label><span>Telefone/WhatsApp</span><input name="telefone"></label>'
        . '<label class="largo"><span>Mensagem</span><textarea name="texto" rows="14" required></textarea></label></fieldset><div class="acoes"><button class="btn">Importar como Lead</button></div></form>';
    break;

case 'ia':
    $tarefa = isset(IA_TAREFAS[$_GET['tarefa'] ?? '']) ? $_GET['tarefa'] : ($_SESSION['ia_form']['tarefa'] ?? 'texto');
    $f = ($_SESSION['ia_form']['tarefa'] ?? '') === $tarefa ? $_SESSION['ia_form'] : [];
    $f += ['cliente_id' => $_GET['cliente_id'] ?? '', 'arquivo' => $_GET['arquivo'] ?? '', 'kit_id' => $_GET['kit_id'] ?? ''];
    $u = ia_uso_mes();
    echo '<div class="topo"><h1>Assistente IA</h1><small>' . $u['n'] . ' de ' . h(cfg('ia_limite_mes')) . ' pedidos neste mês · modelo ' . h(cfg('ia_modelo')) . '</small></div>';
    if (ia_chave() === '' || !ia_sdk()) echo '<div class="flash">O assistente ainda não está ativo: ' . (!ia_sdk() ? 'falta instalar o SDK; ' : '') . (ia_chave() === '' ? 'falta a chave da API.' : '') . ' Veja Configurações → Parâmetros.</div>';
    echo '<div class="abas">'; foreach (IA_TAREFAS as $k => [$r]) echo '<a href="./?p=ia&tarefa=' . $k . '"' . ($k === $tarefa ? ' class="on"' : '') . '>' . h($r) . '</a>'; echo '</div>';
    echo '<p class="ajuda">' . h(IA_TAREFAS[$tarefa][1]) . ' O assistente não inventa dados: o que faltar aparece como <code>[A CONFIRMAR]</code>. Revise sempre antes de publicar ou enviar.</p>';
    $t = fn($k, $rot, $rows = 3, $ph = '') => '<label class="largo"><span>' . $rot . '</span><textarea name="' . $k . '" rows="' . $rows . '" placeholder="' . h($ph) . '">' . h((string)($f[$k] ?? '')) . '</textarea></label>';
    $i = fn($k, $rot, $ph = '') => '<label><span>' . $rot . '</span><input name="' . $k . '" value="' . h((string)($f[$k] ?? '')) . '" placeholder="' . h($ph) . '"></label>';
    echo '<form method="post" action="./?p=ia" class="ficha" onsubmit="this.querySelector(\'button\').disabled=true;this.querySelector(\'button\').textContent=\'Gerando… (até 1 minuto)\'">' . csrf_campo() . '<input type="hidden" name="tarefa" value="' . $tarefa . '"><fieldset><legend>' . h(IA_TAREFAS[$tarefa][0]) . '</legend>';
    switch ($tarefa) {
    case 'lead':
        $cs = db()->query("SELECT id, nome, status FROM clientes ORDER BY (status='Lead') DESC, atualizado_em DESC LIMIT 200")->fetchAll();
        echo '<label><span>Cliente</span><select name="cliente_id" required><option value=""></option>' . implode('', array_map(fn($c) => '<option value="' . $c['id'] . '"' . ((string)$c['id'] === (string)$f['cliente_id'] ? ' selected' : '') . '>' . h($c['nome'] . ' — ' . $c['status']) . '</option>', $cs)) . '</select></label>';
        echo '<label><span>Canal</span><select name="canal">' . opcoes(['WhatsApp', 'E-mail'], (string)($f['canal'] ?? 'WhatsApp')) . '</select></label>';
        echo $t('objetivo', 'Objetivo da mensagem', 3, 'Ex.: agradecer o pedido, propor uma visita técnica na próxima semana e pedir a planta do imóvel');
        echo '<p class="ajuda largo">São enviados à API o primeiro nome, o briefing, o investimento e os 5 últimos atendimentos deste cliente (sem telefone, e-mail ou documento).</p>';
        break;
    case 'projeto':
        echo $i('ambiente', 'Ambiente / imóvel', 'Ex.: apartamento compacto, sala e cozinha integradas') . $i('metragem', 'Metragem', 'Ex.: 45 m²') . $i('local', 'Cidade / bairro', 'Ex.: Santos, Gonzaga')
            . $i('perfil', 'Quem mora', 'Ex.: casal jovem com um gato') . $i('estilo', 'Estilo', 'Ex.: contemporâneo aconchegante')
            . $t('desafio', 'Desafio do projeto', 2, 'Ex.: pouca circulação e falta de armazenamento')
            . $t('solucoes', 'Soluções adotadas', 3, 'Ex.: marcenaria sob medida, mesa extensível, espelho para ampliar')
            . $t('materiais', 'Materiais e cores', 2, 'Ex.: freijó, off-white, metais dourados escovados') . $t('objetivo', 'Observação (opcional)', 2);
        break;
    case 'pagina':
        echo '<label><span>Página</span><select name="arquivo" required>' . opcoes(array_values(array_filter(arquivos_site(), fn($a) => str_ends_with($a, '.html'))), (string)$f['arquivo']) . '</select></label>' . $t('objetivo', 'Foco da revisão (opcional)', 2, 'Ex.: deixar mais claro como contratar');
        break;
    case 'kit':
        kits_tabelas();
        $ks = db()->query('SELECT id, titulo FROM kits ORDER BY atualizado_em DESC')->fetchAll();
        echo '<label><span>Ambiente pronto</span><select name="kit_id" required><option value=""></option>' . implode('', array_map(fn($x) => '<option value="' . $x['id'] . '"' . ((string)$x['id'] === (string)($f['kit_id'] ?? $_GET['kit_id'] ?? '') ? ' selected' : '') . '>' . h($x['titulo']) . '</option>', $ks)) . '</select></label>' . $t('objetivo', 'Observação (opcional)', 2);
        break;
    case 'instagram':
        echo $t('texto', 'Sobre o post', 4, 'Ex.: render da sala de jantar do apartamento de 45 m², aparador em laca') . $t('objetivo', 'Observação (opcional)', 2);
        break;
    case 'texto':
        echo $t('objetivo', 'O que você quer', 3, 'Ex.: texto da seção Sobre, em primeira pessoa, até 120 palavras') . $t('texto', 'Texto atual (opcional)', 8);
        break;
    default:
        echo $t('texto', 'Pedido', 8);
    }
    echo '</fieldset><div class="acoes"><button class="btn">Gerar texto</button></div></form>';
    $r = (int)($_GET['r'] ?? 0);
    if ($r) {
        $res = db()->prepare('SELECT * FROM ia_uso WHERE id=?'); $res->execute([$r]); $res = $res->fetch();
        if ($res) echo '<section><h2>Resultado</h2><textarea id="ia-res" class="codigo" rows="16" readonly>' . h($res['resultado']) . '</textarea>'
            . '<p class="acoes"><button class="btn sec" type="button" onclick="navigator.clipboard.writeText(document.getElementById(\'ia-res\').value);this.textContent=\'Copiado ✓\'">Copiar</button> <small>' . h($res['modelo']) . ' · ' . $res['entrada'] . ' + ' . $res['saida'] . ' tokens</small></p></section>';
    }
    $hist = db()->prepare('SELECT id, quando, resultado FROM ia_uso WHERE tarefa=? ORDER BY id DESC LIMIT 10'); $hist->execute([$tarefa]);
    $hist = $hist->fetchAll();
    if ($hist) echo '<section><h2>Anteriores</h2><ul class="lista">' . implode('', array_map(fn($x) => '<li><a href="./?p=ia&tarefa=' . $tarefa . '&r=' . $x['id'] . '">' . dtbr($x['quando']) . '</a><p>' . h(mb_substr($x['resultado'], 0, 140)) . '…</p></li>', $hist)) . '</ul></section>';
    break;
}
