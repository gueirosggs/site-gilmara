<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
require __DIR__ . '/modulos.php';
require __DIR__ . '/kits.php';

iniciar_sessao();
$USUARIO = exigir_admin();
modulos_tabelas();
$p = $_GET['p'] ?? 'painel';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post) exigir_csrf();

/* ================= AÇÕES (POST) ================= */
try {
if ($post) switch ($p) {
case 'kit': case 'kit_modelo': case 'kit_item': case 'kit_item_excluir': case 'kit_excluir':
    kits_acao($p);
    break;
case 'config': case 'paleta': case 'substituir': case 'importar_pedido': case 'ia':
    require __DIR__ . '/acoes_modulos.php';
    break;
case 'cliente':
    $campos = ['nome','documento','segmento','porte','responsavel','telefone','email','cidade','uf','status','origem',
               'valor_proposta','valor_contrato','servico','inicio','fim','proximos_passos','briefing','investimento'];
    $v = [];
    foreach ($campos as $c) { $x = trim((string)($_POST[$c] ?? '')); $v[$c] = $x === '' ? null : $x; }
    foreach (['valor_proposta','valor_contrato'] as $c)
        if ($v[$c] !== null) $v[$c] = (float)str_replace(['.', ','], ['', '.'], preg_replace('/[^\d.,]/', '', $v[$c]));
    if (!$v['nome']) ir('p=cliente&id=' . (int)($_POST['id'] ?? 0), 'Informe o nome ou a razão social.');
    if (!in_array($v['status'], STATUS, true)) $v['status'] = 'Lead';
    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
        $ant = db()->query("SELECT status FROM clientes WHERE id=$id")->fetchColumn();
        $set = implode(',', array_map(fn($c) => "$c=?", $campos));
        db()->prepare("UPDATE clientes SET $set, atualizado_em=? WHERE id=?")->execute([...array_values($v), agora(), $id]);
        evento('Clientes', 'Editou', $v['nome'] . ($ant !== $v['status'] ? " (status: $ant → {$v['status']})" : ''));
    } else {
        $cols = implode(',', $campos);
        db()->prepare("INSERT INTO clientes($cols,criado_em,atualizado_em) VALUES(" . str_repeat('?,', count($campos)) . '?,?)')
            ->execute([...array_values($v), agora(), agora()]);
        $id = (int)db()->lastInsertId();
        evento('Clientes', 'Cadastrou', $v['nome']);
    }
    ir("p=cliente&id=$id", 'Cliente salvo.');

case 'cliente_excluir':
    $id = (int)$_POST['id'];
    $nome = db()->query("SELECT nome FROM clientes WHERE id=$id")->fetchColumn();
    foreach (db()->query("SELECT anexo FROM atendimentos WHERE cliente_id=$id AND anexo IS NOT NULL")->fetchAll() as $a)
        @unlink(DADOS . '/anexos/' . basename($a['anexo']));
    db()->prepare('DELETE FROM clientes WHERE id=?')->execute([$id]);
    evento('Clientes', 'Excluiu', (string)$nome);
    ir('p=clientes', 'Cliente excluído.');

case 'atendimento':
    $cid = (int)$_POST['cliente_id'];
    $anexo = null;
    if (!empty($_FILES['anexo']['name']) && $_FILES['anexo']['error'] === UPLOAD_ERR_OK) {
        if ($_FILES['anexo']['size'] > (int)cfg('anexo_mb') * 1024 * 1024) ir("p=cliente&id=$cid", 'Anexo acima de ' . cfg('anexo_mb') . ' MB.');
        $anexo = bin2hex(random_bytes(6)) . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', basename($_FILES['anexo']['name']));
        move_uploaded_file($_FILES['anexo']['tmp_name'], DADOS . '/anexos/' . $anexo);
    }
    $tipo = in_array($_POST['tipo'] ?? '', TIPOS_ATEND, true) ? $_POST['tipo'] : 'Outro';
    db()->prepare('INSERT INTO atendimentos(cliente_id,data,tipo,resumo,anexo,autor,criado_em) VALUES(?,?,?,?,?,?,?)')
        ->execute([$cid, $_POST['data'] ?: date('Y-m-d'), $tipo, trim((string)$_POST['resumo']), $anexo, $USUARIO, agora()]);
    $nome = db()->query("SELECT nome FROM clientes WHERE id=$cid")->fetchColumn();
    evento('Clientes', 'Registrou atendimento', "$nome — $tipo");
    ir("p=cliente&id=$cid", 'Atendimento registrado.');

case 'usuario':
    $us = usuarios_ler();
    $nome = strtolower(trim((string)$_POST['usuario']));
    if (!preg_match('/^[a-z0-9._-]{3,32}$/', $nome)) ir('p=usuarios', 'Usuário: 3 a 32 letras minúsculas, números, ponto, traço.');
    $novo = !isset($us[$nome]);
    $email = trim((string)$_POST['email']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) ir('p=usuarios&u=' . urlencode($nome), 'E-mail inválido.');
    $senha = (string)($_POST['senha'] ?? '');
    if ($novo && strlen($senha) < (int)cfg('senha_min')) ir('p=usuarios', 'Senha de pelo menos ' . cfg('senha_min') . ' caracteres para usuário novo.');
    if ($senha !== '' && strlen($senha) < (int)cfg('senha_min')) ir('p=usuarios&u=' . urlencode($nome), 'Senha de pelo menos ' . cfg('senha_min') . ' caracteres.');
    $d = $us[$nome] ?? ['password' => '', 'groups' => [], 'disabled' => false];
    $d['displayname'] = trim((string)$_POST['displayname']) ?: $nome;
    $d['email'] = $email;
    $d['groups'] = isset($_POST['admin']) ? [GRUPO_ADMIN] : [];
    $d['disabled'] = isset($_POST['desativado']);
    if ($nome === $USUARIO && ($d['disabled'] || !$d['groups'])) ir('p=usuarios&u=' . urlencode($nome), 'Você não pode tirar o próprio acesso de administrador.');
    if ($senha !== '') $d['password'] = password_hash($senha, PASSWORD_ARGON2ID);
    $us[$nome] = $d;
    usuarios_gravar($us);
    evento('Usuários', $novo ? 'Criou' : 'Editou', $nome . ($senha !== '' ? ' (senha definida)' : '') . ($d['disabled'] ? ' (desativado)' : ''));
    ir('p=usuarios', 'Usuário salvo. O Authelia aplica em até alguns segundos.');

case 'resetar_senha':
    $us = usuarios_ler(); $nome = (string)($_POST['usuario'] ?? '');
    if (!isset($us[$nome])) ir('p=usuarios', 'Usuário não encontrado.');
    $alfa = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $temp = ''; for ($i = 0; $i < 12; $i++) $temp .= $alfa[random_int(0, strlen($alfa) - 1)];
    $us[$nome]['password'] = password_hash($temp, PASSWORD_ARGON2ID);
    usuarios_gravar($us);
    evento('Usuários', 'Resetou senha', $nome);
    ir('p=usuarios&u=' . urlencode($nome), "Senha temporária de $nome: $temp — anote agora (não aparece de novo). A pessoa pode trocá-la em “Esqueceu a senha?”.");

case 'arquivo':
    $rel = (string)$_POST['arquivo'];
    $f = caminho_site($rel);
    $novo = str_replace("\r\n", "\n", (string)$_POST['conteudo']);
    if (is_file($f) && file_get_contents($f) === $novo) ir('p=arquivo&f=' . urlencode($rel), 'Nada mudou.');
    guardar_versao($rel, trim((string)$_POST['nota']) ?: 'Antes da edição');
    file_put_contents($f, $novo, LOCK_EX);
    evento('Site', 'Editou arquivo', $rel . (trim((string)$_POST['nota']) ? ' — ' . trim((string)$_POST['nota']) : ''));
    ir('p=arquivo&f=' . urlencode($rel), 'Arquivo salvo. A versão anterior ficou guardada.');

case 'restaurar':
    $v = db()->prepare('SELECT * FROM versoes WHERE id=?'); $v->execute([(int)$_POST['id']]); $v = $v->fetch();
    if (!$v) ir('p=evolucao', 'Versão não encontrada.');
    guardar_versao($v['arquivo'], 'Antes de restaurar a versão #' . $v['id']);
    file_put_contents(caminho_site($v['arquivo']), $v['conteudo'], LOCK_EX);
    evento('Site', 'Restaurou versão', "{$v['arquivo']} → #{$v['id']}");
    ir('p=arquivo&f=' . urlencode($v['arquivo']), 'Versão #' . $v['id'] . ' restaurada.');

case 'imagem':
    $ok = ['jpg','jpeg','png','webp','svg','gif'];
    $n = strtolower(preg_replace('/[^A-Za-z0-9._-]/', '_', basename((string)($_FILES['img']['name'] ?? ''))));
    if (!$n || !in_array(pathinfo($n, PATHINFO_EXTENSION), $ok, true) || ($_FILES['img']['error'] ?? 1) !== UPLOAD_ERR_OK)
        ir('p=site', 'Envie uma imagem JPG, PNG, WEBP, SVG ou GIF.');
    if (!is_dir(SITE_DIR . '/images')) mkdir(SITE_DIR . '/images', 0775, true);
    move_uploaded_file($_FILES['img']['tmp_name'], SITE_DIR . '/images/' . $n);
    evento('Site', 'Enviou imagem', "images/$n");
    ir('p=site', "Imagem enviada: images/$n");
}
} catch (Throwable $e) {
    error_log((string)$e);
    $_SESSION['flash'] = 'Erro: ' . $e->getMessage();
    header('Location: /admin/?p=' . urlencode($p), true, 303); exit;
}

