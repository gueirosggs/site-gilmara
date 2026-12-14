<?php
/* Ambientes prontos: kits de produtos (ex.: Shopee) montados e adaptados por ambiente, publicados como páginas do site
   em /ambientes/. Cada página leva ao WhatsApp para o serviço "kit adaptado ao seu espaço". Incluído por index.php. */
declare(strict_types=1);

const KIT_MODELOS = [
    'Home office compacto' => ['Home office', 'Contemporâneo funcional', 'até 6 m²', [
        ['Mobiliário', 'Mesa de trabalho até 1,00 m', 'Medir o nicho/canto; profundidade mínima de 50 cm para notebook'],
        ['Mobiliário', 'Cadeira com regulagem de altura e apoio lombar', 'Altura do assento compatível com a mesa (≈ 72–75 cm)'],
        ['Iluminação', 'Luminária de mesa LED com temperatura de cor ajustável', 'Posicionar do lado oposto à mão que escreve'],
        ['Armazenamento', 'Prateleira suspensa ou nicho', 'Conferir tipo de parede e bucha adequada'],
        ['Organização', 'Organizadores de cabos e de mesa', ''],
        ['Decoração', 'Quadro ou painel de cortiça', 'Na linha dos olhos de quem está sentado'],
        ['Decoração', 'Planta de folhagem (natural ou permanente)', 'Natural só se houver luz indireta'],
    ]],
    'Sala compacta (apartamento de 45 m²)' => ['Sala de estar', 'Aconchegante', '10–15 m²', [
        ['Mobiliário', 'Sofá de 2 lugares até 1,80 m', 'Deixar 60–80 cm de circulação'],
        ['Mobiliário', 'Mesa de centro ou lateral com tampo leve', 'Preferir peças com pés finos para ampliar visualmente'],
        ['Mobiliário', 'Rack ou painel suspenso', 'Libera o piso e facilita a limpeza'],
        ['Têxteis', 'Tapete 1,50 × 2,00 m', 'Os pés da frente do sofá sobre o tapete'],
        ['Têxteis', 'Cortina em tecido leve (tipo linho)', 'Instalar perto do teto para alongar o pé-direito'],
        ['Decoração', 'Espelho grande', 'Na parede que reflete a janela'],
        ['Iluminação', 'Luminária de piso', 'Luz quente (2700–3000 K) para a noite'],
        ['Têxteis', 'Almofadas em 3 tons da paleta', ''],
    ]],
    'Quarto de casal aconchegante' => ['Quarto de casal', 'Aconchegante', '9–12 m²', [
        ['Mobiliário', 'Cabeceira estofada', 'Conferir a largura da cama (casal 1,38 m / queen 1,58 m)'],
        ['Mobiliário', 'Mesas de cabeceira ou nichos suspensos', 'Altura próxima à do colchão'],
        ['Iluminação', 'Arandelas ou pendentes de cabeceira', 'Conferir ponto elétrico; há modelos com plugue'],
        ['Têxteis', 'Roupa de cama em percal ou algodão', ''],
        ['Têxteis', 'Cortina blackout', 'Medir o vão com sobra de 15–20 cm de cada lado'],
        ['Têxteis', 'Tapete lateral ou passadeira', ''],
        ['Decoração', 'Manta e almofadas', ''],
    ]],
    'Lavanderia organizada' => ['Lavanderia', 'Funcional', 'até 4 m²', [
        ['Armazenamento', 'Prateleiras sobre a máquina', 'Conferir altura da tampa aberta (máquina de abertura superior)'],
        ['Organização', 'Cestos para roupa e produtos', ''],
        ['Organização', 'Varal retrátil de parede', 'Medir o vão livre'],
        ['Organização', 'Ganchos para vassoura e rodo', ''],
    ]],
];

