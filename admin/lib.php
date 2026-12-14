<?php
declare(strict_types=1);
date_default_timezone_set('America/Sao_Paulo');

define('DADOS', getenv('ADMIN_DADOS') ?: '/var/www/dados_admin');
define('SITE_DIR', getenv('SITE_DIR') ?: '/var/www/site');
define('USERS_YML', getenv('USERS_YML') ?: '/authelia/users.yml');
define('GRUPO_ADMIN', getenv('GRUPO_ADMIN') ?: 'admins');
const STATUS = ['Lead', 'Proposta', 'Ativo', 'Concluído', 'Inativo'];
const ORIGENS = ['Indicação', 'Site', 'Formulário do site', 'Instagram', 'WhatsApp', 'Redes sociais', 'Evento', 'Outro'];
const TIPOS_ATEND = ['Reunião', 'Ligação', 'E-mail', 'WhatsApp', 'Entrega', 'Visita', 'Outro'];
const ARQ_EDITAVEIS = '/^(?:[a-z0-9-]+\.html|css\/[a-z0-9-]+\.css|js\/[a-z0-9-]+\.js|robots\.txt)$/';

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!is_dir(DADOS . '/anexos')) mkdir(DADOS . '/anexos', 0770, true);
    $pdo = new PDO('sqlite:' . DADOS . '/admin.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys=ON; PRAGMA journal_mode=WAL;');
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS clientes(
      id INTEGER PRIMARY KEY, nome TEXT NOT NULL, documento TEXT, segmento TEXT, porte TEXT,
      responsavel TEXT, telefone TEXT, email TEXT, cidade TEXT, uf TEXT,
      status TEXT NOT NULL DEFAULT 'Lead', origem TEXT, valor_proposta REAL, valor_contrato REAL,
      servico TEXT, inicio TEXT, fim TEXT, proximos_passos TEXT, criado_em TEXT, atualizado_em TEXT);
    CREATE TABLE IF NOT EXISTS atendimentos(
      id INTEGER PRIMARY KEY, cliente_id INTEGER NOT NULL REFERENCES clientes(id) ON DELETE CASCADE,
      data TEXT NOT NULL, tipo TEXT, resumo TEXT, anexo TEXT, autor TEXT, criado_em TEXT);
    CREATE TABLE IF NOT EXISTS eventos(
      id INTEGER PRIMARY KEY, quando TEXT, autor TEXT, area TEXT, acao TEXT, detalhe TEXT);
    CREATE TABLE IF NOT EXISTS versoes(
      id INTEGER PRIMARY KEY, arquivo TEXT NOT NULL, conteudo BLOB NOT NULL, autor TEXT, nota TEXT, quando TEXT);
    CREATE INDEX IF NOT EXISTS ix_atend_cli ON atendimentos(cliente_id, data);
    CREATE INDEX IF NOT EXISTS ix_eventos ON eventos(quando);
    CREATE INDEX IF NOT EXISTS ix_versoes ON versoes(arquivo, id);");
    return $pdo;
}

function agora(): string { return date('Y-m-d H:i:s'); }
function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function brl($v): string { return $v === null || $v === '' ? '—' : 'R$ ' . number_format((float)$v, 2, ',', '.'); }
function dtbr(?string $d): string {
    if (!$d) return '—';
    $t = strtotime($d);
    return $t ? date(strlen($d) > 10 ? 'd/m/Y H:i' : 'd/m/Y', $t) : h($d);
}

function evento(string $area, string $acao, string $detalhe = ''): void {
    db()->prepare('INSERT INTO eventos(quando,autor,area,acao,detalhe) VALUES(?,?,?,?,?)')
        ->execute([agora(), $GLOBALS['USUARIO'] ?? '?', $area, $acao, $detalhe]);
}