if ($p === 'copia') baixar_copia();

/* Download de anexo */
if ($p === 'anexo') {
    $a = db()->prepare('SELECT anexo FROM atendimentos WHERE id=?'); $a->execute([(int)($_GET['id'] ?? 0)]);
    $arq = $a->fetchColumn();
    $f = $arq ? DADOS . '/anexos/' . basename($arq) : '';
    if (!$f || !is_file($f)) { http_response_code(404); exit('Anexo não encontrado.'); }
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . substr(basename($arq), 13) . '"');
    readfile($f); exit;
}

/* ================= TELAS ================= */
$flash = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);
$menu = ['painel' => 'Painel', 'clientes' => 'Clientes', 'ia' => 'Assistente IA', 'kits' => 'Ambientes prontos', 'site' => 'Conteúdo do site', 'evolucao' => 'Evolução', 'usuarios' => 'Usuários', 'config' => 'Configurações', 'sistema' => 'Sistema'];
$ativo = ['cliente' => 'clientes', 'importar' => 'clientes', 'kit' => 'kits', 'arquivo' => 'site', 'versao' => 'evolucao'][$p] ?? $p;
ob_start();

switch ($p) {
case 'kits': case 'kit':
    kits_tela($p);
    break;
case 'config': case 'sistema': case 'ia': case 'importar':
    require __DIR__ . '/telas_modulos.php';
    break;
default:
case 'painel':
    $porStatus = array_fill_keys(STATUS, 0);
    foreach (db()->query('SELECT status, COUNT(*) n FROM clientes GROUP BY status') as $r) $porStatus[$r['status']] = (int)$r['n'];
    $prop = db()->query("SELECT COUNT(*) n, COALESCE(SUM(valor_proposta),0) s FROM clientes WHERE status='Proposta'")->fetch();
    $ativos = db()->query("SELECT COUNT(*) n, COALESCE(SUM(valor_contrato),0) s FROM clientes WHERE status='Ativo'")->fetch();
    $vence = db()->query("SELECT id,nome,fim FROM clientes WHERE status='Ativo' AND fim BETWEEN date('now','localtime') AND date('now','localtime','+' || " . (int)cfg('dias_vencimento') . " || ' day') ORDER BY fim")->fetchAll();
    $passos = db()->query("SELECT id,nome,status,proximos_passos FROM clientes WHERE proximos_passos IS NOT NULL AND status IN ('Lead','Proposta','Ativo') ORDER BY atualizado_em DESC LIMIT 8")->fetchAll();
    $ult = db()->query('SELECT * FROM eventos ORDER BY id DESC LIMIT 12')->fetchAll();
    $total = array_sum($porStatus) ?: 1;
    echo '<h1>Painel</h1><div class="cards">';
    echo '<a class="card" href="./?p=clientes&status=Proposta"><span>Propostas em aberto</span><b>' . $prop['n'] . '</b><small>' . brl($prop['s']) . '</small></a>';
    echo '<a class="card" href="./?p=clientes&status=Ativo"><span>Contratos ativos</span><b>' . $ativos['n'] . '</b><small>' . brl($ativos['s']) . '</small></a>';
    echo '<div class="card"><span>Vencem em ' . cfg('dias_vencimento') . ' dias</span><b>' . count($vence) . '</b><small>contratos ativos</small></div>';
    echo '<a class="card" href="./?p=clientes"><span>Clientes</span><b>' . array_sum($porStatus) . '</b><small>no total</small></a></div>';
    echo '<div class="grade"><section><h2>Funil</h2>';
    foreach ($porStatus as $s => $n)
        echo '<a class="barra" href="./?p=clientes&status=' . urlencode($s) . '"><span>' . h($s) . '</span><i style="width:' . round($n / $total * 100) . '%"></i><b>' . $n . '</b></a>';
    echo '</section><section><h2>Vencimentos próximos</h2>';
    echo $vence ? '<ul class="lista">' . implode('', array_map(fn($c) => '<li><a href="./?p=cliente&id=' . $c['id'] . '">' . h($c['nome']) . '</a><span>' . dtbr($c['fim']) . '</span></li>', $vence)) . '</ul>' : '<p class="vazio">Nenhum nos próximos ' . cfg('dias_vencimento') . ' dias.</p>';
    echo '<h2>Próximos passos</h2>';
    echo $passos ? '<ul class="lista">' . implode('', array_map(fn($c) => '<li><a href="./?p=cliente&id=' . $c['id'] . '">' . h($c['nome']) . '</a><span class="tag">' . h($c['status']) . '</span><p>' . h($c['proximos_passos']) . '</p></li>', $passos)) . '</ul>' : '<p class="vazio">Sem pendências registradas.</p>';
    echo '</section></div><section><h2>Últimas atividades</h2>' . linha_tempo($ult) . '</section>';
    break;

case 'clientes':
    $q = trim((string)($_GET['q'] ?? '')); $st = (string)($_GET['status'] ?? '');
    $w = []; $a = [];
    if ($q !== '') { $w[] = '(nome LIKE ? OR documento LIKE ? OR responsavel LIKE ? OR email LIKE ? OR cidade LIKE ? OR servico LIKE ?)'; $a = array_fill(0, 6, "%$q%"); }
    if (in_array($st, STATUS, true)) { $w[] = 'status=?'; $a[] = $st; }
    $s = db()->prepare('SELECT * FROM clientes' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY atualizado_em DESC');
    $s->execute($a); $lista = $s->fetchAll();
    echo '<div class="topo"><h1>Clientes</h1><span><a class="btn sec" href="./?p=importar">Importar pedido do site</a> <a class="btn" href="./?p=cliente">+ Novo cliente</a></span></div>';
    echo '<form class="filtro"><input type="hidden" name="p" value="clientes"><input name="q" value="' . h($q) . '" placeholder="Buscar por nome, documento, contato, cidade, serviço">';
    echo '<select name="status"><option value="">Todos os status</option>' . opcoes(STATUS, $st) . '</select><button>Filtrar</button></form>';
    if (!$lista) { echo '<p class="vazio">Nenhum cliente encontrado.</p>'; break; }
    echo '<table><thead><tr><th>Cliente</th><th>Status</th><th>Serviço</th><th>Contato</th><th>Contrato</th><th>Fim</th><th>Atualizado</th></tr></thead><tbody>';
    foreach ($lista as $c)
        echo '<tr><td><a href="./?p=cliente&id=' . $c['id'] . '"><b>' . h($c['nome']) . '</b></a><br><small>' . h(trim(($c['cidade'] ?? '') . ' ' . ($c['uf'] ?? ''))) . '</small></td><td><span class="tag s-' . h(strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $c['status']))) . '">' . h($c['status']) . '</span></td><td>' . h($c['servico']) . '</td><td>' . h($c['responsavel']) . '<br><small>' . h($c['telefone']) . '</small></td><td>' . brl($c['valor_contrato']) . '</td><td>' . dtbr($c['fim']) . '</td><td><small>' . dtbr($c['atualizado_em']) . '</small></td></tr>';
    echo '</tbody></table>';
    break;

