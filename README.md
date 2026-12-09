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
