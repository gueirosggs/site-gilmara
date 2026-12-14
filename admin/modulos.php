<?php
/* Módulos de configuração, paleta, importação de pedidos e Assistente IA.
   Todos os parâmetros estão catalogados em docs/MANUAL_TECNICO.md (seção 4). */
declare(strict_types=1);

/* ---------- Parâmetros (tabela config; valores padrão abaixo) ---------- */
const PARAM_PADRAO = [
    'neg_nome' => 'Gilmara Rossetto', 'neg_profissao' => 'Designer de Interiores', 'neg_area' => '',
    'neg_whatsapp' => '', 'neg_instagram' => '', 'neg_email' => '', 'neg_horario' => '',
    'senha_min' => '10', 'anexo_mb' => '15', 'dias_vencimento' => '30',
    'ia_modelo' => 'claude-opus-5-5', 'ia_esforco' => 'medium', 'ia_limite_mes' => '300',
    'servicos' => "Consultoria de decoração (visita)|\nProjeto por ambiente|\nProjeto de interiores completo (por m²)|\nRender 3D (por imagem)|\nAcompanhamento de obra (por visita)|",
];
const IA_MODELOS = ['claude-opus-5-5' => 'Claude Opus 5.5 (melhor texto)', 'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (mais barato)', 'claude-haiku-5-5' => 'Claude Haiku 5.5 (o mais barato)'];
const IA_ESFORCOS = ['low' => 'Baixo (rápido)', 'medium' => 'Médio', 'high' => 'Alto (mais cuidadoso)'];