case 'cliente':
    $id = (int)($_GET['id'] ?? 0);
    $c = $id ? db()->query("SELECT * FROM clientes WHERE id=$id")->fetch() : [];
    if ($id && !$c) { echo '<p>Cliente não encontrado.</p>'; break; }
    $c = $c ?: ['status' => 'Lead'];
    echo '<div class="topo"><h1>' . ($id ? h($c['nome']) : 'Novo cliente') . '</h1><a href="./?p=clientes">← Clientes</a></div>';
    echo '<form method="post" class="ficha">' . csrf_campo() . '<input type="hidden" name="id" value="' . $id . '">';
    $grupos = [
        'Identificação' => [['nome', 'Nome ou razão social *'], ['documento', 'CPF/CNPJ'], ['segmento', 'Segmento'], ['porte', 'Porte']],
        'Contato' => [['responsavel', 'Responsável'], ['telefone', 'Telefone/WhatsApp'], ['email', 'E-mail', 'email'], ['cidade', 'Cidade'], ['uf', 'UF']],
        'Comercial' => [['status', 'Status', STATUS], ['origem', 'Origem', ORIGENS], ['investimento', 'Investimento informado pelo cliente'], ['valor_proposta', 'Valor da proposta (R$)'], ['valor_contrato', 'Valor do contrato (R$)']],
        'Projeto' => [['servico', 'Serviço contratado', 'servico'], ['inicio', 'Início', 'date'], ['fim', 'Fim', 'date'], ['briefing', 'Briefing (imóvel, ambientes, estilo, quem vai usar)', 'area'], ['proximos_passos', 'Próximos passos', 'area']],
    ];
    foreach ($grupos as $g => $cs) {
        echo "<fieldset><legend>$g</legend>";
        foreach ($cs as $f) {
            [$n, $rot] = $f; $t = $f[2] ?? 'text'; $val = $c[$n] ?? '';
            if (in_array($n, ['valor_proposta', 'valor_contrato'], true) && $val !== '' && $val !== null) $val = number_format((float)$val, 2, ',', '.');
            echo '<label' . ($t === 'area' ? ' class="largo"' : '') . '><span>' . $rot . '</span>';
            if (is_array($t)) echo '<select name="' . $n . '"><option value=""></option>' . opcoes($t, (string)$val) . '</select>';
            elseif ($t === 'servico') echo '<input name="servico" list="servicos" value="' . h((string)$val) . '"><datalist id="servicos">' . implode('', array_map(fn($s) => '<option value="' . h($s['nome']) . '">', servicos())) . '</datalist>';
            elseif ($t === 'area') echo '<textarea name="' . $n . '" rows="3">' . h((string)$val) . '</textarea>';
            else echo '<input type="' . $t . '" name="' . $n . '" value="' . h((string)$val) . '"' . ($n === 'nome' ? ' required' : '') . ($n === 'uf' ? ' maxlength="2"' : '') . '>';
            echo '</label>';
        }
        echo '</fieldset>';
    }
    echo '<div class="acoes"><button class="btn">Salvar</button></div></form>';
    if (!$id) break;
    echo '<p class="acoes"><a class="btn sec" href="./?p=ia&tarefa=lead&cliente_id=' . $id . '">✦ Redigir mensagem com o Assistente IA</a></p>';
    echo '<form method="post" action="./?p=cliente_excluir" onsubmit="return confirm(\'Excluir este cliente e todo o histórico?\')" class="excluir">' . csrf_campo() . '<input type="hidden" name="id" value="' . $id . '"><button class="perigo">Excluir cliente</button></form>';
    echo '<section><h2>Histórico de atendimentos</h2>';
    echo '<form method="post" enctype="multipart/form-data" action="./?p=atendimento" class="novo-atend">' . csrf_campo() . '<input type="hidden" name="cliente_id" value="' . $id . '">';
    echo '<input type="date" name="data" value="' . date('Y-m-d') . '"><select name="tipo">' . opcoes(TIPOS_ATEND, 'Reunião') . '</select>';
    echo '<textarea name="resumo" rows="2" placeholder="Resumo do atendimento" required></textarea><input type="file" name="anexo"><button class="btn">Registrar</button></form>';
    $at = db()->query("SELECT * FROM atendimentos WHERE cliente_id=$id ORDER BY data DESC, id DESC")->fetchAll();
    echo $at ? '<ol class="tempo">' . implode('', array_map(fn($a) => '<li><time>' . dtbr($a['data']) . '</time><b>' . h($a['tipo']) . '</b> <small>por ' . h($a['autor']) . '</small><p>' . nl2br(h($a['resumo'])) . '</p>' . ($a['anexo'] ? '<a href="./?p=anexo&id=' . $a['id'] . '">📎 ' . h(substr($a['anexo'], 13)) . '</a>' : '') . '</li>', $at)) . '</ol>' : '<p class="vazio">Nenhum atendimento registrado.</p>';
    echo '</section>';
    break;

