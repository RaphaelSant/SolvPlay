# SolvPlay

Plataforma para encontrar partidas esportivas próximas no mapa, organizar presença, montar times, registrar jogos e gerar relatórios divertidos e compartilháveis — com monetização via Asaas e área superadmin.

**Stack:** Laravel 13 (PHP 8.3+), MySQL 8+/9 (InnoDB, utf8mb4), Blade + Alpine.js, Tailwind CSS 4 (Vite), Leaflet + OpenStreetMap, Chart.js.

## Instalação (WAMP / local)

```bash
composer install
npm install
cp .env.example .env        # ajuste DB_*, APP_URL e APP_TIMEZONE
php artisan key:generate
php artisan migrate --seed  # em APP_ENV=local também cria dados demo
php artisan storage:link
npm run build
php artisan solvplay:create-superadmin --email=voce@empresa.com --name="Seu Nome" --password="SenhaForte123"
```

- `APP_URL` pode apontar para subpasta (ex.: `http://localhost/SolvPlay/public`); os assets usam caminhos relativos.
- Contas demo (somente `APP_ENV=local`): `organizador@solvplay.test` e `jogador@solvplay.test`, senha `password1`.

### Tarefas agendadas

O agendador concilia pagamentos com o Asaas a cada 30 min e envia lembretes de partidas de hora em hora.

- Linux: `* * * * * cd /caminho && php artisan schedule:run >> /dev/null 2>&1`
- Windows (Agendador de Tarefas): a cada 1 minuto, executar
  `C:\wamp64\bin\php\php8.3.x\php.exe C:\wamp64\www\SolvPlay\artisan schedule:run`

Filas usam o driver `database`; para e-mails em segundo plano rode `php artisan queue:work`.

## Asaas (pagamentos)

As credenciais **não** ficam no `.env`: são cadastradas em **Admin › Integração Asaas** e gravadas criptografadas no banco.

1. Informe ambiente (sandbox/produção) e a chave de API; clique em **Testar conexão**.
2. Gere o token do webhook (exibido uma única vez) e copie a URL mostrada (`/webhooks/asaas`).
3. No painel Asaas › Integrações › Webhooks, cadastre a URL (HTTPS em produção) com o mesmo token e os eventos de Cobranças e Assinaturas.

Garantias: token do webhook validado em tempo constante, eventos duplicados ignorados, status reconsultado na API antes de aplicar benefícios, chave de idempotência e lock por usuário contra cobranças duplicadas, conciliação agendada (`php artisan solvplay:asaas-reconcile`).

## Comandos úteis

| Comando | Função |
|---|---|
| `php artisan solvplay:create-superadmin` | cria/promove superadmin |
| `php artisan solvplay:asaas-reconcile` | concilia cobranças pendentes |
| `php artisan solvplay:event-reminders` | envia lembretes de partidas |

## Testes

Usam o banco MySQL `solvplay_test` (crie-o antes). **Rode `php artisan config:clear` antes** — com config em cache o `phpunit.xml` é ignorado; o `TestCase` aborta se o banco não terminar em `_test`.

```bash
php artisan config:clear
php artisan test
```

## Deploy na HostGator (hospedagem compartilhada + MySQL)

Os assets já vão compilados no repositório (`public/build`), então o servidor **não precisa de Node**.

1. **PHP:** cPanel › *MultiPHP Manager* › selecione **PHP 8.3** (ou superior) para o domínio. Extensões: `pdo_mysql`, `mbstring`, `openssl`, `bcmath`, `intl`, `fileinfo`.
2. **Banco:** cPanel › *Bancos de dados MySQL* › crie o banco e o usuário (com todos os privilégios). Na HostGator os nomes ganham o prefixo da conta, ex.: `conta_solvplay`.
3. **Código:** via SSH, `git clone https://github.com/RaphaelSant/SolvPlay.git` dentro da pasta do site (ex.: `~/public_html`, ou um subdomínio). O `.htaccess` da raiz encaminha tudo para `public/` e bloqueia `.env`, `vendor` e `storage`. Se puder, aponte o *document root* do domínio direto para `.../public` (mais seguro).
4. **Dependências:** `composer install --no-dev --optimize-autoloader`. Se `composer` não existir no SSH, baixe o `composer.phar` (getcomposer.org/download) e rode `php composer.phar install --no-dev -o`.
5. **.env de produção** (`cp .env.example .env`):
   ```
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://seudominio.com.br
   DB_HOST=localhost
   DB_DATABASE=conta_solvplay
   DB_USERNAME=conta_usuario
   DB_PASSWORD=********
   SESSION_SECURE_COOKIE=true
   MAIL_MAILER=smtp   # dados SMTP do e-mail da HostGator
   ```
   Depois: `php artisan key:generate` (só na primeira vez).
6. **Banco e cache:**
   ```
   php artisan migrate --force --seed   # seed cria esportes, planos e flags (dados demo só em local)
   php artisan storage:link
   php artisan solvplay:create-superadmin --email=... --name="..." --password="..."
   php artisan optimize
   ```
7. **Cron** (cPanel › *Trabalhos Cron*, a cada minuto):
   `cd ~/public_html && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1`
   Para filas sem worker permanente, adicione outro cron a cada minuto: `php artisan queue:work --stop-when-empty`.
8. **HTTPS:** ative o SSL (AutoSSL) no cPanel antes de configurar o webhook do Asaas.

### Atualizar o site depois

```
git pull
composer install --no-dev -o
php artisan migrate --force
php artisan optimize
```

Rode `npm run build` **localmente** e faça commit de `public/build` sempre que alterar CSS/JS.

## Produção

`APP_ENV=production`, `APP_DEBUG=false`, HTTPS obrigatório (forçado pela aplicação), `SESSION_SECURE_COOKIE=true`, `php artisan optimize`, worker de fila e agendador ativos. Cabeçalhos de segurança e CSP são aplicados fora do ambiente local.
