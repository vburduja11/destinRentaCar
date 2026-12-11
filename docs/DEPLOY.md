# Deploying Destin Rent A Car

> **Production runs on ChemiCloud shared cPanel hosting: follow [`DEPLOY-CHEMICLOUD.md`](DEPLOY-CHEMICLOUD.md)** (`make deploy`, cron-run queue, `.htaccess`). This page is the same app on a VPS with nginx and Supervisor, kept for a future move. Its Stripe (§5) and restore-test (§6) steps apply to both.

What the production server needs. Run `php artisan prod:check` (or `make prod-check-here`) on the server after every change. It checks this list in the live environment and prints PASS or FAIL for each item, and it exits 1 when anything fails. It never prints a key or a password.

```
php artisan prod:check                # everything, including the HTTPS headers of APP_URL
php artisan prod:check --no-http      # only the server settings (before DNS points at it)
```

## 1. Compression and cache headers (nginx)

Laravel's `public/` is the web root. Assets in `/build` have a hash in their name, so they can be cached for a year. Images change rarely, so they get 30 days.

```nginx
server {
    listen 443 ssl;
    http2 on;
    server_name destinrentacar.com www.destinrentacar.com;
    root /var/www/destin/current/public;
    index index.php;

    client_max_body_size 20M;   # license + insurance photos up to 15 MB

    # HTTPS only, for a year, subdomains included (section 3)
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    # gzip (every nginx) + brotli (needs the ngx_brotli module, e.g. the libnginx-mod-brotli package)
    gzip on;
    gzip_comp_level 6;
    gzip_min_length 1024;
    gzip_vary on;
    gzip_proxied any;
    gzip_types text/plain text/css text/xml application/javascript application/json application/xml image/svg+xml;
    brotli on;
    brotli_comp_level 6;
    brotli_types text/plain text/css text/xml application/javascript application/json application/xml image/svg+xml;

    # Vite build: hashed file names, cache for a year
    location /build/ {
        add_header Cache-Control "public, max-age=31536000, immutable" always;
        add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
        try_files $uri =404;
    }

    # Photos, share cards and fonts: 30 days
    location ~* ^/(images|fonts)/.*\.(avif|webp|jpg|jpeg|png|svg|woff2)$ {
        add_header Cache-Control "public, max-age=2592000" always;
        add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
        try_files $uri =404;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
    }

    location ~ /\.(?!well-known) { deny all; }
}

server {
    listen 80;
    server_name destinrentacar.com www.destinrentacar.com;
    return 301 https://destinrentacar.com$request_uri;
}
```

`add_header` inside a `location` replaces the server-level headers, which is why HSTS is repeated there. Check the result with `curl -sI -H 'Accept-Encoding: br' https://destinrentacar.com/ | grep -i -e content-encoding -e strict`.

## 2. PHP limits

License and insurance photos can be up to 15 MB. Set these in **both** the PHP-FPM `php.ini` and the CLI one (`php --ini` shows the CLI file, and `make prod-check` reads it):

```ini
upload_max_filesize = 16M
post_max_size = 20M
memory_limit = 256M
```

Restart PHP-FPM afterwards (`sudo systemctl restart php8.4-fpm`). Livewire's temporary upload limit is already 15 MB (`config/livewire.php`).

## 3. HTTPS, cookies and debug