case 'usuarios':
    $us = usuarios_ler(); $sel = (string)($_GET['u'] ?? ''); $d = $us[$sel] ?? null;
    echo '<h1>Usuários</h1><p class="ajuda">O login vale para o site e para este painel. Quem esquecer a senha usa “Esqueceu a senha?” na tela de login e recebe o link no e-mail cadastrado.</p>';
    echo '<table><thead><tr><th>Usuário (login)</th><th>Nome</th><th>E-mail</th><th>Perfil</th><th>Situação</th><th></th></tr></thead><tbody>';
    foreach ($us as $n => $u)
        echo '<tr' . ($u['disabled'] ? ' class="off"' : '') . '><td><b>' . h($n) . '</b></td><td>' . h($u['displayname']) . '</td><td>' . h($u['email']) . '</td><td>' . (in_array(GRUPO_ADMIN, $u['groups'], true) ? 'Administrador' : 'Acesso ao site') . '</td><td>' . ($u['disabled'] ? 'Desativado' : 'Ativo') . '</td><td><a href="./?p=usuarios&u=' . urlencode($n) . '">Editar</a></td></tr>';
    echo '</tbody></table>';
    echo '<form method="post" action="./?p=usuario" class="ficha"><fieldset><legend>' . ($d ? 'Editar ' . h($sel) : 'Novo usuário') . '</legend>' . csrf_campo();
    echo '<label><span>Usuário (login)</span><input name="usuario" value="' . h($sel) . '"' . ($d ? ' readonly' : ' required') . ' pattern="[a-z0-9._\-]{3,32}"></label>';
    echo '<label><span>Nome</span><input name="displayname" value="' . h($d['displayname'] ?? '') . '"></label>';
    echo '<label><span>E-mail (recuperação de senha)</span><input type="email" name="email" value="' . h($d['email'] ?? '') . '" required></label>';
    echo '<label><span>' . ($d ? 'Nova senha (deixe vazio para manter)' : 'Senha (mín. 10)') . '</span><input type="password" name="senha" autocomplete="new-password"' . ($d ? '' : ' required minlength="10"') . '></label>';
    echo '<label class="check"><input type="checkbox" name="admin"' . (!$d || in_array(GRUPO_ADMIN, $d['groups'], true) ? ($d ? ' checked' : '') : '') . '> Administrador (acessa este painel)</label>';
    echo '<label class="check"><input type="checkbox" name="desativado"' . (($d['disabled'] ?? false) ? ' checked' : '') . '> Desativado (bloqueia o login)</label>';
    echo '</fieldset><div class="acoes"><button class="btn">Salvar usuário</button>' . ($d ? ' <a href="./?p=usuarios">Cancelar</a>' : '') . '</div></form>';
    if ($d) echo '<form method="post" action="./?p=resetar_senha" onsubmit="return confirm(\'Gerar uma senha temporária para ' . h($sel) . '? A senha atual deixa de valer.\')">' . csrf_campo() . '<input type="hidden" name="usuario" value="' . h($sel) . '"><button class="perigo">Resetar senha (gerar temporária)</button></form>';
    break;

