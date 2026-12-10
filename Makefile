# Destin Rent A Car — local commands. Same as the composer scripts.
.PHONY: up down fresh test browser test-all test-stripe lint fix serve dev stripe e2e audit e2e-booking demo demo-clips demo-approve click-audit lighthouse share-images seo-health prod-check

up:        ## Start MySQL + Mailpit (Docker)
	docker compose up -d --wait
down:      ## Stop services (data is kept in the drc-mysql-data volume)
	docker compose down
fresh:     ## Fresh database + seed (roles + admin from .env)
	php artisan migrate:fresh --seed
test:      ## Pest unit + feature suite on MySQL `testing`
	php artisan config:clear && vendor/bin/pest --exclude-testsuite=Browser
browser:   ## Pest browser tests (Playwright, Chromium)
	php artisan config:clear && vendor/bin/pest --testsuite=Browser
test-all:  ## Everything
	php artisan config:clear && vendor/bin/pest
test-stripe: ## Payment gateway against the real Stripe API in TEST mode (needs sk_test_ in .env)
	php artisan config:clear && STRIPE_TEST_MODE=1 vendor/bin/pest --group=stripe
lint:      ## Pint + Larastan
	vendor/bin/pint --test && vendor/bin/phpstan analyse --memory-limit=1G
fix:       ## Auto-format with Pint
	vendor/bin/pint
serve:     ## App on http://localhost:8000
	php artisan serve --port=8000
dev:       ## Vite dev server (hot reload)
	npm run dev
stripe:    ## Forward Stripe test webhooks (needs `stripe login` once)
	stripe listen --forward-to localhost:8000/stripe/webhook
e2e:       ## Standard Playwright smoke run against APP_URL (TideForge QA)
	npx playwright test tests/e2e/home.spec.js
audit:     ## Screenshot every page, section and button at 1440/390/1180 + layout and WCAG (axe) checks -> storage/playwright-audit
	npx playwright test tests/e2e/audit.spec.js
e2e-booking: ## Book and pay with Stripe TEST cards in the real Payment Element (needs pk_test_/sk_test_ keys)
	npx playwright test tests/e2e/booking.spec.js --workers=1
demo:      ## Record the presentation video to ~/Desktop
	node scripts/demo-video.mjs
demo-clips: ## Short how-it-works videos + the client presentation -> ~/Desktop/Destin Rent A Car - videos
	node scripts/demo-clips.mjs
demo-approve: ## Mark every filled-in setting approved by the Owner, for demos (never in production)
	php artisan demo:approve-all
click-audit: ## Follow every link and click every admin button per role, on the throwaway :8010 server
	node scripts/click-audit.mjs
lighthouse: ## Lighthouse on home, /book, a car and a place page (mobile + desktop), through a gzip proxy like production; fails under 95
	LH_GZIP=1 node scripts/lighthouse-ci.mjs
share-images: ## Re-make the 1200x630 share cards in public/images/og (needs the :8010 server)
	node scripts/share-images.mjs
seo-health: ## Check every public page's title, description, structured data, images and links
	php artisan seo:health
prod-check: ## Check this environment against docs/DEPLOY.md (HTTPS, debug, uploads, queue, cron, Stripe live keys, backups) and print pass or fail
	php artisan prod:check
