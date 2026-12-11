#!/usr/bin/env bash
# =============================================================================
# Destin Rent A Car — first-time server setup over SSH (make server-init). Run from your Mac.
#
#   scripts/server-init.sh          1. folders: releases/, shared/storage/…
#                                   2. shared/.env from .env.production.example (chmod 600), only if missing
#                                   3. APP_KEY from `php artisan key:generate --show` (never printed)
#                                   4. offers to install the cron line
#   (then fill in shared/.env and run make deploy)
#   scripts/server-init.sh --seed   after the first deploy: settings-only seed (ProductionSeeder: roles, Owner,
#                                   27 rules + settings, catalog, ZIP codes; no samples, no bookings), then asks
#                                   for the agency's email and runs agency:grant, then empties the seed passwords.
# docs/DEPLOY-CHEMICLOUD.md
# =============================================================================
set -Eeuo pipefail
# shellcheck source=deploy/common.sh
. "$(dirname "${BASH_SOURCE[0]}")/deploy/common.sh"

ask() { local reply; printf '%s [y/N] ' "$1"; read -r reply; case "$reply" in y|Y|yes|YES) return 0 ;; *) return 1 ;; esac; }
CRON_LINE="* * * * * cd $DEPLOY_PATH/current && $DEPLOY_PHP artisan schedule:run >> /dev/null 2>&1"

ssh_reachable

if [ "${1:-}" = "--seed" ]; then
    say "Seeding settings, roles, the Owner and the catalog (no sample data) on $TARGET"
    remote_q "grep -Eq '^ADMIN_EMAIL=.+' '$DEPLOY_PATH/shared/.env' && grep -Eq '^ADMIN_PASSWORD=.+' '$DEPLOY_PATH/shared/.env'" \
        || fail "Set ADMIN_EMAIL and ADMIN_PASSWORD in $DEPLOY_PATH/shared/.env first (the Owner login), then run this again."
    remote_script seed "$DEPLOY_PATH" "$DEPLOY_PHP" || fail "Seeding failed (see above)."

    printf "Agency's login email for the Agency area (SEO), or Enter to skip: "
    read -r AGENCY
    if [ -n "$AGENCY" ]; then
        grep -Eq '^[^@ ]+@[^@ ]+\.[^@ ]+$' <<<"$AGENCY" || fail "'$AGENCY' is not an email address."
        remote_script grant-agency "$DEPLOY_PATH" "$DEPLOY_PHP" "$AGENCY" \
            || warn "agency:grant failed: that login must exist first (AGENCY_EMAIL + AGENCY_PASSWORD in shared/.env before --seed, or admin › Settings › Staff). Then: make server-init-seed again, or ssh and run php artisan agency:grant $AGENCY"
    fi

    if ask "Empty ADMIN_PASSWORD and AGENCY_PASSWORD in shared/.env now that the logins exist?"; then
        remote_script clear-seed-passwords "$DEPLOY_PATH" "$DEPLOY_PHP"
    fi
    say "Done. Sign in at the admin, set up two-step login, and answer the settings marked Needs client approval."
    exit 0
fi

say "Preparing $TARGET:$DEPLOY_PATH"
INIT="$(remote_script init "$DEPLOY_PATH")"
printf '%s\n' "$INIT" | grep -v '^ENV=' || true

if grep -q '^ENV=missing' <<<"$INIT"; then
    say "Uploading .env.production.example as shared/.env (chmod 600)"
    remote "umask 077 && cat > '$DEPLOY_PATH/shared/.env' && chmod 600 '$DEPLOY_PATH/shared/.env'" < .env.production.example
else
    say "shared/.env already exists: left as it is."
fi

if remote_q "grep -q '^APP_KEY=base64:' '$DEPLOY_PATH/shared/.env'"; then
    say "APP_KEY is already set: left as it is (changing it would make encrypted data unreadable)."
else
    say "Generating APP_KEY (php artisan key:generate --show) into shared/.env"
    # Same format as key:generate (32 random bytes, base64); falls back to php -r when vendor/ is missing.
    KEY="$(php artisan key:generate --show --no-ansi 2>/dev/null)" || KEY=""
    [[ "$KEY" =~ ^base64:[A-Za-z0-9+/]{43}=$ ]] || KEY="$(php -r 'echo "base64:".base64_encode(random_bytes(32));')"
    [[ "$KEY" =~ ^base64:[A-Za-z0-9+/]{43}=$ ]] || fail "Could not generate an APP_KEY (is php installed on this Mac?)."
    printf '%s\n' "$KEY" | remote "read -r k && sed -i \"s|^APP_KEY=.*|APP_KEY=\$k|\" '$DEPLOY_PATH/shared/.env'"
    unset KEY
    say "APP_KEY set. Copy it from shared/.env into the owner's password manager."
fi

if remote_q "crontab -l 2>/dev/null | grep 'artisan schedule:run' >/dev/null"; then
    say "Cron line already installed."
elif ask "Install the cron line now? ($CRON_LINE)"; then
    printf '%s\n' "$CRON_LINE" | remote "(crontab -l 2>/dev/null; cat) | crontab -" && say "Cron line installed."
else
    say "Add it later in cPanel › Cron Jobs (Once Per Minute):"
    printf '    %s\n' "$CRON_LINE"
fi

cat <<NEXT

Next steps (docs/DEPLOY-CHEMICLOUD.md):
  1. Fill in $DEPLOY_PATH/shared/.env on the server: DB_*, MAIL_*, ADMIN_EMAIL/ADMIN_PASSWORD, Stripe, BACKUP_*, AGENCY_*.
  2. Point the domain's document root at $DEPLOY_PATH/current/public.
  3. make deploy-check, then make deploy
  4. make server-init-seed   (settings-only seed + agency:grant)
  5. make prod-check
NEXT