case 'site':
    echo '<h1>Conteúdo do site</h1><p class="ajuda">Toda edição guarda a versão anterior. Em <a href="./?p=evolucao">Evolução</a> dá para ver e restaurar qualquer versão.</p>';
    echo '<table><thead><tr><th>Arquivo</th><th>Tamanho</th><th>Alterado em</th><th>Versões</th><th></th></tr></thead><tbody>';
    $nv = []; foreach (db()->query('SELECT arquivo, COUNT(*) n FROM versoes GROUP BY arquivo') as $r) $nv[$r['arquivo']] = $r['n'];
    foreach (arquivos_site() as $f) {
        $abs = SITE_DIR . '/' . $f;
        echo '<tr><td><b>' . h($f) . '</b></td><td>' . number_format(filesize($abs) / 1024, 1, ',', '.') . ' KB</td><td>' . date('d/m/Y H:i', filemtime($abs)) . '</td><td>' . ($nv[$f] ?? 0) . '</td><td><a href="./?p=arquivo&f=' . urlencode($f) . '">Editar</a> · <a href="/' . h($f) . '" target="_blank">Ver</a></td></tr>';
    }
    echo '</tbody></table><section><h2>Imagens</h2><form method="post" enctype="multipart/form-data" action="./?p=imagem" class="filtro">' . csrf_campo() . '<input type="file" name="img" accept="image/*" required><button class="btn">Enviar imagem</button></form><div class="galeria">';
    foreach (glob(SITE_DIR . '/images/*') ?: [] as $i) { $r = 'images/' . basename($i); echo '<figure><img src="/' . h($r) . '" loading="lazy" alt=""><figcaption>' . h($r) . '</figcaption></figure>'; }
    echo '</div></section>';
    break;

