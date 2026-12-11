# Deploying Destin Rent A Car to ChemiCloud (cPanel shared hosting)

Production runs on ChemiCloud shared cPanel hosting: no Docker, no root, no Supervisor. Deploys go from your Mac over SSH with `make deploy`. Everything runs from one cron line. (`docs/DEPLOY.md` describes the same app on a VPS with nginx and Supervisor.)

```
~/destinrentacar/                    DEPLOY_PATH (outside public_html)
├── releases/20261210-153000/        one folder per deploy: code, vendor/, public/build/
├── shared/.env                      the only .env (chmod 600), linked into every release
├── shared/storage/                  uploads, logs, sessions, views, backups, linked into every release
│   ├── app/private/                 licenses, insurance cards, agreements, inspection photos (chmod 700)
│   └── app/backups/mysql/           nightly mysqldump, 14 days
├── .releases                        releases that went live (rollback walks back through it)
└── current -> releases/…            the live release; the domain's document root is current/public
```

| Command | What it does |
|---|---|
| `make server-init` | First time: folders, `shared/.env` from `.env.production.example`, `APP_KEY`, the cron line |
| `make deploy-check` | Preflight only: git, SSH, server folders and `.env`. Changes nothing |
| `make deploy` | Lint + tests, build, upload, migrate, switch, health check (rolls back on failure) |
| `make server-init-seed` | After the first deploy: settings-only seed, then `agency:grant` |
| `make rollback` | Live site back to the previous release (code only) |
| `make prod-check` | Every production check on the live server, over SSH, including a test email |

---

## 1. cPanel setup (once)

1. **PHP version.** cPanel › *Select PHP Version* (CloudLinux) or *MultiPHP Manager*: pick **PHP 8.4** for the domain. Under *Extensions*, tick: `ctype curl dom exif fileinfo gd intl mbstring openssl pdo_mysql tokenizer xml xmlreader zip zlib` (the defaults usually cover all but `intl` and `exif`). `make prod-check` lists any that are missing, and it checks that GD can write WebP.
2. **SSH.** ChemiCloud's SSH port is **21098**. cPanel › *SSH Access* › *Manage SSH Keys* › *Import Key*: paste your Mac's public key (`cat ~/.ssh/id_ed25519.pub`; make one with `ssh-keygen -t ed25519` if you have none), then **Authorize** it. Test: `ssh -p 21098 cpuser@server` (accept the host key once).
3. **Command-line PHP.** Over SSH, run `/usr/local/bin/php -v`. It must say 8.3 or newer. If it shows an older version, use the CloudLinux binary (`/opt/alt/php84/usr/bin/php -v`) and put that path in `DEPLOY_PHP` and in the cron line.
4. **Database.** cPanel › *MySQL Databases*: create the database `destin` (cPanel names it `cpuser_destin`), create a user `cpuser_destin` with a long generated password, and add the user to the database with **ALL PRIVILEGES**. ChemiCloud runs MariaDB/MySQL on `localhost:3306`.
5. **Mailbox.** cPanel › *Email Accounts*: create `bookings@destinrentacar.com`. *Connect Devices* shows the SMTP server: use port **465** (SSL). Then open cPanel › *Email Deliverability* and fix any SPF/DKIM it flags (see the DNS section if DNS stays at GoDaddy).
6. **Document root.** It must be `~/destinrentacar/current/public`, never the app folder itself.
   - **Addon domain or a cPanel that lets you edit it:** cPanel › *Domains* › *Manage* › Document Root: `destinrentacar/current/public`.
   - **Primary domain (fixed to `public_html`):** after the first deploy, replace `public_html` with a link:
     ```
     mv ~/public_html ~/public_html.old && ln -s ~/destinrentacar/current/public ~/public_html
     ```
     Keep `public_html.old` until the site works, then delete it. (cPanel may put a `.well-known` or `cgi-bin` folder there; nothing in it is needed.)
7. **Upload limits.** Nothing to do: `public/.user.ini` and `public/.htaccess` set `upload_max_filesize 16M`, `post_max_size 20M` and `memory_limit 256M` for the site. Leave the *MultiPHP INI Editor* alone. It writes into the document root, and the next deploy replaces that folder.