function kits_tabelas(): void {
    db()->exec("CREATE TABLE IF NOT EXISTS kits(id INTEGER PRIMARY KEY, slug TEXT UNIQUE, titulo TEXT NOT NULL, ambiente TEXT, estilo TEXT,
        metragem TEXT, resumo TEXT, imagem TEXT, publicado INTEGER DEFAULT 0, criado_em TEXT, atualizado_em TEXT);
      CREATE TABLE IF NOT EXISTS kit_itens(id INTEGER PRIMARY KEY, kit_id INTEGER NOT NULL REFERENCES kits(id) ON DELETE CASCADE,
        categoria TEXT, nome TEXT NOT NULL, link TEXT, preco REAL, qtd INTEGER DEFAULT 1, adaptacao TEXT, consultado_em TEXT);");
}
function slug(string $s): string {
    $s = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $s));
    return trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-') ?: 'ambiente';
}
function link_ok(string $u): bool { return $u === '' || (bool)preg_match('#^https://[^\s"<>]+$#', $u); }
function link_shopee(string $u): bool { return (bool)preg_match('#^https://([a-z0-9-]+\.)*(shopee\.com\.br|shope\.ee)/#i', $u); }
function kit_itens(int $id): array {
    $s = db()->prepare('SELECT * FROM kit_itens WHERE kit_id=? ORDER BY categoria, id'); $s->execute([$id]); return $s->fetchAll();
}
function kit_total(array $itens): float { return array_sum(array_map(fn($i) => (float)$i['preco'] * (int)$i['qtd'], $itens)); }
function imagens_site(): array {
    return array_map(fn($f) => 'images/' . basename($f), glob(SITE_DIR . '/images/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: []);
}

/* ---------- Publicação: páginas estáticas em SITE_DIR/ambientes ---------- */
function kit_pagina_css(): string {
    return '@font-face{font-family:"Cormorant Garamond";font-weight:500;src:url(/fonts/cormorant-garamond-latin-500-normal.woff2) format("woff2")}'
        . '@font-face{font-family:Inter;font-weight:400;src:url(/fonts/inter-latin-400-normal.woff2) format("woff2")}'
        . 'body{margin:0;background:var(--bg,#F6F2EC);color:var(--ink,#1F1B18);font:16px/1.6 var(--sans,Inter,sans-serif)}'
        . '.k{max-width:980px;margin:0 auto;padding:28px 20px 90px}.k a{color:var(--accent-dark,#743A24)}.volta{font-size:14px}'
        . 'h1,h2{font-family:var(--serif,"Cormorant Garamond",serif);font-weight:500;line-height:1.15}h1{font-size:44px;margin:.3em 0}'
        . '.meta{color:var(--muted,#5C534B);font-size:14px;letter-spacing:.04em;text-transform:uppercase}.capa{width:100%;max-height:520px;object-fit:cover;border-radius:14px}'
        . '.lista{display:grid;gap:10px}.it{background:#fff;border:1px solid var(--line,#DDD3C7);border-radius:12px;padding:14px 16px;display:grid;grid-template-columns:1fr auto;gap:4px 16px;align-items:center}'
        . '.it small{color:var(--muted,#5C534B);grid-column:1}.it .p{font-weight:600;text-align:right}.it a.b{grid-column:2;grid-row:1/span 2;justify-self:end}'
        . '.b{display:inline-block;background:var(--accent,#8F4A2F);color:#fff!important;text-decoration:none;padding:9px 18px;border-radius:99px;font-weight:600;font-size:14px}'
        . '.tot{display:flex;justify-content:space-between;font-size:18px;padding:14px 4px;border-top:2px solid var(--line,#DDD3C7);margin-top:8px}'
        . '.cta{background:var(--bg2,#EFE8DE);border-radius:16px;padding:22px;margin-top:28px}.cta .b{font-size:16px;padding:12px 24px}.av{font-size:13px;color:var(--muted,#5C534B)}'
        . '.cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:16px}.card{background:#fff;border:1px solid var(--line,#DDD3C7);border-radius:14px;overflow:hidden;text-decoration:none;color:inherit}'
        . '.card img{width:100%;height:180px;object-fit:cover;display:block;background:var(--bg2,#EFE8DE)}.card div{padding:12px 16px}.card h2{margin:0;font-size:26px}'
        . '.wpp{position:fixed;right:18px;bottom:18px;background:#1f8f4e;color:#fff!important;border-radius:99px;padding:12px 18px;font-weight:600;text-decoration:none;box-shadow:0 4px 14px rgba(0,0,0,.2)}'
        . '@media(max-width:600px){h1{font-size:34px}.it{grid-template-columns:1fr}.it a.b{grid-column:1;grid-row:auto;justify-self:start}.it .p{text-align:left}}';
}
function kit_html(string $titulo, string $corpo, string $desc): string {
    $w = cfg('neg_whatsapp');
    return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . h($titulo) . ' — ' . h(cfg('neg_nome')) . '</title><meta name="description" content="' . h(mb_substr($desc, 0, 155)) . '">'
        . '<link rel="icon" href="/favicon.svg"><link rel="stylesheet" href="/css/site.css"><style>' . kit_pagina_css() . '</style></head><body><main class="k">'
        . $corpo . '</main>'
        . ($w ? '<a class="wpp" href="https://wa.me/' . h($w) . '?text=' . rawurlencode('Olá, ' . explode(' ', cfg('neg_nome'))[0] . '! Vim pela página de ambientes prontos do seu site.') . '" target="_blank" rel="noopener">WhatsApp</a>' : '')
        . '</body></html>';
}
function kit_publicar_todos(): int {
    $dir = SITE_DIR . '/ambientes';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    foreach (glob($dir . '/*.html') ?: [] as $f) unlink($f);
    $kits = db()->query('SELECT * FROM kits WHERE publicado=1 ORDER BY atualizado_em DESC')->fetchAll();
    $nome1 = explode(' ', cfg('neg_nome'))[0]; $w = cfg('neg_whatsapp');
    $cards = '';
    foreach ($kits as $k) {
        $it = array_values(array_filter(kit_itens((int)$k['id']), fn($i) => $i['link'] !== null && $i['link'] !== '')); $tot = kit_total($it);  // só produtos com link vão ao site
        $datas = array_filter(array_column($it, 'consultado_em')); $data = $datas ? dtbr(max($datas)) : dtbr(substr($k['atualizado_em'], 0, 10));
        $lista = '';
        foreach ($it as $i) {
            $lista .= '<div class="it"><div><b>' . h($i['nome']) . '</b>' . ((int)$i['qtd'] > 1 ? ' × ' . (int)$i['qtd'] : '') . '</div>'
                . ($i['preco'] !== null ? '<div class="p">' . brl((float)$i['preco'] * (int)$i['qtd']) . '</div>' : '<div class="p"></div>')
                . '<small>' . h($i['categoria']) . ($i['adaptacao'] ? ' · ' . h($i['adaptacao']) : '') . '</small>'
                . ($i['link'] ? '<a class="b" href="' . h($i['link']) . '" target="_blank" rel="sponsored noopener">Ver produto</a>' : '') . '</div>';
        }
        $msg = "Olá, $nome1! Vi o ambiente pronto “{$k['titulo']}” no seu site e quero adaptá-lo ao meu espaço.";
        $corpo = '<a class="volta" href="./">← Todos os ambientes prontos</a><p class="meta">' . h(implode(' · ', array_filter([$k['ambiente'], $k['estilo'], $k['metragem']]))) . '</p>'
            . '<h1>' . h($k['titulo']) . '</h1>' . ($k['imagem'] ? '<img class="capa" src="/' . h($k['imagem']) . '" alt="' . h($k['titulo']) . '">' : '')
            . '<p>' . nl2br(h($k['resumo'])) . '</p><h2>Lista de compras</h2><div class="lista">' . $lista . '</div>'
            . ($tot > 0 ? '<div class="tot"><span>Total aproximado</span><b>' . brl($tot) . '</b></div>' : '')
            . '<p class="av">Preços consultados em ' . $data . ' e sujeitos a alteração pelas lojas. Alguns links podem gerar comissão para ' . h($nome1) . ', sem custo extra para você.</p>'
            . '<div class="cta"><h2>Quer este ambiente no seu espaço?</h2><p>Eu adapto a lista às medidas e à luz do seu ambiente, troco o que não couber e mostro como fica antes de você comprar.</p>'
            . ($w ? '<a class="b" href="https://wa.me/' . h($w) . '?text=' . rawurlencode($msg) . '" target="_blank" rel="noopener">Quero adaptar ao meu espaço</a>' : '') . '</div>';
        file_put_contents("$dir/{$k['slug']}.html", kit_html($k['titulo'], $corpo, $k['resumo'] ?: $k['titulo']));
        $cards .= '<a class="card" href="' . h($k['slug']) . '.html">' . ($k['imagem'] ? '<img src="/' . h($k['imagem']) . '" alt="" loading="lazy">' : '<img alt="">')
            . '<div><p class="meta">' . h($k['ambiente']) . '</p><h2>' . h($k['titulo']) . '</h2>' . ($tot > 0 ? '<small>Total aproximado ' . brl($tot) . '</small>' : '') . '</div></a>';
    }
    $idx = '<a class="volta" href="/">← Site</a><h1>Ambientes prontos</h1><p>Composições criadas por ' . h(cfg('neg_nome')) . ' com produtos fáceis de comprar on-line. Escolha um ambiente, veja a lista e, se quiser, peça a adaptação para as medidas da sua casa.</p>'
        . ($cards ? '<div class="cards">' . $cards . '</div>' : '<p>Em breve.</p>');
    file_put_contents("$dir/index.html", kit_html('Ambientes prontos', $idx, 'Ambientes prontos com lista de compras e adaptação ao seu espaço.'));
    return count($kits);
}

/* ---------- Ações ---------- */
function kits_acao(string $p): void {
    kits_tabelas();
    switch ($p) {
    case 'kit':
        $id = (int)($_POST['id'] ?? 0);
        $v = []; foreach (['titulo', 'ambiente', 'estilo', 'metragem', 'resumo', 'imagem'] as $c) $v[$c] = trim((string)($_POST[$c] ?? ''));
        if ($v['titulo'] === '') ir('p=kit&id=' . $id, 'Informe o título.');
        if ($v['imagem'] !== '' && !in_array($v['imagem'], imagens_site(), true)) $v['imagem'] = '';
        $v['publicado'] = isset($_POST['publicado']) ? 1 : 0;
        if ($id) {
            db()->prepare('UPDATE kits SET titulo=?,ambiente=?,estilo=?,metragem=?,resumo=?,imagem=?,publicado=?,atualizado_em=? WHERE id=?')->execute([...array_values($v), agora(), $id]);
        } else {
            $s = slug($v['titulo']); $n = 1; $base = $s;
            while (db()->query('SELECT 1 FROM kits WHERE slug=' . db()->quote($s))->fetchColumn()) $s = $base . '-' . ++$n;
            db()->prepare('INSERT INTO kits(slug,titulo,ambiente,estilo,metragem,resumo,imagem,publicado,criado_em,atualizado_em) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$s, ...array_values($v), agora(), agora()]);
            $id = (int)db()->lastInsertId();
        }
        $n = kit_publicar_todos();
        evento('Ambientes', $v['publicado'] ? 'Salvou e publicou' : 'Salvou (rascunho)', $v['titulo']);
        ir("p=kit&id=$id", "Ambiente salvo. Páginas publicadas: $n.");
    case 'kit_modelo':
        $m = (string)($_POST['modelo'] ?? '');
        if (!isset(KIT_MODELOS[$m])) ir('p=kits', 'Modelo inválido.');
        [$amb, $est, $met, $itens] = KIT_MODELOS[$m];
        $s = slug($m); $n = 1; $base = $s;
        while (db()->query('SELECT 1 FROM kits WHERE slug=' . db()->quote($s))->fetchColumn()) $s = $base . '-' . ++$n;
        db()->prepare('INSERT INTO kits(slug,titulo,ambiente,estilo,metragem,resumo,publicado,criado_em,atualizado_em) VALUES(?,?,?,?,?,?,0,?,?)')->execute([$s, $m, $amb, $est, $met, '', agora(), agora()]);
        $id = (int)db()->lastInsertId();
        $st = db()->prepare('INSERT INTO kit_itens(kit_id,categoria,nome,adaptacao) VALUES(?,?,?,?)');
        foreach ($itens as [$c, $nm, $ad]) $st->execute([$id, $c, $nm, $ad]);
        evento('Ambientes', 'Criou a partir de modelo', $m);
        ir("p=kit&id=$id", 'Modelo criado como rascunho. Agora cole os links e preços dos produtos escolhidos.');
    case 'kit_item':
        $kid = (int)($_POST['kit_id'] ?? 0); $iid = (int)($_POST['item_id'] ?? 0);
        $link = trim((string)($_POST['link'] ?? ''));
        if (!link_ok($link)) ir("p=kit&id=$kid", 'O link precisa começar com https://');
        $preco = trim((string)($_POST['preco'] ?? ''));
        $preco = $preco === '' ? null : (float)str_replace(['.', ','], ['', '.'], preg_replace('/[^\d.,]/', '', $preco));
        $v = [trim((string)($_POST['categoria'] ?? '')), trim((string)($_POST['nome'] ?? '')), $link, $preco, max(1, (int)($_POST['qtd'] ?? 1)), trim((string)($_POST['adaptacao'] ?? '')), $preco !== null ? date('Y-m-d') : null];
        if ($v[1] === '') ir("p=kit&id=$kid", 'Informe o nome do produto.');
        if ($iid) db()->prepare('UPDATE kit_itens SET categoria=?,nome=?,link=?,preco=?,qtd=?,adaptacao=?,consultado_em=COALESCE(?,consultado_em) WHERE id=? AND kit_id=?')->execute([...$v, $iid, $kid]);
        else db()->prepare('INSERT INTO kit_itens(categoria,nome,link,preco,qtd,adaptacao,consultado_em,kit_id) VALUES(?,?,?,?,?,?,?,?)')->execute([...$v, $kid]);
        db()->prepare('UPDATE kits SET atualizado_em=? WHERE id=?')->execute([agora(), $kid]);
        kit_publicar_todos();
        ir("p=kit&id=$kid", 'Produto salvo.' . ($link !== '' && !link_shopee($link) ? ' (Link de outra loja — tudo bem, só confira.)' : ''));
    case 'kit_item_excluir':
        $kid = (int)($_POST['kit_id'] ?? 0);
        db()->prepare('DELETE FROM kit_itens WHERE id=? AND kit_id=?')->execute([(int)($_POST['item_id'] ?? 0), $kid]);
        kit_publicar_todos();
        ir("p=kit&id=$kid", 'Produto removido.');
    case 'kit_excluir':
        $id = (int)($_POST['id'] ?? 0);
        $t = db()->query("SELECT titulo FROM kits WHERE id=$id")->fetchColumn();
        db()->prepare('DELETE FROM kits WHERE id=?')->execute([$id]);
        kit_publicar_todos();
        evento('Ambientes', 'Excluiu', (string)$t);
        ir('p=kits', 'Ambiente excluído.');
    }
}

/* ---------- Telas ---------- */
function kits_tela(string $p): void {
    kits_tabelas();
    if ($p === 'kits') {
        $ks = db()->query('SELECT k.*, (SELECT COUNT(*) FROM kit_itens WHERE kit_id=k.id) n, (SELECT COALESCE(SUM(preco*qtd),0) FROM kit_itens WHERE kit_id=k.id) t,
            (SELECT COUNT(*) FROM kit_itens WHERE kit_id=k.id AND (link IS NULL OR link=\'\')) sem FROM kits k ORDER BY atualizado_em DESC')->fetchAll();
        echo '<div class="topo"><h1>Ambientes prontos</h1><span><a class="btn sec" href="/ambientes/" target="_blank">Ver no site ↗</a> <a class="btn" href="./?p=kit">+ Novo ambiente</a></span></div>';
        echo '<p class="ajuda">Monte composições com produtos prontos (Shopee ou outra loja), adaptadas a cada tipo de ambiente. Cada ambiente publicado vira uma página em <code>/ambientes/</code> com a lista de compras, o total e um botão de WhatsApp para o serviço <b>“adaptar ao meu espaço”</b>. Links de afiliado são marcados como patrocinados.</p>';
        echo '<table><thead><tr><th>Ambiente</th><th>Situação</th><th>Produtos</th><th>Total</th><th>Atualizado</th></tr></thead><tbody>';
        foreach ($ks as $k) echo '<tr><td><a href="./?p=kit&id=' . $k['id'] . '"><b>' . h($k['titulo']) . '</b></a><br><small>' . h($k['ambiente']) . '</small></td><td>'
            . ($k['publicado'] ? '<span class="tag s-ativo">Publicado</span>' : '<span class="tag">Rascunho</span>') . '</td><td>' . $k['n'] . ($k['sem'] ? ' <small class="alerta">(' . $k['sem'] . ' sem link — não aparecem no site)</small>' : '') . '</td><td>' . brl($k['t']) . '</td><td><small>' . dtbr($k['atualizado_em']) . '</small></td></tr>';
        if (!$ks) echo '<tr><td colspan="5" class="vazio">Nenhum ambiente ainda. Comece por um modelo abaixo.</td></tr>';
        echo '</tbody></table><section><h2>Começar por um modelo</h2><p class="ajuda">Os modelos trazem as categorias de produto e as observações de adaptação (medidas, luz, circulação). Você escolhe os produtos e cola os links e preços.</p><form method="post" action="./?p=kit_modelo" class="paletas">' . csrf_campo();
        foreach (KIT_MODELOS as $m => [$amb, $est, $met, $it]) echo '<div class="pal"><b>' . h($m) . '</b><small>' . h("$amb · $est · $met") . ' · ' . count($it) . ' itens</small><button class="btn sec" name="modelo" value="' . h($m) . '">Criar rascunho</button></div>';
        echo '</form></section>';
        return;
    }
    $id = (int)($_GET['id'] ?? 0);
    $k = $id ? db()->query("SELECT * FROM kits WHERE id=$id")->fetch() : [];
    if ($id && !$k) { echo '<p>Ambiente não encontrado.</p>'; return; }
    $k = $k ?: ['titulo' => '', 'ambiente' => '', 'estilo' => '', 'metragem' => '', 'resumo' => '', 'imagem' => '', 'publicado' => 0];
    echo '<div class="topo"><h1>' . ($id ? h($k['titulo']) : 'Novo ambiente') . '</h1><span>' . ($id && $k['publicado'] ? '<a href="/ambientes/' . h($k['slug']) . '.html" target="_blank">Ver página ↗</a> · ' : '') . '<a href="./?p=kits">← Ambientes</a></span></div>';
    $in = fn($n, $r, $ph = '') => '<label><span>' . $r . '</span><input name="' . $n . '" value="' . h((string)$k[$n]) . '" placeholder="' . h($ph) . '"></label>';
    echo '<form method="post" action="./?p=kit" class="ficha">' . csrf_campo() . '<input type="hidden" name="id" value="' . $id . '"><fieldset><legend>Apresentação</legend>'
        . $in('titulo', 'Título *', 'Ex.: Home office em 4 m² por menos de R$ 1.500') . $in('ambiente', 'Ambiente', 'Ex.: Home office') . $in('estilo', 'Estilo') . $in('metragem', 'Metragem indicada', 'Ex.: até 6 m²')
        . '<label><span>Imagem de capa (render)</span><select name="imagem"><option value="">— sem imagem —</option>' . implode('', array_map(fn($i) => '<option' . ($i === $k['imagem'] ? ' selected' : '') . '>' . h($i) . '</option>', imagens_site())) . '</select><small>Envie o render em Conteúdo do site → Imagens</small></label>'
        . '<label class="largo"><span>Texto de apresentação</span><textarea name="resumo" rows="4">' . h((string)$k['resumo']) . '</textarea>'
        . ($id ? '<small><a href="./?p=ia&tarefa=kit&kit_id=' . $id . '">✦ Gerar texto com o Assistente IA</a></small>' : '') . '</label>'
        . '<label class="check"><input type="checkbox" name="publicado"' . ($k['publicado'] ? ' checked' : '') . '> Publicado no site</label></fieldset><div class="acoes"><button class="btn">Salvar ambiente</button></div></form>';
    if (!$id) return;
    $it = kit_itens($id);
    echo '<section><h2>Produtos</h2><table><thead><tr><th>Produto</th><th>Qtd</th><th>Preço un.</th><th>Subtotal</th><th>Adaptação</th><th></th></tr></thead><tbody>';
    foreach ($it as $i) echo '<tr><td><small>' . h($i['categoria']) . '</small><br><b>' . h($i['nome']) . '</b><br>' . ($i['link'] ? '<a href="' . h($i['link']) . '" target="_blank" rel="noopener">' . (link_shopee($i['link']) ? 'Shopee' : 'outra loja') . ' ↗</a>' : '<small class="alerta">sem link — não aparece no site</small>') . '</td><td>' . (int)$i['qtd'] . '</td><td>' . brl($i['preco']) . ($i['consultado_em'] ? '<br><small>em ' . dtbr($i['consultado_em']) . '</small>' : '') . '</td><td>' . ($i['preco'] !== null ? brl((float)$i['preco'] * (int)$i['qtd']) : '—') . '</td><td><small>' . h($i['adaptacao']) . '</small></td>'
        . '<td><a href="./?p=kit&id=' . $id . '&item=' . $i['id'] . '#item">Editar</a><form method="post" action="./?p=kit_item_excluir" onsubmit="return confirm(\'Remover?\')">' . csrf_campo() . '<input type="hidden" name="kit_id" value="' . $id . '"><input type="hidden" name="item_id" value="' . $i['id'] . '"><button class="perigo">Remover</button></form></td></tr>';
    echo '</tbody></table><p class="acoes"><b>Total aproximado: ' . brl(kit_total($it)) . '</b></p>';
    $e = []; foreach ($it as $i) if ((int)$i['id'] === (int)($_GET['item'] ?? 0)) $e = $i;
    $e += ['id' => 0, 'categoria' => '', 'nome' => '', 'link' => '', 'preco' => '', 'qtd' => 1, 'adaptacao' => ''];
    $pr = $e['preco'] !== '' && $e['preco'] !== null ? number_format((float)$e['preco'], 2, ',', '.') : '';
    echo '<form method="post" action="./?p=kit_item" class="ficha" id="item">' . csrf_campo() . '<input type="hidden" name="kit_id" value="' . $id . '"><input type="hidden" name="item_id" value="' . $e['id'] . '"><fieldset><legend>' . ($e['id'] ? 'Editar produto' : 'Adicionar produto') . '</legend>'
        . '<label><span>Categoria</span><input name="categoria" list="cats" value="' . h($e['categoria']) . '"><datalist id="cats"><option>Mobiliário<option>Iluminação<option>Têxteis<option>Decoração<option>Armazenamento<option>Organização</datalist></label>'
        . '<label><span>Produto *</span><input name="nome" value="' . h($e['nome']) . '" required></label>'
        . '<label class="largo"><span>Link (cole o link de afiliado da Shopee, se tiver)</span><input name="link" value="' . h($e['link']) . '" placeholder="https://s.shopee.com.br/..."></label>'
        . '<label><span>Preço unitário (R$)</span><input name="preco" value="' . h($pr) . '"><small>A data da consulta é registrada</small></label><label><span>Quantidade</span><input type="number" min="1" name="qtd" value="' . (int)$e['qtd'] . '"></label>'
        . '<label class="largo"><span>Como adaptar (medida, posição, alternativa)</span><input name="adaptacao" value="' . h($e['adaptacao']) . '"></label></fieldset><div class="acoes"><button class="btn">Salvar produto</button>' . ($e['id'] ? ' <a href="./?p=kit&id=' . $id . '#item">Cancelar</a>' : '') . '</div></form></section>';
    echo '<form method="post" action="./?p=kit_excluir" onsubmit="return confirm(\'Excluir este ambiente?\')" class="excluir">' . csrf_campo() . '<input type="hidden" name="id" value="' . $id . '"><button class="perigo">Excluir ambiente</button></form>';
}