case 'arquivo':
    $rel = (string)($_GET['f'] ?? '');
    $f = caminho_site($rel);
    $vs = db()->prepare('SELECT id,autor,nota,quando,LENGTH(conteudo) t FROM versoes WHERE arquivo=? ORDER BY id DESC LIMIT 30'); $vs->execute([$rel]);
    echo '<div class="topo"><h1>' . h($rel) . '</h1><span><a href="/' . h($rel) . '" target="_blank">Ver no site ↗</a> · <a href="./?p=site">← Conteúdo</a></span></div>';
    echo '<form method="post" class="editor">' . csrf_campo() . '<input type="hidden" name="arquivo" value="' . h($rel) . '">';
    echo '<textarea name="conteudo" spellcheck="false">' . h(is_file($f) ? file_get_contents($f) : '') . '</textarea>';
    echo '<div class="acoes"><input name="nota" placeholder="O que mudou? (vai para a Evolução)" class="nota"><button class="btn">Salvar</button></div></form>';
    echo '<section><h2>Versões anteriores</h2>' . tabela_versoes($vs->fetchAll(), false) . '</section>';
    break;

case 'versao':
    $v = db()->prepare('SELECT * FROM versoes WHERE id=?'); $v->execute([(int)($_GET['id'] ?? 0)]); $v = $v->fetch();
    if (!$v) { echo '<p>Versão não encontrada.</p>'; break; }
    $atual = is_file(caminho_site($v['arquivo'])) ? file_get_contents(caminho_site($v['arquivo'])) : '';
    echo '<div class="topo"><h1>Versão #' . $v['id'] . ' — ' . h($v['arquivo']) . '</h1><a href="./?p=arquivo&f=' . urlencode($v['arquivo']) . '">← Arquivo</a></div>';
    echo '<p class="ajuda">Guardada em ' . dtbr($v['quando']) . ' por ' . h($v['autor']) . ' — ' . h($v['nota']) . '</p>';
    echo '<h2>Diferenças para o arquivo atual</h2>' . diferencas($v['conteudo'], $atual);
    echo '<form method="post" action="./?p=restaurar" onsubmit="return confirm(\'Restaurar esta versão? A atual também fica guardada.\')">' . csrf_campo() . '<input type="hidden" name="id" value="' . $v['id'] . '"><button class="btn">Restaurar esta versão</button></form>';
    break;

