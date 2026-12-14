#!/bin/bash
# Uso: bash deploy/configurar-negocio.sh <whatsapp 55DDDNUMERO> <instagram ou -> [--aplicar]
# Sem --aplicar mostra só a prévia. Depois confere a chave da API (sem exibi-la).
cd "$(dirname "$0")" || exit 1
docker exec -i -u www-data gilmara-admin php -- "$@" < configurar-negocio.php
echo "== Chave da API do Assistente IA"
K=/srv/site-gilmara/segredos/anthropic_api_key
[ -f $K ] && echo "arquivo: $(stat -c '%U %a' $K), $(wc -c < $K) bytes" || echo "arquivo não existe"
docker exec gilmara-admin php -r 'echo is_readable("/run/segredos/anthropic_api_key") ? "painel lê a chave\n" : "painel NÃO lê a chave\n";'
