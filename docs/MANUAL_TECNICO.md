# Manual técnico — painel administrativo do site Gilmara Rossetto

## 1. Arquitetura
```
Navegador ─► Caddy (borda-caddy) ─► forward_auth ─► Authelia (login)
                │
                ├─ /admin/*  ─► gilmara-admin (PHP 8.3 + Apache, SQLite)
                └─ demais    ─► site-gilmara (nginx, arquivos estáticos)
```
- O Caddy só repassa a requisição depois que o Authelia aprova. O Authelia envia o cabeçalho `Remote-User`.
- O painel confere o grupo `admins` **no arquivo de usuários**, não no cabeçalho `Remote-Groups`, para não confiar em cabeçalho que o cliente possa forjar.
- Sem usuário válido e administrador, o painel responde 403.

## 2. Módulos
| Módulo | Função | Tabela/arquivo |
|---|---|---|
| Painel | propostas abertas, contratos ativos, vencimentos em 30 dias, funil por status, próximos passos, últimas atividades | `clientes`, `eventos` |
| Clientes | cadastro, busca, filtro por status, histórico de atendimentos com anexo (até 15 MB) | `clientes`, `atendimentos`, pasta `anexos/` |
| Usuários | criar, editar, desativar, trocar senha, resetar senha (gera temporária de 12 caracteres, mostrada uma vez), perfil administrador | `/srv/authelia/config/users.yml` |
| Conteúdo do site | editar HTML/CSS/JS do site, enviar imagens | `public/`, tabela `versoes` |
| Evolução | linha do tempo de todas as ações; versões do site com diferença linha a linha e restauração | `eventos`, `versoes` |

## 3. Catálogo de parâmetros
| Parâmetro | Onde | Valor padrão | Efeito |
|---|---|---|---|
| `ADMIN_DADOS` | env do contêiner | `/var/www/dados_admin` | pasta do banco `admin.sqlite`, anexos e backup do users.yml |
| `SITE_DIR` | env do contêiner | `/var/www/site` | pasta do site público editada pelo painel |
| `USERS_YML` | env do contêiner | `/authelia/users.yml` | arquivo de usuários do Authelia |
| `GRUPO_ADMIN` | env do contêiner | `admins` | grupo que dá acesso ao painel |
| `STATUS` | `admin/lib.php` | Lead, Proposta, Ativo, Concluído, Inativo | etapas do funil |
| `ORIGENS` | `admin/lib.php` | Indicação, Site, Redes sociais, Evento, Outro | origem do cliente |
| `TIPOS_ATEND` | `admin/lib.php` | Reunião, Ligação, E-mail, WhatsApp, Entrega, Visita, Outro | tipos de atendimento |
| `ARQ_EDITAVEIS` | `admin/lib.php` | `*.html`, `css/*.css`, `js/*.js`, `robots.txt` | arquivos que o editor aceita (bloqueia `../`) |
| limite de anexo | `admin/index.php` | 15 MB | tamanho máximo por anexo |
| senha mínima | `admin/index.php` | 10 caracteres | criação/troca de senha no painel |
| hash de senha | `admin/index.php` | Argon2id (`password_hash`) | formato aceito pelo Authelia |
| fuso horário | `admin/lib.php` | America/Sao_Paulo | datas gravadas e exibidas |
| `watch: true` | `/srv/authelia/config/configuration.yml` | ligado pelo instalador | Authelia relê usuários sem reiniciar |
| `policy` | `/srv/authelia/config/configuration.yml` | `one_factor` (temporário) | voltar para `two_factor` ao fim do desenvolvimento |

## 4. Banco de dados (`dados_admin/admin.sqlite`)
- `clientes`: id, nome, documento, segmento, porte, responsavel, telefone, email, cidade, uf, status, origem, valor_proposta, valor_contrato, servico, inicio, fim, proximos_passos, criado_em, atualizado_em
- `atendimentos`: id, cliente_id → clientes (apaga junto), data, tipo, resumo, anexo, autor, criado_em
- `eventos`: id, quando, autor, area (Site/Clientes/Usuários), acao, detalhe
- `versoes`: id, arquivo, conteudo, autor, nota, quando (versão **anterior** a cada edição)

O banco é criado automaticamente no primeiro acesso.

## 5. Segurança
- Toda ação POST exige token CSRF de sessão. O cookie é `HttpOnly`, `Secure` e `SameSite=Strict`, com caminho `/admin/`.
- Ninguém consegue tirar o próprio acesso de administrador nem se desativar.
- O editor só grava os arquivos que casam com `ARQ_EDITAVEIS`.
- Os anexos ficam fora da pasta pública e só são baixados pelo painel.
- Toda gravação do users.yml guarda antes uma cópia em `dados_admin/users.yml.bak`.

## 6. Operação
- **Instalar/atualizar:** `bash deploy/instalar-admin.sh gilmara`
- **Logs:** `docker logs gilmara-admin`
- **Backup:** copiar `dados_admin/` (ele entra no backup diário da VPS, previsto em `/usr/local/bin/cantin-backup.sh`)
- **Reverter uma página:** Evolução → versão → "Restaurar esta versão"
- **Voltar o Caddy:** `cp /srv/borda/sites/cantin.caddy.bak-<data> /srv/borda/sites/cantin.caddy` e depois `docker exec borda-caddy caddy reload --config /etc/caddy/Caddyfile`

## 7. Código-fonte
- `admin/lib.php`: configuração, banco, sessão/CSRF, leitura e gravação de usuários do Authelia, controle dos arquivos do site e versões.
- `admin/index.php`: ações (POST) e telas (Painel, Clientes, Cliente, Usuários, Conteúdo, Arquivo, Versão, Evolução), linha do tempo e diferença por LCS.
- `admin/assets/admin.css`: layout com menu lateral, responsivo.
- `deploy/instalar-admin.sh`: instalação idempotente na VPS.
