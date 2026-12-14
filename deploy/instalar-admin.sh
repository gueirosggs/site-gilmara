#!/bin/bash
# Instala/atualiza o painel administrativo do site Gilmara Rossetto na VPS.
# Uso: bash deploy/instalar-admin.sh [usuario_admin]   (padrão: gilmara)
# Não usa "set -e" de propósito: cada passo confere o resultado e, no Caddy, restaura o backup se falhar.
U=${1:-gilmara}
R=/srv/site-gilmara
A=/srv/authelia/config
C=/srv/borda/sites/cantin.caddy
TS=$(date +%F-%H%M%S)

echo "== 1. Pastas e permissões (www-data = 33)"
mkdir -p $R/dados_admin
chmod -R a+rX $R/admin   # umask da VPS (077) deixa o código ilegível para o Apache
chown -R 33:33 $R/dados_admin $R/public

echo "== 2. Usuário '$U' no grupo admins (arquivo do Authelia)"
cp $A/users.yml $A/users.yml.bak-$TS
docker run --rm -e USERS_YML=/u/users.yml -e ADMIN_DADOS=/tmp -v $A:/u -v $R/admin:/app:ro gg-php:8.3 php -r '
require "/app/lib.php"; $u = usuarios_ler();
if (!isset($u[$argv[1]])) { fwrite(STDERR, "USUARIO NAO ENCONTRADO: ".$argv[1]."\n"); exit(1); }
if (!in_array(GRUPO_ADMIN, $u[$argv[1]]["groups"], true)) $u[$argv[1]]["groups"][] = GRUPO_ADMIN;
usuarios_gravar($u); echo "grupos: ".implode(",", $u[$argv[1]]["groups"])."\n";' "$U" || { echo "PAROU: confira o nome do usuário"; exit 1; }
chown 33:33 $A/users.yml; chmod 600 $A/users.yml

echo "== 3. Authelia relê o arquivo de usuários sozinho (watch: true)"
grep -q 'watch: true' $A/configuration.yml || sed -i 's|file: {path: /config/users.yml,|file: {path: /config/users.yml, watch: true,|' $A/configuration.yml
grep -n 'users.yml' $A/configuration.yml
docker restart authelia >/dev/null; sleep 6; docker logs --tail 2 authelia

echo "== 4a. SDK da Anthropic (Assistente IA) em admin/vendor, versões travadas no composer.lock"
docker run --rm -v $R/admin:/app -w /app composer:2 install --no-dev --no-interaction --no-progress -q --ignore-platform-reqs \
  && chmod -R a+rX $R/admin/vendor && echo "sdk ok" || echo "SDK NAO INSTALADO (o painel funciona; só o Assistente IA fica desligado)"

echo "== 4b. Pasta de segredos (a chave da API fica em segredos/anthropic_api_key, dono www-data, modo 400)"
mkdir -p $R/segredos; chmod 700 $R/segredos; chown 33:33 $R/segredos
[ -s $R/segredos/anthropic_api_key ] && echo "chave presente" || echo "chave ausente (Assistente IA desligado até cadastrar)"

echo "== 4c. Contêiner gilmara-admin"
docker rm -f gilmara-admin >/dev/null 2>&1
docker run -d --name gilmara-admin --restart unless-stopped --network borda \
  -v $R/admin:/var/www/html:ro -v $R/dados_admin:/var/www/dados_admin \
  -v $R/public:/var/www/site -v $A/users.yml:/authelia/users.yml \
  -v $R/segredos:/run/segredos:ro gg-php:8.3 >/dev/null && echo "contêiner ok"

echo "== 5. Rota /admin no Caddy (backup + validação + restauração automática)"
if ! grep -q 'gilmara-admin' $C; then
  cp $C $C.bak-$TS
  perl -0pi -e 's/(gilmararossetto\.ggconsultoria\.org \{.*?)\n(\s*)reverse_proxy site-gilmara:8080/$1\n$2redir \/admin \/admin\/\n$2handle_path \/admin\/* {\n$2\treverse_proxy gilmara-admin:80\n$2}\n$2handle {\n$2\treverse_proxy site-gilmara:8080\n$2}/s' $C
  if docker exec borda-caddy caddy validate --config /etc/caddy/Caddyfile >/root/admin-caddy.log 2>&1; then
    docker exec borda-caddy caddy reload --config /etc/caddy/Caddyfile && echo "CADDY OK"
  else
    cp $C.bak-$TS $C; echo "CADDY FALHOU - RESTAURADO"; grep -i error /root/admin-caddy.log | tail -3
  fi
fi
grep -A14 gilmararossetto $C

echo "== 6. Teste"
sleep 3
echo "admin sem login (esperado 302): $(curl -s -o /dev/null -w %{http_code} https://gilmararossetto.ggconsultoria.org/admin/)"
echo "site sem login  (esperado 302): $(curl -s -o /dev/null -w %{http_code} https://gilmararossetto.ggconsultoria.org/)"
echo "admin direto no contêiner sem Remote-User (esperado 403): $(docker exec borda-caddy wget -qO- -S http://gilmara-admin/ 2>&1 | grep -o 'HTTP/1.1 [0-9]*' | head -1)"