function modulos_tabelas(): void {
    static $ok = false; if ($ok) return; $ok = true;
    $d = db();
    $d->exec("CREATE TABLE IF NOT EXISTS config(chave TEXT PRIMARY KEY, valor TEXT, atualizado_em TEXT, autor TEXT);
      CREATE TABLE IF NOT EXISTS ia_uso(id INTEGER PRIMARY KEY, quando TEXT, autor TEXT, tarefa TEXT, modelo TEXT,
        entrada INTEGER, saida INTEGER, pedido TEXT, resultado TEXT);");
    $cols = array_column($d->query('PRAGMA table_info(clientes)')->fetchAll(), 'name');
    foreach (['briefing' => 'TEXT', 'investimento' => 'TEXT'] as $c => $t)
        if (!in_array($c, $cols, true)) $d->exec("ALTER TABLE clientes ADD COLUMN $c $t");
}
function cfg(string $k): string {
    modulos_tabelas();
    static $cache = null;
    if ($cache === null) $cache = db()->query('SELECT chave, valor FROM config')->fetchAll(PDO::FETCH_KEY_PAIR);
    return (string)($cache[$k] ?? PARAM_PADRAO[$k] ?? '');
}
function cfg_gravar(array $v): void {
    modulos_tabelas();
    $st = db()->prepare('INSERT INTO config(chave,valor,atualizado_em,autor) VALUES(?,?,?,?)
        ON CONFLICT(chave) DO UPDATE SET valor=excluded.valor, atualizado_em=excluded.atualizado_em, autor=excluded.autor');
    foreach ($v as $k => $x) if (array_key_exists($k, PARAM_PADRAO)) $st->execute([$k, trim((string)$x), agora(), $GLOBALS['USUARIO'] ?? '?']);
}
/* Catálogo de serviços: uma linha "Nome|preço base" (preço opcional) */
function servicos(): array {
    $l = [];
    foreach (preg_split('/\R/', cfg('servicos')) as $ln) {
        [$n, $p] = array_pad(array_map('trim', explode('|', $ln, 2)), 2, '');
        if ($n !== '') $l[] = ['nome' => $n, 'preco' => $p];
    }
    return $l;
}

/* ---------- Paleta do site (bloco :root de css/site.css) ---------- */
const PALETAS = [
    'Atual (terracota)' => ['--bg' => '#F6F2EC', '--bg2' => '#EFE8DE', '--ink' => '#1F1B18', '--muted' => '#5C534B', '--line' => '#DDD3C7', '--accent' => '#8F4A2F', '--accent-dark' => '#743A24'],
    'Grafite, areia e dourado (briefing 17/11)' => ['--bg' => '#F4F1EA', '--bg2' => '#D8CCBB', '--ink' => '#414141', '--muted' => '#858585', '--line' => '#D8CCBB', '--accent' => '#B49A68', '--accent-dark' => '#8A7346'],
];
function paleta_ler(): array {
    $css = @file_get_contents(SITE_DIR . '/css/site.css') ?: '';
    if (!preg_match('/:root\s*\{([^}]*)\}/', $css, $m)) return [];
    preg_match_all('/(--[a-z0-9-]+)\s*:\s*([^;]+);/i', $m[1], $v, PREG_SET_ORDER);
    $o = []; foreach ($v as $x) $o[$x[1]] = trim($x[2]);
    return $o;
}
/* Troca só os valores de variáveis que já existem e são cores (#rgb/#rrggbb); o resto do CSS fica intacto. */
function paleta_gravar(array $novas): int {
    $rel = 'css/site.css'; $f = caminho_site($rel); $css = file_get_contents($f);
    $n = 0;
    $css = preg_replace_callback('/:root\s*\{([^}]*)\}/', function ($m) use ($novas, &$n) {
        $bloco = preg_replace_callback('/(--[a-z0-9-]+)(\s*:\s*)(#[0-9a-f]{3,8})(\s*;)/i', function ($v) use ($novas, &$n) {
            $novo = strtoupper($novas[$v[1]] ?? '');
            if (!preg_match('/^#[0-9A-F]{6}$/', $novo) || strcasecmp($novo, $v[3]) === 0) return $v[0];
            $n++; return $v[1] . $v[2] . $novo . $v[4];
        }, $m[1]);
        return ':root{' . $bloco . '}';
    }, $css, 1);
    if ($n) { guardar_versao($rel, 'Antes de mudar a paleta'); file_put_contents($f, $css); }
    return $n;
}
/* Cores escritas fora do :root (não mudam com a paleta) */
function cores_fixas(): array {
    $css = @file_get_contents(SITE_DIR . '/css/site.css') ?: '';
    $css = preg_replace('/:root\s*\{[^}]*\}/', '', $css, 1);
    preg_match_all('/#[0-9a-f]{6}\b|#[0-9a-f]{3}\b|rgba?\([^)]*\)/i', $css, $m);
    $c = array_count_values(array_map('strtolower', $m[0])); arsort($c);
    return $c;
}
/* Contraste WCAG 2.1 (critério 1.4.3: texto normal >= 4,5:1; texto grande >= 3:1) */
function contraste(string $a, string $b): float {
    $l = function (string $h): float {
        $h = ltrim($h, '#'); if (strlen($h) === 3) $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        $c = array_map(fn($i) => hexdec(substr($h, $i, 2)) / 255, [0, 2, 4]);
        $c = array_map(fn($x) => $x <= 0.03928 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4, $c);
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    };
    [$x, $y] = [$l($a), $l($b)];
    return round((max($x, $y) + 0.05) / (min($x, $y) + 0.05), 2);
}

/* ---------- Localizar e substituir em todo o site ---------- */
function site_ocorrencias(string $busca): array {
    $o = [];
    if ($busca === '') return $o;
    foreach (arquivos_site() as $rel) { $n = substr_count(file_get_contents(caminho_site($rel)), $busca); if ($n) $o[$rel] = $n; }
    return $o;
}
function site_substituir(string $busca, string $troca): int {
    $t = 0;
    foreach (site_ocorrencias($busca) as $rel => $n) {
        guardar_versao($rel, "Antes de substituir “" . mb_substr($busca, 0, 40) . "”");
        $f = caminho_site($rel); file_put_contents($f, str_replace($busca, $troca, file_get_contents($f))); $t += $n;
    }
    return $t;
}
/* Marcadores esquecidos no site, como [SEU @] ou [TELEFONE] */
function marcadores_pendentes(): array {
    $o = [];
    foreach (arquivos_site() as $rel) {
        if (!str_ends_with($rel, '.html')) continue;
        preg_match_all('/\[(?:SEU|SUA|SEUS|INSIRA|TELEFONE|EMAIL|E-MAIL|ENDERE[ÇC]O|NOME|CIDADE|WHATSAPP|INSTAGRAM)[^\]\n]{0,30}\]/u', file_get_contents(caminho_site($rel)), $m);
        foreach ($m[0] as $x) $o[$x][$rel] = ($o[$x][$rel] ?? 0) + 1;
    }
    return $o;
}

/* ---------- Importar pedido de orçamento (mensagem gerada pelo formulário do site) ---------- */
function ler_pedido(string $txt): array {
    $campos = ['nome' => 'Nome', 'telefone' => 'Telefone|WhatsApp|Celular', 'email' => 'E-mail|Email', 'cidade' => 'Cidade',
        'contato' => 'Contato', 'imovel' => 'Imóvel|Imovel', 'ambientes' => 'Ambientes', 'estilos' => 'Estilos', 'quem' => 'Quem vai usar',
        'nao_pode' => 'Não pode faltar[^:]*', 'enviar' => 'Posso enviar depois', 'apoio' => 'Apoio que procuro', 'inicio' => 'Início|Inicio',
        'investimento' => 'Investimento', 'obs' => 'Observações|Observacoes'];
    $r = [];
    foreach ($campos as $k => $re) if (preg_match('/^\s*(?:' . $re . ')\s*:\s*(.+)$/mui', $txt, $m)) $r[$k] = trim($m[1]);
    return $r;
}

/* ---------- Assistente IA (API da Anthropic, SDK oficial em admin/vendor) ---------- */
function ia_chave(): string {
    $f = getenv('ANTHROPIC_API_KEY_FILE') ?: '/run/segredos/anthropic_api_key';
    return is_readable($f) ? trim((string)file_get_contents($f)) : '';
}
function ia_sdk(): bool { return is_file(__DIR__ . '/vendor/autoload.php'); }
function ia_uso_mes(): array {
    modulos_tabelas();
    return db()->query("SELECT COUNT(*) n, COALESCE(SUM(entrada),0) e, COALESCE(SUM(saida),0) s FROM ia_uso WHERE quando >= '" . date('Y-m-01') . "'")->fetch();
}
const IA_TAREFAS = [
    'texto' => ['Texto do site', 'Escrever ou melhorar um texto de página (sobre, serviços, chamada).'],
    'projeto' => ['Descrição de projeto', 'Texto de portfólio a partir das informações reais do projeto.'],
    'lead' => ['Resposta a cliente', 'Mensagem de WhatsApp/e-mail para um cliente cadastrado.'],
    'kit' => ['Ambiente pronto', 'Apresentação de um ambiente pronto (kit de produtos) e dicas de adaptação.'],
    'instagram' => ['Legenda de Instagram', 'Legenda e hashtags para um post do portfólio.'],
    'pagina' => ['Revisar página do site', 'Lista de melhorias de texto, clareza e SEO de uma página.'],
    'livre' => ['Pedido livre', 'Qualquer outro pedido.'],
];
function ia_sistema(): string {
    $sv = implode('; ', array_map(fn($s) => $s['nome'] . ($s['preco'] !== '' ? ' (a partir de ' . $s['preco'] . ')' : ''), servicos()));
    return 'Você é o assistente de escrita de ' . cfg('neg_nome') . ', ' . cfg('neg_profissao') . (cfg('neg_area') !== '' ? ', que atende em ' . cfg('neg_area') : '') . '. Se precisar citar cidade ou região de atendimento e ela não estiver aqui, escreva [A CONFIRMAR: área de atendimento]. '
        . 'Serviços oferecidos: ' . $sv . ".\n"
        . "Regras:\n- Escreva em português do Brasil, tom sofisticado, acolhedor e direto, sem exageros nem clichês.\n"
        . "- Nunca invente fatos (metragens, prazos, preços, prêmios, clientes, depoimentos, formação). Quando faltar um dado, escreva [A CONFIRMAR: o que falta].\n"
        . "- Preços só os informados acima ou no pedido; caso contrário, convide para conversar sobre o orçamento.\n"
        . "- Entregue só o texto pedido, pronto para colar, sem comentários sobre o que você fez (exceto na revisão de página, que é uma lista).";
}
function ia_montar_pedido(string $t, array $in): string {
    switch ($t) {
    case 'lead':
        $c = db()->prepare('SELECT * FROM clientes WHERE id=?'); $c->execute([(int)($in['cliente_id'] ?? 0)]); $c = $c->fetch();
        if (!$c) throw new RuntimeException('Escolha um cliente.');
        $at = db()->prepare('SELECT data, tipo, resumo FROM atendimentos WHERE cliente_id=? ORDER BY data DESC LIMIT 5'); $at->execute([$c['id']]);
        $hist = implode("\n", array_map(fn($a) => "- {$a['data']} {$a['tipo']}: {$a['resumo']}", $at->fetchAll()));
        $primeiro = explode(' ', trim($c['nome']))[0];
        return "Escreva uma mensagem para o cliente {$primeiro} (status: {$c['status']}; serviço de interesse: {$c['servico']}; investimento informado: {$c['investimento']}).\n"
            . "Briefing do cliente:\n{$c['briefing']}\nPróximos passos anotados: {$c['proximos_passos']}\nÚltimos contatos:\n{$hist}\n\nObjetivo da mensagem: " . ($in['objetivo'] ?? '') . "\nCanal: " . ($in['canal'] ?? 'WhatsApp');
    case 'pagina':
        $rel = (string)($in['arquivo'] ?? '');
        $html = file_get_contents(caminho_site($rel));
        $txt = trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace(['#<(script|style)\b.*?</\1>#si', '/<[^>]+>/'], ['', ' '], $html))));
        preg_match('#<title>(.*?)</title>#si', $html, $ti); preg_match('#<meta name="description" content="([^"]*)"#i', $html, $de);
        return "Revise a página {$rel} do site. Título: " . ($ti[1] ?? '(sem título)') . ". Descrição: " . ($de[1] ?? '(sem descrição)') . ".\n"
            . "Texto visível:\n" . mb_substr($txt, 0, 30000) . "\n\nDevolva: 1) até 8 melhorias priorizadas (o que trocar, por quê, texto sugerido); 2) título e meta descrição sugeridos (até 60 e 155 caracteres). Observação: " . ($in['objetivo'] ?? '');
    case 'projeto':
        $f = ['ambiente' => 'Ambiente/imóvel', 'metragem' => 'Metragem', 'local' => 'Cidade/bairro', 'perfil' => 'Perfil dos moradores', 'estilo' => 'Estilo', 'desafio' => 'Desafio', 'solucoes' => 'Soluções', 'materiais' => 'Materiais e cores'];
        $l = []; foreach ($f as $k => $r) if (trim($in[$k] ?? '') !== '') $l[] = "$r: " . trim($in[$k]);
        return "Escreva o texto de portfólio deste projeto (título curto + 2 a 3 parágrafos + lista de destaques). Dados reais:\n" . implode("\n", $l) . "\nObservação: " . ($in['objetivo'] ?? '');
    case 'kit':
        kits_tabelas();
        $k = db()->prepare('SELECT * FROM kits WHERE id=?'); $k->execute([(int)($in['kit_id'] ?? 0)]); $k = $k->fetch();
        if (!$k) throw new RuntimeException('Escolha um ambiente.');
        $it = implode("\n", array_map(fn($i) => "- {$i['categoria']}: {$i['nome']}" . ($i['preco'] !== null ? ' (R$ ' . number_format((float)$i['preco'] * (int)$i['qtd'], 2, ',', '.') . ')' : '') . ($i['adaptacao'] ? " — {$i['adaptacao']}" : ''), kit_itens((int)$k['id'])));
        return "Escreva o texto de apresentação de um 'ambiente pronto' (composição com produtos comprados on-line). Ambiente: {$k['ambiente']}; estilo: {$k['estilo']}; metragem indicada: {$k['metragem']}; título atual: {$k['titulo']}.\nProdutos:\n$it\n\n"
            . "Entregue: 1) 3 opções de título curto e atraente; 2) apresentação de até 90 palavras (sensação do ambiente e para quem serve); 3) 3 dicas práticas para adaptar ao espaço de quem compra; 4) uma frase convidando para o serviço de adaptação ao espaço do cliente. Observação: " . ($in['objetivo'] ?? '');
    case 'texto':
        return "Objetivo: " . ($in['objetivo'] ?? '') . "\nTexto atual (pode estar vazio):\n" . ($in['texto'] ?? '');
    case 'instagram':
        return "Escreva uma legenda de Instagram (até 120 palavras, com chamada para orçamento" . (cfg('neg_whatsapp') ? ' pelo WhatsApp' : '') . ") e 8 a 12 hashtags relevantes para a região. Sobre o post: " . ($in['texto'] ?? '') . "\nObservação: " . ($in['objetivo'] ?? '');
    default:
        return (string)($in['texto'] ?? '');
    }
}
/* Gera o texto, registra em ia_uso e devolve o id do registro */
function ia_gerar(string $tarefa, string $pedido): int {
    if (!ia_sdk()) throw new RuntimeException('SDK da Anthropic não instalado (rode deploy/instalar-admin.sh).');
    $chave = ia_chave();
    if ($chave === '') throw new RuntimeException('Chave da API não configurada (veja Configurações → Parâmetros).');
    $u = ia_uso_mes();
    if ($u['n'] >= (int)cfg('ia_limite_mes')) throw new RuntimeException('Limite mensal de pedidos ao Assistente IA atingido (' . cfg('ia_limite_mes') . '). Ajuste em Configurações.');
    require_once __DIR__ . '/vendor/autoload.php';
    $cli = new \Anthropic\Client(apiKey: $chave);
    try {
        $msg = $cli->beta->messages->create(
            model: cfg('ia_modelo'),
            maxTokens: 8000,
            system: ia_sistema(),
            messages: [['role' => 'user', 'content' => $pedido]],
            outputConfig: ['effort' => cfg('ia_esforco')],
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );
    } catch (\Anthropic\Core\Exceptions\AuthenticationException $e) {
        throw new RuntimeException('A chave da API foi recusada. Confira o arquivo da chave.');
    } catch (\Anthropic\Core\Exceptions\RateLimitException $e) {
        throw new RuntimeException('Muitos pedidos seguidos à API. Tente de novo em um minuto.');
    } catch (\Anthropic\Core\Exceptions\APIStatusException $e) {
        throw new RuntimeException('A API respondeu com erro: ' . $e->getMessage());
    } catch (\Anthropic\Core\Exceptions\APIConnectionException $e) {
        throw new RuntimeException('Sem conexão com a API da Anthropic.');
    }
    if ($msg->stopReason === 'refusal') throw new RuntimeException('O modelo recusou este pedido. Reformule o texto.');
    $txt = '';
    foreach ($msg->content as $b) if ($b->type === 'text') $txt .= $b->text;
    if ($msg->stopReason === 'max_tokens') $txt .= "\n\n[Resposta cortada no limite de tamanho]";
    db()->prepare('INSERT INTO ia_uso(quando,autor,tarefa,modelo,entrada,saida,pedido,resultado) VALUES(?,?,?,?,?,?,?,?)')
        ->execute([agora(), $GLOBALS['USUARIO'] ?? '?', $tarefa, $msg->model, $msg->usage->inputTokens, $msg->usage->outputTokens, $pedido, trim($txt)]);
    $id = (int)db()->lastInsertId();
    evento('IA', 'Assistente', IA_TAREFAS[$tarefa][0] ?? $tarefa);
    return $id;
}