In `.env` on the server:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://destinrentacar.com
SESSION_SECURE_COOKIE=true
SESSION_ENCRYPT=true
QUEUE_CONNECTION=database
CACHE_STORE=database
```

- **Certificate:** get one with Let's Encrypt (`sudo certbot --nginx -d destinrentacar.com -d www.destinrentacar.com`). Renewal is automatic; check it with `sudo certbot renew --dry-run`.
- **HSTS:** the header is in the nginx block above. Only add `preload` once the whole domain has been HTTPS-only for a while.
- **After changing `.env`:** run `php artisan config:cache route:cache view:cache event:cache`.

## 4. Queue worker (Supervisor) and the scheduler (cron)

Emails, Stripe webhooks, reminders and photo conversion run on the queue. Holds, deposits, backups and the Stripe reconcile run from the scheduler.

`/etc/supervisor/conf.d/destin-worker.conf`:

```ini
[program:destin-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/destin/current/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
numprocs=2
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=3600
redirect_stderr=true
stdout_logfile=/var/www/destin/shared/storage/logs/worker.log
```

```
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl start "destin-worker:*"
```

Cron for `www-data` (`sudo crontab -u www-data -e`):

```cron
* * * * * cd /var/www/destin/current && php artisan schedule:run >> /dev/null 2>&1
```

After every deploy, run `php artisan queue:restart` so the workers load the new code.

The scheduler records a heartbeat every minute, and it queues a heartbeat job that the worker runs. `make prod-check` fails if either one is older than 5 minutes.

## 5. Stripe: switching to live keys

The app only talks to Stripe through `PaymentGateway`. Switching is a matter of `.env` plus the Dashboard.

1. In the Stripe Dashboard, turn off **Test mode** and finish account activation (business details, bank account, 2-step login for everyone).
2. **Developers › API keys:** copy the live publishable key into `STRIPE_KEY=pk_live_…` and the live secret key into `STRIPE_SECRET=sk_live_…`.
   - A restricted key (`rk_live_…`) also works if it has the PaymentIntents, SetupIntents, Refunds, Customers and PaymentMethods permissions.
   - Never commit these keys.
3. **Developers › Webhooks › Add endpoint:** `https://destinrentacar.com/stripe/webhook`, API version `2026-11-18.endive`, with these events:
   - `payment_intent.succeeded`, `payment_intent.payment_failed`
   - `setup_intent.succeeded`
   - `refund.created`, `refund.updated`, `refund.failed`
   - `charge.dispute.created`

   Copy its signing secret into `STRIPE_WEBHOOK_SECRET=whsec_…`.
4. **Settings › Payment methods:** keep cards, Apple Pay and Google Pay, and leave Link off. Under **Payment method domains**, add `destinrentacar.com` and `www.destinrentacar.com` for Apple Pay. If you use a card-only configuration, put its live `pmc_…` in `STRIPE_PAYMENT_METHOD_CONFIGURATION`.
5. If you want deposit holds longer than 7 days, ask Stripe for **extended authorization**. Only once it is enabled, set `STRIPE_EXTENDED_AUTHORIZATION=true`.
6. Run `php artisan config:cache`, then `make prod-check`. All three Stripe lines must PASS.
7. Make one real booking with your own card for the smallest car, check that it shows in the Dashboard and in admin › Payments, then refund it from admin. The next morning, check the 04:00 Stripe reconcile email.

## 6. Backups and a restore test

Backups use `spatie/laravel-backup` (Notion I8):
- an encrypted zip of the database plus `storage/app/private` (licenses, insurance cards, agreements), every night at 02:00;
- kept 30 days;
- they run only when `BACKUP_ARCHIVE_PASSWORD` is set.

```dotenv
BACKUP_DISK=backups                 # point this at an off-server disk (S3 / Spaces / Backblaze) in production
BACKUP_ARCHIVE_PASSWORD=…            # keep a copy in the owner's password manager: without it a backup can't be opened
BACKUP_NOTIFY_EMAIL=…               # gets an email when a backup fails
```

- **Check that it works:** run `php artisan backup:run` once by hand, then `php artisan backup:list`. `make prod-check` fails when the newest backup is more than 26 hours old.

**Restore test (once before launch, then every 3 months):**

1. Download the newest zip from the backup disk to a spare machine or a staging server. Never restore over production.
2. Unzip it with the archive password: `unzip -P "$BACKUP_ARCHIVE_PASSWORD" backup.zip`.
3. Load the database into an empty database:
   ```
   mysql -u root -e "CREATE DATABASE destin_restore"
   mysql -u root destin_restore < db-dumps/mysql-destin.sql
   ```
4. Point a copy of the app at `destin_restore` (same `APP_KEY`: personal data is encrypted with it) and copy back `storage/app/private`.
5. Sign in to admin and check:
   - the last day's bookings are there;
   - a license image opens;
   - an agreement PDF downloads.
6. Write the date and the result in the owner's ops log, then drop `destin_restore`.

**Keep `APP_KEY` safe.** It is stored outside the backups, in the owner's password manager. Without it, the encrypted license numbers, dates of birth and policy numbers in a restored database can't be read.

## 7. Every deploy

```
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan config:cache route:cache view:cache event:cache
php artisan queue:restart
make prod-check
```