/* ---------- Sessão / CSRF ---------- */
function iniciar_sessao(): void {
    $https = ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    session_name('gg_admin');
    session_set_cookie_params(['path' => '/admin/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
function csrf_campo(): string { return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">'; }
function exigir_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400); exit('Formulário expirado. Volte e tente de novo.');
    }
}
function ir(string $q, string $msg = ''): never {
    if ($msg) $_SESSION['flash'] = $msg;
    header('Location: /admin/?' . $q, true, 303); exit;
}

/* ---------- Usuários (arquivo do Authelia) ---------- */
function usuarios_ler(): array {
    /* Aceita o formato gravado pelo painel (2/4 espaços) e o reescrito pelo Authelia (4/8 espaços, campos extras, listas em bloco). */
    $u = []; $atual = null; $indUser = null; $lista = null;
    if (!is_readable(USERS_YML)) return $u;
    foreach (file(USERS_YML, FILE_IGNORE_NEW_LINES) as $l) {
        if (trim($l) === '' || preg_match('/^\s*#/', $l)) continue;
        $ind = strlen($l) - strlen(ltrim($l, ' '));
        if ($ind === 0) { $atual = null; $lista = null; continue; }              // "users:"
        if ($indUser === null) $indUser = $ind;
        if ($ind === $indUser && preg_match('/^\s+([A-Za-z0-9._@-]+):\s*$/', $l, $m)) {
            $atual = $m[1]; $lista = null;
            $u[$atual] = ['displayname' => '', 'email' => '', 'password' => '', 'groups' => [], 'disabled' => false];
            continue;
        }
        if (!$atual || $ind <= $indUser) continue;
        if ($lista && preg_match('/^\s+-\s*(.+)$/', $l, $m)) { $u[$atual][$lista][] = trim($m[1], " \"'"); continue; }
        $lista = null;
        if (!preg_match('/^\s+([a-z_]+):\s*(.*)$/', $l, $m)) continue;
        [$k, $v] = [$m[1], trim($m[2])];
        if ($k === 'groups') {
            if ($v === '') { $lista = 'groups'; continue; }
            $v = trim($v, '[] ');
            $u[$atual]['groups'] = $v === '' ? [] : array_map(fn($g) => trim($g, " \"'"), explode(',', $v));
        } elseif ($k === 'disabled') {
            $u[$atual]['disabled'] = strtolower($v) === 'true';
        } elseif (in_array($k, ['displayname', 'email', 'password'], true)) {
            $u[$atual][$k] = (str_starts_with($v, '"') ? stripcslashes(substr($v, 1, -1)) : trim($v, "'"));
        }
    }
    return $u;
}
function yq(string $s): string { return '"' . addcslashes($s, "\"\\") . '"'; }
function usuarios_gravar(array $u): void {
    $o = "users:\n";
    foreach ($u as $nome => $d) {
        $o .= "  $nome:\n    displayname: " . yq($d['displayname']) . "\n    email: " . yq($d['email'])
            . "\n    password: " . yq($d['password']) . "\n    groups: [" . implode(', ', array_map('yq', $d['groups'])) . "]\n"
            . '    disabled: ' . ($d['disabled'] ? 'true' : 'false') . "\n";
    }
    copy(USERS_YML, DADOS . '/users.yml.bak');
    if (file_put_contents(USERS_YML, $o, LOCK_EX) === false) throw new RuntimeException('Não consegui gravar o arquivo de usuários.');
}

/* Usuário vem do Authelia (Remote-User); o grupo é conferido no próprio arquivo, não no cabeçalho. */
function exigir_admin(): string {
    $u = $_SERVER['HTTP_REMOTE_USER'] ?? '';
    $motivo = '';
    if ($u === '') $motivo = 'o login não informou o usuário (cabeçalho Remote-User ausente).';
    elseif (!is_readable(USERS_YML)) $motivo = 'o painel não consegue ler o arquivo de usuários.';
    else {
        $todos = usuarios_ler();
        if (!isset($todos[$u])) $motivo = "o usuário \"$u\" não está no arquivo de usuários.";
        elseif ($todos[$u]['disabled']) $motivo = "o usuário \"$u\" está desativado.";
        elseif (!in_array(GRUPO_ADMIN, $todos[$u]['groups'], true)) $motivo = "o usuário \"$u\" não está no grupo " . GRUPO_ADMIN . '.';
    }
    if ($motivo !== '') {
        error_log("painel 403: $motivo");
        http_response_code(403);
        exit('Acesso restrito a administradores. Motivo: ' . htmlspecialchars($motivo, ENT_QUOTES, 'UTF-8'));
    }
    return $u;
}

/* ---------- Arquivos do site ---------- */
function arquivos_site(): array {
    $l = [];
    foreach (['*.html', 'css/*.css', 'js/*.js', 'robots.txt'] as $p)
        foreach (glob(SITE_DIR . '/' . $p) ?: [] as $f) $l[] = substr($f, strlen(SITE_DIR) + 1);
    return array_values(array_filter($l, fn($f) => preg_match(ARQ_EDITAVEIS, $f)));
}
function caminho_site(string $rel): string {
    if (!preg_match(ARQ_EDITAVEIS, $rel)) throw new RuntimeException('Arquivo não permitido.');
    return SITE_DIR . '/' . $rel;
}
function guardar_versao(string $rel, string $nota): void {
    $f = caminho_site($rel);
    if (is_file($f)) db()->prepare('INSERT INTO versoes(arquivo,conteudo,autor,nota,quando) VALUES(?,?,?,?,?)')
        ->execute([$rel, file_get_contents($f), $GLOBALS['USUARIO'] ?? '?', $nota, agora()]);
}

/* Identidade visual do site: devolve o bloco :root de css/site.css (só variáveis --nome: valor) para o painel usar as mesmas cores e fontes. */
function identidade_css(): string {
    $css = @file_get_contents(SITE_DIR . '/css/site.css') ?: '';
    if (!preg_match('/:root\s*\{([^}]*)\}/', $css, $m)) return '';
    preg_match_all('/(--[a-z0-9-]+)\s*:\s*([^;{}<>]+);?/i', $m[1], $v, PREG_SET_ORDER);
    return ':root{' . implode('', array_map(fn($x) => $x[1] . ':' . trim($x[2]) . ';', $v)) . '}';
}
