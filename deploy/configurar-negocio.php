<?php
/* Preenche WhatsApp/Instagram, limpa a área padrão antiga e cria o rascunho do ambiente pronto da sala de 45 m².
   Roda dentro do contêiner gilmara-admin (usa as mesmas funções do painel: versões e Evolução ficam registradas).
   Uso: php -- <whatsapp> <instagram ou -> [--aplicar]   (sem --aplicar só mostra a prévia) */
declare(strict_types=1);
require '/var/www/html/lib.php'; require '/var/www/html/modulos.php'; require '/var/www/html/kits.php';
$GLOBALS['USUARIO'] = 'script configurar-negocio';
[$w, $i, $ap] = [preg_replace('/\D/', '', $argv[1] ?? ''), ltrim(trim($argv[2] ?? ''), '@'), in_array('--aplicar', $argv, true)];
if ($i === '-') $i = '';
if (!preg_match('/^55\d{10,11}$/', $w)) exit("ERRO: WhatsApp no formato 55+DDD+número, ex.: 5513999998888\n");
if ($i !== '' && !preg_match('/^[A-Za-z0-9._]{1,30}$/', $i)) exit("ERRO: Instagram só o usuário, sem @ e sem link\n");
modulos_tabelas(); kits_tabelas();
$modelo = 'Sala compacta (apartamento de 45 m²)';
echo ($ap ? "== APLICANDO" : "== PRÉVIA (nada foi alterado; rode de novo com --aplicar)") . "\n";
$novo = ['neg_whatsapp' => $w] + ($i !== '' ? ['neg_instagram' => $i] : []);
$areaVelha = cfg('neg_area') === 'Santos e região';  // padrão antigo, suposto sem fonte
if ($areaVelha) $novo['neg_area'] = '';
foreach ($novo as $k => $v) echo "1. Configurações: $k " . (cfg($k) ?: '(vazio)') . ' -> ' . ($v ?: '(vazio)') . "\n";
if ($i === '') echo "   Instagram: não informado, fica como está (" . (cfg('neg_instagram') ?: 'vazio') . ")\n";
echo "2. Área de atendimento: " . ($areaVelha ? "limpa o padrão antigo 'Santos e região'" : 'atual: ' . (cfg('neg_area') ?: '(vazio)')) . " (preencha a real em Configurações)\n";
$existe = db()->query('SELECT id FROM kits WHERE titulo=' . db()->quote($modelo))->fetchColumn();
echo "3. Ambiente pronto: " . ($existe ? "rascunho '$modelo' já existe (#$existe), não cria outro" : "cria rascunho '$modelo' com " . count(KIT_MODELOS[$modelo][3]) . " itens (não publicado)") . "\n";
if (!$ap) exit(0);
cfg_gravar($novo); evento('Configurações', 'Alterou', implode(', ', array_keys($novo)) . ' (script)');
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