/* ---------- Sistema: verificações e cópia de segurança ---------- */
function verificacoes(): array {
    $uy = @stat(USERS_YML);
    $livre = @disk_free_space(DADOS);
    $u = ia_uso_mes();
    return [
        ['PHP ' . PHP_VERSION, version_compare(PHP_VERSION, '8.2', '>='), 'Versão mínima 8.2'],
        ['SQLite (pdo_sqlite)', extension_loaded('pdo_sqlite'), ''],
        ['Pasta de dados gravável', is_writable(DADOS), DADOS],
        ['Espaço livre', $livre !== false && $livre > 1e9, $livre !== false ? number_format($livre / 1e9, 1, ',', '.') . ' GB' : '?'],
        ['Banco de dados', is_file(DADOS . '/admin.sqlite'), number_format((@filesize(DADOS . '/admin.sqlite') ?: 0) / 1024, 0, ',', '.') . ' KB'],
        ['Site gravável (edição pelo painel)', is_writable(SITE_DIR . '/css'), SITE_DIR],
        ['Arquivo de usuários legível', is_readable(USERS_YML), $uy ? 'dono uid ' . $uy['uid'] . ', inode ' . $uy['ino'] : 'sem acesso'],
        ['SDK da Anthropic instalado', ia_sdk(), 'admin/vendor'],
        ['Chave da API configurada', ia_chave() !== '', 'arquivo segredos/anthropic_api_key'],
        ['Uso do Assistente IA no mês', $u['n'] < (int)cfg('ia_limite_mes'), $u['n'] . ' de ' . cfg('ia_limite_mes') . ' pedidos · ' . number_format($u['e'] + $u['s'], 0, ',', '.') . ' tokens'],
    ];
}
/* Gera .tar.gz com cópia consistente do banco (VACUUM INTO) + anexos e envia para download */
function baixar_copia(): never {
    $tmp = sys_get_temp_dir() . '/copia-' . bin2hex(random_bytes(4));
    mkdir($tmp);
    db()->exec("VACUUM INTO '" . $tmp . "/admin.sqlite'");
    $tar = $tmp . '/painel-gilmara-' . date('Ymd-His') . '.tar';
    $p = new PharData($tar);
    $p->addFile($tmp . '/admin.sqlite', 'admin.sqlite');
    foreach (glob(DADOS . '/anexos/*') ?: [] as $f) $p->addFile($f, 'anexos/' . basename($f));
    $p->compress(Phar::GZ);
    $gz = $tar . '.gz';
    evento('Sistema', 'Cópia de segurança', 'baixada');
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="' . basename($gz) . '"');
    header('Content-Length: ' . filesize($gz));
    readfile($gz);
    array_map('unlink', glob($tmp . '/*')); rmdir($tmp);
    exit;
}
