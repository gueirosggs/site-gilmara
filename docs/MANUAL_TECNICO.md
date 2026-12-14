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
| `ORIGENS` | `admin/lib.php` | Indicação, Site, Formulário do site, Instagram, WhatsApp, Redes sociais, Evento, Outro | origem do cliente |
| `TIPOS_ATEND` | `admin/lib.php` | Reunião, Ligação, E-mail, WhatsApp, Entrega, Visita, Outro | tipos de atendimento |
| `ARQ_EDITAVEIS` | `admin/lib.php` | `*.html`, `css/*.css`, `js/*.js`, `robots.txt` | arquivos que o editor aceita (bloqueia `../`) |
| `anexo_mb` | Configurações → Parâmetros (tabela `config`) | 15 (faixa 1–50) | tamanho máximo por anexo, em MB |
| `senha_min` | Configurações → Parâmetros | 10 (faixa 8–64) | tamanho mínimo de senha no painel |
| `dias_vencimento` | Configurações → Parâmetros | 30 (faixa 7–180) | janela do card “Vencem em N dias” |
| `ia_modelo` | Configurações → Parâmetros | `claude-opus-5-5` (opções: `claude-sonnet-5-5`, `claude-haiku-5-5`) | modelo do Assistente IA |
| `ia_esforco` | Configurações → Parâmetros | `medium` (`low`, `medium`, `high`) | profundidade de raciocínio/custo por pedido (`output_config.effort`) |
| `ia_limite_mes` | Configurações → Parâmetros | 300 (0 desliga) | pedidos ao assistente por mês civil; trava de custo |
| `neg_nome`, `neg_profissao`, `neg_area` | Configurações → Dados do negócio | Gilmara Rossetto / Designer de Interiores / (vazio: área não entra no prompt; o assistente marca [A CONFIRMAR]) | usados no prompt do assistente e nas páginas de Ambientes prontos |
| `neg_whatsapp` | Configurações → Dados do negócio | vazio; formato `55DDDNÚMERO` validado | botões de WhatsApp das páginas `/ambientes/` |
| `neg_instagram`, `neg_email`, `neg_horario` | Configurações → Dados do negócio | vazio | dados de contato; ao mudar, o painel oferece substituir o valor antigo no site |
| `servicos` | Configurações → Serviços | 5 serviços, sem preço | uma linha `Nome \| preço base`; sugestões no cliente; o assistente só cita preços daqui |
| `PALETAS` | `admin/modulos.php` | Atual (terracota); Grafite, areia e dourado (briefing de 17/11) | paletas prontas para o `:root` de `css/site.css` |
| `KIT_MODELOS` | `admin/kits.php` | Home office, Sala compacta 45 m², Quarto de casal, Lavanderia | modelos de Ambientes prontos (categorias + observações de adaptação) |
| `ANTHROPIC_API_KEY_FILE` | env do contêiner | `/run/segredos/anthropic_api_key` | arquivo da chave da API (montado só leitura de `/srv/site-gilmara/segredos`) |
| `ANTHROPIC_BASE_URL` | env do contêiner (opcional) | API oficial | só para testes com API simulada |
| beta `server-side-fallback-2026-07-01` + `fallbacks: "default"` | `admin/modulos.php` | ligado | se o modelo recusar por política, a API tenta o modelo reserva padrão |
| `max_tokens` do assistente | `admin/modulos.php` | 8000 | tamanho máximo da resposta |
| hash de senha | `admin/index.php` | Argon2id (`password_hash`) | formato aceito pelo Authelia |
| fuso horário | `admin/lib.php` | America/Sao_Paulo | datas gravadas e exibidas |
| `watch: true` | `/srv/authelia/config/configuration.yml` | ligado pelo instalador | Authelia relê usuários sem reiniciar |
| `policy` | `/srv/authelia/config/configuration.yml` | `one_factor` (temporário) | voltar para `two_factor` ao fim do desenvolvimento |

## 2.1 Módulos novos (dez/2026)

