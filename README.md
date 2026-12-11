# Destin Rent A Car

Car rental website, booking platform and staff admin. Laravel 13 · Filament 5 · Livewire 4 · Tailwind 4 · Alpine · MySQL 8.4 · Pest 4.

## Run it locally

Needs PHP 8.4, Composer, Node 22, Docker.

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
# set ADMIN_EMAIL and ADMIN_PASSWORD in .env
make up        # MySQL 8.4 (port 3308) + Mailpit
make fresh     # migrate + seed roles and the first admin
npm run build  # or `make dev` for hot reload
make serve     # http://localhost:8000
```

- Admin: http://localhost:8000/admin (user from `ADMIN_EMAIL` / `ADMIN_PASSWORD`)
- Local test logins (created by `make fresh` on local only, password = `ADMIN_PASSWORD`):
  - Owner: `ADMIN_EMAIL`
  - Manager: `manager@example.com` (edits rules, can't approve)
  - Counter staff: `counter@example.com` (no Settings)
- Mailpit (every email sent locally): http://localhost:8025

## Tests

```bash
make test      # unit + feature, MySQL `testing` database
make browser   # Pest browser tests (Playwright Chromium)
make lint      # Pint + Larastan
make e2e       # standard Playwright smoke test against APP_URL
```

## Stripe (test mode only)

1. Get test keys at https://dashboard.stripe.com/test/apikeys and put them in `.env` (`STRIPE_KEY`, `STRIPE_SECRET`). Never commit them.
2. `stripe login` once, then `make stripe` (= `stripe listen --forward-to localhost:8000/stripe/webhook`). Copy the `whsec_…` it prints into `STRIPE_WEBHOOK_SECRET`.

The real Stripe gateway arrives in Phase 6; until then `FakePaymentGateway` is used.

## Deploy notes

Production runs on ChemiCloud shared cPanel hosting. Deploy from your Mac with `make deploy` (releases over SSH, rollback with `make rollback`), and check the live server with `make prod-check`. The step-by-step guide (cPanel, GoDaddy DNS, AutoSSL, cron, Stripe live keys, backups, troubleshooting) is [`docs/DEPLOY-CHEMICLOUD.md`](docs/DEPLOY-CHEMICLOUD.md). [`docs/DEPLOY.md`](docs/DEPLOY.md) covers a VPS with nginx and Supervisor.

**PHP upload limits.** License and insurance photos may be up to 15 MB (phone photos are often 3–8 MB). PHP's defaults (2 MB / 8 MB) refuse them, so set in the server's `php.ini` (and locally):

```ini
upload_max_filesize = 16M
post_max_size = 20M
```

Livewire's temporary upload takes the same 15 MB (`config/livewire.php`). Raise the web server's body limit too (nginx `client_max_body_size 20M;`).

**Apple Pay and Google Pay.** Stripe shows the wallet buttons only over HTTPS, and Apple Pay only on a domain registered with Stripe. On `http://localhost` they never appear (the browser console says so). Before launch, in the live Stripe Dashboard › Settings › Payment method domains, add `destinrentacar.com` (and `www.`), and check that Apple Pay and Google Pay are on under Payment methods. To try them before launch, serve the site over an HTTPS tunnel and register that domain in test mode. Apple Pay then shows in Safari with a card in Wallet, Google Pay in Chrome with a saved card.

**Background work.** Emails, Stripe webhooks and the reminders run on the queue and the scheduler:

- a queue worker: on ChemiCloud the cron's `schedule:run` starts `queue:work --stop-when-empty --max-time=55` every minute; on a VPS, Supervisor runs `php artisan queue:work --tries=3 --max-time=3600`
- the scheduler, every minute from cron: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`