case 'evolucao':
    $area = (string)($_GET['area'] ?? '');
    $s = db()->prepare('SELECT * FROM eventos' . ($area ? ' WHERE area=?' : '') . ' ORDER BY id DESC LIMIT 300'); $s->execute($area ? [$area] : []);
    echo '<h1>Evolução</h1><p class="ajuda">Linha do tempo de tudo o que foi feito no painel: clientes, usuários e mudanças no site.</p><div class="abas">';
    foreach (['' => 'Tudo', 'Site' => 'Site', 'Clientes' => 'Clientes', 'Usuários' => 'Usuários'] as $k => $r)
        echo '<a href="./?p=evolucao' . ($k ? '&area=' . urlencode($k) : '') . '"' . ($area === $k ? ' class="on"' : '') . '>' . $r . '</a>';
    echo '</div>' . linha_tempo($s->fetchAll());
    echo '<section><h2>Versões do site</h2>' . tabela_versoes(db()->query('SELECT id,arquivo,autor,nota,quando,LENGTH(conteudo) t FROM versoes ORDER BY id DESC LIMIT 50')->fetchAll(), true) . '</section>';
    break;
}
$conteudo = ob_get_clean();

/* ---------- Componentes ---------- */
function opcoes(array $l, string $sel): string {
    return implode('', array_map(fn($o) => '<option' . ($o === $sel ? ' selected' : '') . '>' . h($o) . '</option>', $l));
}
function linha_tempo(array $ev): string {
    if (!$ev) return '<p class="vazio">Nada registrado ainda.</p>';
    $o = ''; $dia = '';
    foreach ($ev as $e) {
        $d = substr($e['quando'], 0, 10);
        if ($d !== $dia) { $o .= ($dia ? '</ol>' : '') . '<h3 class="dia">' . dtbr($d) . '</h3><ol class="tempo">'; $dia = $d; }
        $o .= '<li><time>' . substr($e['quando'], 11, 5) . '</time><span class="tag">' . h($e['area']) . '</span> <b>' . h($e['acao']) . '</b> ' . h($e['detalhe']) . ' <small>— ' . h($e['autor']) . '</small></li>';
    }
    return $o . '</ol>';
}
function tabela_versoes(array $vs, bool $comArq): string {
    if (!$vs) return '<p class="vazio">Nenhuma versão guardada ainda.</p>';
    $o = '<table><thead><tr><th>#</th>' . ($comArq ? '<th>Arquivo</th>' : '') . '<th>Quando</th><th>Autor</th><th>Nota</th><th>Tamanho</th><th></th></tr></thead><tbody>';
    foreach ($vs as $v) $o .= '<tr><td>' . $v['id'] . '</td>' . ($comArq ? '<td>' . h($v['arquivo']) . '</td>' : '') . '<td>' . dtbr($v['quando']) . '</td><td>' . h($v['autor']) . '</td><td>' . h($v['nota']) . '</td><td>' . number_format($v['t'] / 1024, 1, ',', '.') . ' KB</td><td><a href="./?p=versao&id=' . $v['id'] . '">Comparar / restaurar</a></td></tr>';
    return $o . '</tbody></table>';
}
/* Diferença por linhas (LCS), limitada para arquivos grandes */
function diferencas(string $a, string $b): string {
    $x = explode("\n", $a); $y = explode("\n", $b);
    if ($a === $b) return '<p class="vazio">Idêntica ao arquivo atual.</p>';
    if (count($x) * count($y) > 4000000) return '<p class="vazio">Arquivo grande demais para comparar linha a linha.</p>';
    $n = count($x); $m = count($y); $L = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
    for ($i = $n - 1; $i >= 0; $i--) for ($j = $m - 1; $j >= 0; $j--)
        $L[$i][$j] = $x[$i] === $y[$j] ? $L[$i + 1][$j + 1] + 1 : max($L[$i + 1][$j], $L[$i][$j + 1]);
    $o = []; $i = $j = 0;
    while ($i < $n || $j < $m) {
        if ($i < $n && $j < $m && $x[$i] === $y[$j]) { $o[] = [' ', $x[$i]]; $i++; $j++; }
        elseif ($i < $n && ($j >= $m || $L[$i + 1][$j] >= $L[$i][$j + 1])) { $o[] = ['-', $x[$i++]]; }
        else { $o[] = ['+', $y[$j++]]; }
    }
    $html = ''; $ctx = 2;
    foreach ($o as $k => [$t, $l]) {
        $perto = false;
        for ($d = -$ctx; $d <= $ctx; $d++) if (isset($o[$k + $d]) && $o[$k + $d][0] !== ' ') { $perto = true; break; }
        if ($t !== ' ' || $perto) $html .= '<div class="d' . ($t === '+' ? 'a' : ($t === '-' ? 'r' : '')) . '">' . h($t . ' ' . $l) . '</div>';
    }
    return '<p class="ajuda"><span class="dr">− versão guardada</span> <span class="da">+ arquivo atual</span></p><pre class="diff">' . $html . '</pre>';
}
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Administração — <?= h($menu[$ativo] ?? 'Painel') ?></title>
<link rel="icon" href="/favicon.svg"><style><?= identidade_css() ?></style><link rel="stylesheet" href="assets/admin.css"></head>
<body><aside><a class="marca" href="./?p=painel"><img src="/favicon.svg" alt=""><span>Gilmara Rossetto<small>Administração</small></span></a><nav>
<?php foreach ($menu as $k => $r) echo '<a href="./?p=' . $k . '"' . ($ativo === $k ? ' class="on"' : '') . '>' . $r . '</a>'; ?>
</nav><div class="rodape"><a href="/" target="_blank">Ver site ↗</a><span><?= h($USUARIO) ?></span><a href="https://auth.ggconsultoria.org/logout">Sair</a></div></aside>
<main><?php if ($flash) echo '<div class="flash">' . h($flash) . '</div>'; echo $conteudo; ?></main></body></html>
