# Site Gilmara Rossetto — site público + painel administrativo

| Parte | Onde roda | O que é |
|---|---|---|
| `public/` | contêiner `site-gilmara` (nginx 1.27) | site institucional estático |
| `admin/` | contêiner `gilmara-admin` (imagem `gg-php:8.3`) | painel: Painel, Clientes, Usuários, Conteúdo do site, Evolução |
| login | contêiner `authelia` | login, senha, recuperação por e-mail (protege site e painel) |

Endereços: site `https://gilmararossetto.ggconsultoria.org/` · painel `https://gilmararossetto.ggconsultoria.org/admin/` · login `https://auth.ggconsultoria.org/`

## Instalar / atualizar na VPS
```bash
cd /srv/site-gilmara && git pull && bash deploy/instalar-admin.sh gilmara
```
O script é idempotente: pode rodar de novo em toda atualização.

Manual técnico completo: [docs/MANUAL_TECNICO.md](docs/MANUAL_TECNICO.md)