- **Configurações** (`?p=config`): dados do negócio; catálogo de serviços; paleta do site (troca só as cores do `:root` de `css/site.css`, guarda a versão anterior e mostra o contraste WCAG 2.1, critério 1.4.3); lista de cores fixas fora do `:root`; marcadores esquecidos (`[SEU @]` etc.); localizar e substituir em todo o site (com prévia e versão anterior guardada); parâmetros do sistema e do assistente.
- **Sistema** (`?p=sistema`): verificações (PHP, SQLite, gravação, disco, users.yml com uid/inode, SDK, chave, uso da IA) e **cópia de segurança** `.tar.gz` (banco via `VACUUM INTO` + anexos).
- **Importar pedido do site** (`?p=importar`): lê a mensagem do formulário de orçamento (Contato, Imóvel, Ambientes, Estilos, Quem vai usar, Não pode faltar, Posso enviar depois, Apoio que procuro, Início, Investimento, Observações) e cria o cliente como Lead, com briefing e o texto original no histórico.
- **Assistente IA** (`?p=ia`): SDK oficial `anthropic-ai/sdk` (PHP), `beta->messages->create` com `fallbacks: "default"`. Tarefas: texto do site, descrição de projeto, resposta a cliente, ambiente pronto, legenda de Instagram, revisão de página, pedido livre. Regra fixa no prompt: não inventar dados (marca `[A CONFIRMAR]`). Na resposta a cliente vão à API só o primeiro nome, briefing, investimento e os 5 últimos atendimentos (sem telefone, e-mail ou documento — LGPD, minimização). Cada uso fica em `ia_uso` (tokens e texto).
- **Ambientes prontos** (`?p=kits`): composições com produtos comprados on-line (Shopee ou outra loja). Publica páginas estáticas em `public/ambientes/` (índice + uma por ambiente) com lista de compras, total aproximado, data da consulta de preço, aviso de comissão de afiliado, links `rel="sponsored noopener"` e botão de WhatsApp “Quero adaptar ao meu espaço”. Só itens com link aparecem no site. As páginas são regeneradas a cada alteração.

## 4. Banco de dados (`dados_admin/admin.sqlite`)
- `clientes`: id, nome, documento, segmento, porte, responsavel, telefone, email, cidade, uf, status, origem, valor_proposta, valor_contrato, servico, inicio, fim, proximos_passos, criado_em, atualizado_em
- `atendimentos`: id, cliente_id → clientes (apaga junto), data, tipo, resumo, anexo, autor, criado_em
- `eventos`: id, quando, autor, area (Site/Clientes/Usuários), acao, detalhe
- `versoes`: id, arquivo, conteudo, autor, nota, quando (versão **anterior** a cada edição)

O banco é criado automaticamente no primeiro acesso.

Tabelas novas: `config(chave, valor, atualizado_em, autor)`; `ia_uso(id, quando, autor, tarefa, modelo, entrada, saida, pedido, resultado)`; `kits(id, slug, titulo, ambiente, estilo, metragem, resumo, imagem, publicado, criado_em, atualizado_em)`; `kit_itens(id, kit_id→kits, categoria, nome, link, preco, qtd, adaptacao, consultado_em)`. Colunas novas em `clientes`: `briefing`, `investimento` (criadas automaticamente por `modulos_tabelas()`).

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

## 6.0 Configuração inicial do negócio (script)
`bash deploy/configurar-negocio.sh <whatsapp 55DDDNÚMERO> <instagram> [--aplicar]` — sem `--aplicar` mostra a prévia. Grava `neg_whatsapp`/`neg_instagram`, troca `[SEU @]` por `@instagram` no site (guarda a versão anterior), cria o rascunho do ambiente pronto “Sala compacta (apartamento de 45 m²)” se não existir e confere a chave da API sem exibi-la. Idempotente; tudo fica em Evolução com autor “script configurar-negocio”.

## 6.1 Chave da API do Assistente IA

Cadastrar (na VPS, sem a chave aparecer na tela nem no histórico):
`read -rs K; printf %s "$K" > /srv/site-gilmara/segredos/anthropic_api_key; unset K; chown 33:33 /srv/site-gilmara/segredos/anthropic_api_key; chmod 400 /srv/site-gilmara/segredos/anthropic_api_key`
O painel lê o arquivo a cada pedido; não precisa reiniciar. Custo controlado por `ia_limite_mes` e pelo modelo escolhido; o uso aparece em Sistema.

## 7. Código-fonte
- `admin/lib.php`: configuração, banco, sessão/CSRF, leitura e gravação de usuários do Authelia, controle dos arquivos do site e versões.
- `admin/index.php`: ações (POST) e telas (Painel, Clientes, Cliente, Usuários, Conteúdo, Arquivo, Versão, Evolução), linha do tempo e diferença por LCS.
- `admin/assets/admin.css`: layout com menu lateral, responsivo.
- `deploy/instalar-admin.sh`: instalação idempotente na VPS.
- `deploy/configurar-negocio.sh` + `configurar-negocio.php`: configuração inicial do negócio (prévia/aplicar), roda dentro do contêiner com as funções do painel.
- `admin/modulos.php`: parâmetros (`config`), paleta e contraste WCAG, localizar/substituir, marcadores, leitura do pedido do site, Assistente IA (SDK oficial), verificações e cópia de segurança.
- `admin/acoes_modulos.php` / `admin/telas_modulos.php`: ações e telas de Configurações, Sistema, Importar pedido e Assistente IA.
- `admin/kits.php`: Ambientes prontos (modelos, itens, publicação de `public/ambientes/`).
- `admin/composer.json` / `composer.lock`: dependências travadas (`anthropic-ai/sdk` 1.20, Guzzle 7); `admin/vendor/` é instalado pelo instalador e não vai para o Git.
