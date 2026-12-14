<?php
/* Preenche dados do negócio, troca o marcador [SEU @] no site e cria o rascunho do ambiente pronto da sala de 45 m².
   Roda dentro do contêiner gilmara-admin (usa as mesmas funções do painel: versões e Evolução ficam registradas).
   Uso: php -- <whatsapp> <instagram> [--aplicar]   (sem --aplicar só mostra a prévia) */
declare(strict_types=1);
require '/var/www/html/lib.php'; require '/var/www/html/modulos.php'; require '/var/www/html/kits.php';
$GLOBALS['USUARIO'] = 'script configurar-negocio';
[$w, $i, $ap] = [preg_replace('/\D/', '', $argv[1] ?? ''), ltrim(trim($argv[2] ?? ''), '@'), in_array('--aplicar', $argv, true)];
if (!preg_match('/^55\d{10,11}$/', $w)) exit("ERRO: WhatsApp no formato 55+DDD+número, ex.: 5513999998888\n");
if (!preg_match('/^[A-Za-z0-9._]{1,30}$/', $i)) exit("ERRO: Instagram só o usuário, sem @ e sem link\n");
modulos_tabelas(); kits_tabelas();
$modelo = 'Sala compacta (apartamento de 45 m²)';
echo ($ap ? "== APLICANDO" : "== PRÉVIA (nada foi alterado; rode de novo com --aplicar)") . "\n";
echo "1. Configurações: neg_whatsapp " . (cfg('neg_whatsapp') ?: '(vazio)') . " -> $w | neg_instagram " . (cfg('neg_instagram') ?: '(vazio)') . " -> $i\n";
$oc = site_ocorrencias('[SEU @]');
echo "2. Site: '[SEU @]' -> '@$i' em " . ($oc ? implode(', ', array_map(fn($a, $n) => "$a ($n)", array_keys($oc), $oc)) : 'nenhum arquivo') . "\n";
foreach (array_keys($oc) as $a) foreach (file(caminho_site($a)) as $n => $l) if (($q = strpos($l, '[SEU @]')) !== false) echo "   $a:" . ($n + 1) . ": …" . trim(substr($l, max(0, $q - 60), 140)) . "…\n";
$existe = db()->query('SELECT id FROM kits WHERE titulo=' . db()->quote($modelo))->fetchColumn();
echo "3. Ambiente pronto: " . ($existe ? "rascunho '$modelo' já existe (#$existe), não cria outro" : "cria rascunho '$modelo' com " . count(KIT_MODELOS[$modelo][3]) . " itens (não publicado)") . "\n";
if (!$ap) exit(0);
cfg_gravar(['neg_whatsapp' => $w, 'neg_instagram' => $i]); evento('Configurações', 'Alterou', 'neg_whatsapp, neg_instagram (script)');
if ($oc) { $n = site_substituir('[SEU @]', '@' . $i); evento('Site', 'Substituiu', "“[SEU @]” → “@{$i}” ({$n} ocorrências, script)"); echo "   substituídas: $n\n"; }
if (!$existe) {
    [$amb, $est, $met, $itens] = KIT_MODELOS[$modelo];
    $sl = slug($modelo); $b = $sl; $k = 1;
    while (db()->query('SELECT 1 FROM kits WHERE slug=' . db()->quote($sl))->fetchColumn()) $sl = $b . '-' . ++$k;
    db()->prepare('INSERT INTO kits(slug,titulo,ambiente,estilo,metragem,resumo,publicado,criado_em,atualizado_em) VALUES(?,?,?,?,?,?,0,?,?)')->execute([$sl, $modelo, $amb, $est, $met, '', agora(), agora()]);
    $id = (int)db()->lastInsertId(); $st = db()->prepare('INSERT INTO kit_itens(kit_id,categoria,nome,adaptacao) VALUES(?,?,?,?)');
    foreach ($itens as [$c, $nm, $ad]) $st->execute([$id, $c, $nm, $ad]);
    evento('Ambientes', 'Criou a partir de modelo', "$modelo (script)"); echo "   rascunho criado: #$id\n";
}
echo "OK\n";