## 2. GoDaddy DNS

Get the server's **shared IP** and the **nameservers** from ChemiCloud's welcome email (or cPanel's right-hand *General Information*). Choose **one** of the two options below.

### Option A: nameservers (DNS moves to ChemiCloud)

1. Before switching, write down every record in GoDaddy › *DNS* (especially **MX**, the TXT records for SPF, DKIM and domain verification, and any CNAMEs for Microsoft 365 or Google).
2. GoDaddy › *Domain* › *Nameservers* › *Change* › *I'll use my own*: enter ChemiCloud's two nameservers.
3. In cPanel › *Zone Editor*, re-create every MX/TXT/CNAME you wrote down that belongs to another service (e-mail at Google/Microsoft/GoDaddy, verifications). **If your email stays with another provider, keep its MX records** and set cPanel › *Email Routing* to **Remote Mail Exchanger**.
4. Propagation takes 1–24 hours.

### Option B: A record + www CNAME (DNS stays at GoDaddy, email untouched)

In GoDaddy › *DNS* › *DNS Records*:

| Type | Name | Value | TTL |
|---|---|---|---|
| A | `@` | ChemiCloud shared IP | 600 |
| CNAME | `www` | `@` (or `destinrentacar.com`) | 1 hour |

- **Keep the MX records as they are.** Do not delete any MX, TXT (SPF/DKIM/verification) or other CNAME.
- Remove any older `A @` or `www` record that points elsewhere (GoDaddy's "Parked" or website builder).
- **Email sent by the app through the cPanel mailbox** needs two TXT records at GoDaddy, or it lands in spam: open cPanel › *Email Deliverability* › *Manage* and copy the suggested **DKIM** record (name `default._domainkey`) and the **SPF** value. Merge the SPF into the one existing `v=spf1` record (a domain may have only one), e.g. `v=spf1 include:_spf.google.com +a +mx +ip4:SERVER_IP ~all`.
- **Email Routing:** if the domain's mailboxes live elsewhere (MX at GoDaddy/Google/Microsoft), set cPanel › *Email Routing* to **Remote Mail Exchanger**. If you skip this, booking emails the app sends to `@destinrentacar.com` addresses are delivered into cPanel and never reach the real inbox.

Check: `dig +short destinrentacar.com` and `dig +short www.destinrentacar.com` both show the ChemiCloud IP; `dig +short MX destinrentacar.com` still shows your mail provider.

## 3. AutoSSL (HTTPS)

1. Once DNS points at ChemiCloud, open cPanel › *SSL/TLS Status*, tick `destinrentacar.com` and `www.destinrentacar.com` (and `mail.` if listed) and click **Run AutoSSL**. It usually takes a few minutes. Renewal is automatic.
2. AutoSSL checks the domain over plain `http://…/.well-known/`. `public/.htaccess` keeps that path reachable and redirects everything else.
3. Once the certificate is green, `public/.htaccess` handles the rest:
   - `http://`, `http://www.` and `https://www.` each go to `https://destinrentacar.com` in one 301 (if `APP_URL` starts with `https://www.`, the deploy flips the redirect the other way round);
   - HSTS for a year;
   - brotli or gzip compression;
   - a one-year immutable cache for `/build`, 30 days for images and fonts;
   - dotfiles (`.env`, `.git`, `.user.ini`) answer 403.

Deploy only once the certificate works: HSTS tells browsers to refuse plain HTTP for a year.

## 4. First deploy

On your Mac, from the project folder:

```bash
cp .deploy.env.example .deploy.env        # fill in (see "What goes in .deploy.env" below)
make deploy-check                         # fails until server-init has run; shows what's missing
make server-init                          # folders, shared/.env (chmod 600), APP_KEY, offers to install the cron line
```

On the server, edit `~/destinrentacar/shared/.env` with `nano` or cPanel › *File Manager* (show hidden files). Every key is explained in `.env.production.example`; the REQUIRED ones are listed in "What goes in the server .env" below. Then copy `APP_KEY` into the owner's password manager.

```bash
git switch main && git pull
make deploy-check                         # all green?
make deploy                               # first deploy: creates every table (maintenance mode is on meanwhile)
make server-init-seed                     # roles, Owner, 27 rules + settings, the 10 products, ZIP codes; no sample data
                                          # then asks for the agency's email and runs agency:grant
make prod-check MAIL=you@example.com      # everything should PASS except backups (they appear after the first night)
```

Then:
- set the document root (section 1.6);
- sign in at `https://destinrentacar.com/admin`. Two-step login is on in production (`DRC_MFA_REQUIRED=true`), so each staff member scans the QR code at first sign-in;
- answer every setting marked *Needs client approval*. No price, fee, insurance or legal text is invented in production: the sample values are local-only;
- in admin › *Agency* › *Search settings*, set the GA4 ID and generate the IndexNow key (these are settings, not `.env` values);
- run `php artisan backup:run` and `php artisan db:dump` once by hand over SSH, so the backup checks pass the same day.

## 5. Cron: the scheduler and the queue (no Supervisor)

cPanel › *Cron Jobs* › *Add New Cron Job* › Common Settings **Once Per Minute**, command:

```
* * * * * cd ~/destinrentacar/current && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

(`make server-init` offers to install exactly this line. If you use the CloudLinux PHP path, put it in place of `/usr/local/bin/php`.)

Every minute the scheduler (`routes/console.php`) runs the minute tasks, and in production it starts
`queue:work --stop-when-empty --max-time=55 --tries=3` in the background. `withoutOverlapping(5)` keeps it to one worker at a time, and the lock frees itself after 5 minutes if a worker is killed. The worker empties the `jobs` table (emails, Stripe webhooks, IndexNow pings, the agency report, photo conversion) and exits before the next minute's worker starts. After a deploy, `queue:restart` makes any running worker exit, so the next one loads the new code.

Other scheduled tasks include: holds released every minute, deposits every 15 minutes, reminders hourly, the encrypted backup at 02:00, the database dump at 02:15, the Stripe reconcile at 04:00 Central, the SEO health check at 05:00, and the agency's weekly report on Monday 07:00.

`make prod-check` fails if the scheduler or the worker hasn't run in 5 minutes, if a job has waited more than 5 minutes, or if jobs failed in the last 24 hours.

## 6. Everyday deploys

```bash
# PR merged on GitHub
git switch main && git pull
make deploy
```

`make deploy` refuses to run unless you are on a clean `main` that is equal to `origin/main`. It then:

1. runs `make lint` and `make test-all` (MySQL must be up: `make up`);
2. builds from a clean `git archive` of that commit in a temp folder: `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`;
3. uploads it with `rsync` to `releases/<UTC timestamp>`. Files that haven't changed are hard-linked to the live release, so uploads are small;
4. on the server:
   - links `shared/.env` and `shared/storage`, runs `storage:link` and `optimize` (config, route, view and event caches);
   - if there are migrations: maintenance mode with a secret bypass link (printed; staff can open it), `migrate --force`, then back up;
   - switches `current` atomically and runs `queue:restart`;
   - checks that `/up` answers 200. If not, it switches back to the previous release and deletes the new one;
   - keeps the last 5 releases;
5. checks `/up` again from your Mac (and rolls back if it fails there).

Flags: `scripts/deploy.sh --yes` (no prompt), `--skip-tests` (emergencies only), `--build-only` (build the release folder locally and stop).

**Migrations must be additive** (new tables and columns, no renames or drops in the same release as the code that stops using them). A rollback only switches the code. The database stays as the newer release left it.

## 7. Rollback

```bash
make rollback
```

This switches `current` to the release that was live before, runs `queue:restart`, takes the site out of maintenance mode, and checks `/up`. Run it again to go back one more release, as long as one is left: 5 are kept.

To undo a bad migration too, restore the database from the dump taken before the deploy (section 9). Take one first with `ssh … 'cd ~/destinrentacar/current && /usr/local/bin/php artisan db:dump'` if the change is risky.

## 8. Uploads stay private

Licenses, insurance cards, agreements and inspection photos are stored on the `licenses`, `documents` and `inspections` disks under `storage/app/private` (`shared/storage/app/private`, chmod 700). License photos are also encrypted with `APP_KEY`. They are never under `public/`, and they are served only through checked admin routes, where each license view is logged. Only `storage/app/public` (fleet and author photos) is linked to `public/storage`. `make prod-check` fails if any of these disks points outside `storage/app/private`, if one is servable, or if `public/storage` points anywhere else.

## 9. Backups

There are three layers:

| What | When | Where | Kept |
|---|---|---|---|
| ChemiCloud **JetBackup** (whole account: files, databases, email) | daily, by ChemiCloud | ChemiCloud's backup servers (off this server) | per your plan; see cPanel › JetBackup |
| `backup:run`: encrypted zip of the database and `storage/app/private` | 02:00 | `shared/storage/app/backups/Destin Rent A Car/` | 30 days (Notion I8) |
| `db:dump`: gzipped `mysqldump` (password never on the command line) | 02:15 | `shared/storage/app/backups/mysql/destin-YYYY-MM-DD-HHMMSS.sql.gz` | 14 days (`DRC_KEEP_DB_DUMP_DAYS`) |

- **Restore with JetBackup:** cPanel › *JetBackup* › *Database Backups* (or *File Backups*) › pick a date › *Restore*.
- **Restore from a dump:** put the site into maintenance mode first.
  ```bash
  cd ~/destinrentacar/current && /usr/local/bin/php artisan down
  gunzip -c ../shared/storage/app/backups/mysql/destin-2026-12-10-021500.sql.gz | mysql -u cpuser_destin -p cpuser_destin
  /usr/local/bin/php artisan up
  ```
- **Off-site copy:** once a month, download the newest dump and the newest encrypted zip to the owner's computer or cloud drive (cPanel › *File Manager* › right-click › Download).
- Keep `APP_KEY` and `BACKUP_ARCHIVE_PASSWORD` in the owner's password manager. Without them a restored database or a backup zip can't be read.
- The restore test in `docs/DEPLOY.md` §6 applies here too (once before launch, then every 3 months).

## 10. Stripe: switch to live

The app only talks to Stripe through `PaymentGateway`; switching is `.env` plus the Dashboard.

- [ ] Stripe Dashboard: turn **Test mode off**. Finish account activation (business details, bank account), and turn on two-step login for every Dashboard user.
- [ ] **Developers › API keys** (live): copy the publishable key to `STRIPE_KEY=pk_live_…` and the secret key to `STRIPE_SECRET=sk_live_…` in `shared/.env`. A restricted key (`rk_live_…`) also works if it has write access to PaymentIntents, SetupIntents, Refunds, Customers and PaymentMethods.
- [ ] **Developers › Webhooks › Add endpoint** (live mode):
  - URL `https://destinrentacar.com/stripe/webhook`
  - API version **`2026-11-18.endive`** (same as `STRIPE_API_VERSION`)
  - Events (exactly the ones the app handles):
    - `payment_intent.succeeded`
    - `payment_intent.payment_failed`
    - `setup_intent.succeeded`
    - `refund.created`
    - `refund.updated`
    - `refund.failed`
    - `charge.dispute.created`
- [ ] Open the new endpoint › **Signing secret** › Reveal, and put it in `STRIPE_WEBHOOK_SECRET=whsec_…` in `shared/.env`.
- [ ] **Settings › Payment methods**: cards, Apple Pay and Google Pay on; **Link off**. Under *Payment method domains*, add `destinrentacar.com` and `www.destinrentacar.com`. If you use a card-only configuration, put its live `pmc_…` in `STRIPE_PAYMENT_METHOD_CONFIGURATION`.
- [ ] Leave `STRIPE_EXTENDED_AUTHORIZATION=false` unless Stripe has turned on extended authorization for the account.
- [ ] Load the new values: `ssh … 'cd ~/destinrentacar/current && /usr/local/bin/php artisan config:cache'` (or `make deploy`).
- [ ] `make prod-check`: the three Stripe lines PASS (the empty `pk_live_` / `sk_live_` / `whsec_` placeholders count as not set).
- [ ] Make one real booking for the smallest car with your own card. Check that it shows in the Dashboard and in admin › Payments, that the webhook shows **200** under *Webhooks › endpoint › Event deliveries*, and then refund it from admin. The next morning, read the 04:00 reconcile email.

## 11. `make prod-check`

`make prod-check` runs over SSH against the live server (`.deploy.env`) and prints PASS or FAIL per line. It exits 1 if anything fails, and it never prints a key or a password.

- **Server:** PHP 8.3+ and the extensions (GD with WebP), `proc_open` allowed, `storage` and `bootstrap/cache` writable, `storage/app/private` at 700 and `.env` at 600.
- **App:** `APP_ENV=production`, `APP_DEBUG` off, an HTTPS `APP_URL`, secure session cookie, a database queue, and upload limits (from php.ini or `public/.user.ini`).
- **Cron and queue:** the cron line is installed, both heartbeats are under 5 minutes old, no job has waited more than 5 minutes, and no job failed in 24 hours.
- **Uploads:** they stay on private disks.
- **Stripe:** the live keys and the webhook secret are set.
- **Backups:** an encrypted backup and a database dump, each under 26 hours old.
- **Over HTTPS:** the redirects, HSTS, compression, the cache headers for `/build` and images, and `sitemap.xml` and `robots.txt`.
- **Mail:** a test email is sent to `DEPLOY_TEST_EMAIL` or to `MAIL=` (`make prod-check MAIL=you@example.com`).

On the server itself, `php artisan prod:check [--no-http] [--mail=…]` runs the app-level part.

## 12. Troubleshooting

| Symptom | Look at / fix |
|---|---|
| **500 error** | `~/destinrentacar/shared/storage/logs/laravel-YYYY-MM-DD.log` (newest at the bottom). Also cPanel › *Errors* and `~/logs/`. |
| 500 right after editing `.env` | A value with spaces needs quotes. Then run `php artisan config:cache` in `current`. |
| **Permissions** | Folders 755, files 644, `.env` 600, `storage/app/private` 700. PHP runs as your cPanel user, so 775 or 777 is never needed and 777 can make suPHP refuse to run. Fix: `cd ~/destinrentacar && find releases shared -type d -exec chmod 755 {} + && find releases shared -type f -exec chmod 644 {} + && chmod 600 shared/.env && chmod 700 shared/storage/app/private shared/storage/app/backups && chmod 755 releases/*/artisan` |
| "No application encryption key" | `APP_KEY` is empty in `shared/.env`: run `make server-init` (it never replaces an existing key). |
| "Please provide a valid cache path" | Missing `shared/storage/framework/*`: `make deploy-check` re-creates the folders. |
| Old code still shows after a deploy | LiteSpeed keeps PHP processes for a short while. Wait a minute or run `pkill -u $USER lsphp` (they restart by themselves). |
| Emails not sent | `make prod-check MAIL=…`. Check `MAIL_SCHEME=smtps` with `MAIL_PORT=465`, the full mailbox as `MAIL_USERNAME`, and `MAIL_FROM_ADDRESS` = that mailbox. Then check `php artisan queue:failed`. |
| Emails arrive in spam | DKIM + SPF (section 2), cPanel › *Email Deliverability* all green. |
| Emails to @destinrentacar.com vanish | cPanel › *Email Routing* must be *Remote Mail Exchanger* if mailboxes live elsewhere. |
| Queue not running / heartbeat FAIL | Is the cron line there (`crontab -l`)? Run its command by hand over SSH and read the output. Is the PHP path right? |
| 419 "Page expired" | The site was opened over `http://` with `SESSION_SECURE_COOKIE=true`. Check AutoSSL and the redirect. |
| Site stuck in maintenance | `cd ~/destinrentacar/current && /usr/local/bin/php artisan up` |
| Deploy fails "Local main differs from origin/main" | `git pull` (or push your merge). |
| Migration fails during deploy | The live site keeps the old release and comes out of maintenance mode. Fix the migration and deploy again. |
| Disk or inode quota | 5 releases are kept (hard-linked, so small). Old logs go after 14 days, dumps after 14, backups after 30. Lower `DEPLOY_KEEP_RELEASES` if needed (minimum 2). |
| `mysqldump` fails | Run `php artisan db:dump` by hand and read the error. `proc_open` must be allowed (`make prod-check`). |
