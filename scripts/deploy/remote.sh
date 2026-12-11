#!/usr/bin/env bash
# =============================================================================
# Destin Rent A Car — the server half of the deploy. Runs ON THE SERVER, streamed over SSH by
# scripts/deploy.sh, rollback.sh, server-init.sh and prod-check.sh (never copied there by hand).
#
#   remote.sh preflight <path> <php>
#   remote.sh init      <path>
#   remote.sh activate  <path> <php> <release> <keep> <sha>
#   remote.sh rollback  <path> <php>
#   remote.sh seed      <path> <php>
#   remote.sh check     <path> <php> [test-email]
#
# Layout under <path> (e.g. /home/cpuser/destinrentacar):
#   releases/20261210-153000/   one folder per deploy (code, vendor, public/build)
#   shared/.env                 the only .env, linked into every release
#   shared/storage/             uploads, logs, sessions views, backups, linked into every release
#   current -> releases/…       the live release; the domain's document root is current/public
#   .releases                   releases that went live, oldest first (rollback walks back through it)
# =============================================================================
set -Eeuo pipefail
umask 022

say()  { printf '  [server] %s\n' "$*"; }
fail() { printf '  [server] ERROR: %s\n' "$*" >&2; exit 1; }

CMD="${1:-}"; shift || true
APP="${1:-}"; shift || true
[ -n "$APP" ] && [ "${APP:0:1}" = "/" ] || fail "Usage: remote.sh <command> <absolute path> …"
SHARED="$APP/shared"
RELEASES="$APP/releases"
HISTORY="$APP/.releases"

shared_storage() {
    mkdir -p "$SHARED/storage/app/public" "$SHARED/storage/app/private" "$SHARED/storage/app/backups/mysql" \
        "$SHARED/storage/framework/cache/data" "$SHARED/storage/framework/sessions" "$SHARED/storage/framework/views" \
        "$SHARED/storage/logs"
    chmod 755 "$APP" "$SHARED" "$RELEASES" 2>/dev/null || true
    # Private files: only your cPanel user can read them.
    chmod 700 "$SHARED/storage/app/private" "$SHARED/storage/app/backups"
}

app_url() { sed -n 's/^APP_URL=//p' "$SHARED/.env" | tail -1 | tr -d '"'"'"' \r' | sed 's:/*$::'; }

live_release() { [ -L "$APP/current" ] && basename "$(readlink "$APP/current")" || true; }

# switch_to <release dir name>: atomic (rename over the old link).
switch_to() {
    ln -sfn "releases/$1" "$APP/current.next"
    mv -Tf "$APP/current.next" "$APP/current"
}

# healthy: /up answers 200 (Laravel's health route boots the app, the database included).
healthy() {
    local url code
    url="$(app_url)/up"
    for _ in 1 2 3 4 5; do
        code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$url" || true)"
        [ "$code" = "200" ] && { say "Health check $url → 200"; return 0; }
        sleep 3
    done
    say "Health check $url → ${code:-no answer}"
    return 1
}

case "$CMD" in

preflight)
    PHP="$1"
    [ -d "$APP" ] || fail "$APP does not exist. Run scripts/server-init.sh first."
    [ -f "$SHARED/.env" ] || fail "$SHARED/.env is missing. Run scripts/server-init.sh first."
    [ -x "$PHP" ] || fail "PHP not found at $PHP (set DEPLOY_PHP in .deploy.env)."
    "$PHP" -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' || fail "$PHP is PHP $("$PHP" -r 'echo PHP_VERSION;'); 8.3+ is needed."
    command -v rsync >/dev/null || fail "rsync is not available on the server."
    grep -q '^APP_KEY=base64:' "$SHARED/.env" || fail "APP_KEY is empty in $SHARED/.env. Run scripts/server-init.sh."
    grep -Eq '^DB_DATABASE=.+' "$SHARED/.env" || fail "DB_DATABASE is empty in $SHARED/.env."
    grep -q '^APP_DEBUG=false' "$SHARED/.env" || fail "APP_DEBUG must be false in $SHARED/.env."
    [ -n "$(app_url)" ] || fail "APP_URL is empty in $SHARED/.env."
    mkdir -p "$RELEASES"; shared_storage
    say "PHP $("$PHP" -r 'echo PHP_VERSION;'), $(df -h "$APP" 2>/dev/null | awk 'NR==2 {print $4" free"}')"
    echo "LIVE=$(live_release)"
    echo "APP_URL=$(app_url)"
    ;;

init)
    mkdir -p "$RELEASES" "$SHARED"; shared_storage
    say "Folders ready under $APP"
    if [ -f "$SHARED/.env" ]; then echo "ENV=exists"; else echo "ENV=missing"; fi
    ;;

activate)
    PHP="$1"; RELEASE="$2"; KEEP="$3"; SHA="$4"
    DIR="$RELEASES/$RELEASE"
    [ -d "$DIR" ] || fail "$DIR was not uploaded."
    PREVIOUS="$(live_release)"
    # The web server (another user) must reach public/: folders 755, never 700.
    chmod 755 "$DIR" "$DIR/public"
    cd "$DIR"
    shared_storage

    # Shared .env and storage; this release's own bootstrap/cache.
    rm -rf "$DIR/storage" "$DIR/.env"
    ln -s "$SHARED/storage" "$DIR/storage"
    ln -s "$SHARED/.env" "$DIR/.env"
    mkdir -p "$DIR/bootstrap/cache"
    rm -f "$DIR"/bootstrap/cache/{config,routes-v7,events}.php
    printf '%s\n' "$SHA" > "$DIR/REVISION"

    # APP_URL with www: flip the canonical-host redirect in public/.htaccess (non-www is the default).
    case "$(app_url)" in https://www.*)
        sed -i -e '/# >>> non-www/,/# <<< non-www/d' -e 's/^\( *\)#www# /\1/' public/.htaccess
        say "Canonical host: www (from APP_URL)" ;;
    esac

    "$PHP" artisan --version >/dev/null || fail "artisan does not start in the new release."
    "$PHP" artisan storage:link --force >/dev/null
    # config, routes, views, events (+ Filament's component cache), built before anyone is sent here.
    "$PHP" artisan optimize

    # Maintenance mode only when there are migrations to run; staff can still get in with the bypass link.
    DOWN=0
    # First deploy: no migrations table yet, migrate:status fails, so treat it as pending.
    STATUS="$("$PHP" artisan migrate:status --pending 2>&1)" || STATUS="Pending"
    if grep -Eq '\bPending\b' <<<"$STATUS"; then
        SECRET="$(head -c 18 /dev/urandom | od -An -tx1 | tr -d ' \n')"
        "$PHP" artisan down --secret="$SECRET" --retry=30 --refresh=15 >/dev/null
        DOWN=1
        say "Maintenance mode on. Bypass: $(app_url)/$SECRET"
        if ! "$PHP" artisan migrate --force; then
            "$PHP" artisan up >/dev/null || true
            rm -rf "$DIR"
            fail "Migration failed: the live site still runs $PREVIOUS (maintenance mode is off). Read the error above."
        fi
    else
        say "No pending migrations."
    fi

    switch_to "$RELEASE"
    say "current → releases/$RELEASE"
    "$PHP" artisan queue:restart >/dev/null
    [ "$DOWN" = 1 ] && "$PHP" artisan up >/dev/null && say "Maintenance mode off."

    if ! healthy; then
        if [ -n "$PREVIOUS" ] && [ -d "$RELEASES/$PREVIOUS" ]; then
            switch_to "$PREVIOUS"
            "$PHP" artisan queue:restart >/dev/null || true
            say "ROLLED BACK: current → releases/$PREVIOUS. Migrations that ran stay in the database."
        fi
        rm -rf "$DIR"
        fail "The new release did not answer /up with 200 and was deleted. Check $SHARED/storage/logs."
    fi
    printf '%s\n' "$RELEASE" >> "$HISTORY"

    # Keep the newest KEEP releases; never delete the live one or the one before it.
    LIVE="$(live_release)"
    find "$RELEASES" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | sort -r | tail -n +"$((KEEP + 1))" | while read -r old; do
        [ "$old" = "$LIVE" ] || [ "$old" = "$PREVIOUS" ] || { rm -rf "${RELEASES:?}/$old"; say "Removed old release $old"; }
    done
    ;;

rollback)
    PHP="$1"
    LIVE="$(live_release)"
    [ -n "$LIVE" ] || fail "No live release to roll back from."
    # Walk back through the releases that went live: skip the live one and any that were pruned.
    HIST=()
    [ -f "$HISTORY" ] && mapfile -t HIST < "$HISTORY"
    i=$((${#HIST[@]} - 1))
    while [ "$i" -ge 0 ] && { [ "${HIST[$i]}" = "$LIVE" ] || [ ! -d "$RELEASES/${HIST[$i]}" ]; }; do i=$((i - 1)); done
    [ "$i" -ge 0 ] || fail "No earlier release that went live is left on the server."
    PREV="${HIST[$i]}"
    switch_to "$PREV"
    printf '%s\n' "${HIST[@]:0:$((i + 1))}" > "$HISTORY"
    cd "$APP/current"
    "$PHP" artisan queue:restart >/dev/null || true
    "$PHP" artisan up >/dev/null 2>&1 || true
    say "current → releases/$PREV (was $LIVE). The database is not rolled back."
    healthy || fail "releases/$PREV does not answer /up either. Check $SHARED/storage/logs."
    ;;

seed)
    PHP="$1"
    cd "$APP/current" 2>/dev/null || fail "No live release yet: run make deploy first."
    # Re-read shared/.env: ADMIN_* may have been filled in after the deploy cached the config.
    "$PHP" artisan config:cache >/dev/null
    "$PHP" artisan db:seed --class='Database\Seeders\ProductionSeeder' --force
    ;;

grant-agency)
    PHP="$1"; EMAIL="$2"
    cd "$APP/current"
    "$PHP" artisan agency:grant "$EMAIL"
    ;;

clear-seed-passwords)
    PHP="$1"
    sed -i -e 's/^ADMIN_PASSWORD=.*/ADMIN_PASSWORD=/' -e 's/^AGENCY_PASSWORD=.*/AGENCY_PASSWORD=/' "$SHARED/.env"
    cd "$APP/current" && "$PHP" artisan config:cache >/dev/null
    say "ADMIN_PASSWORD and AGENCY_PASSWORD emptied in shared/.env."
    ;;

check)
    PHP="$1"; MAIL_TO="${2:-}"
    cd "$APP/current" 2>/dev/null || fail "No live release yet: run make deploy first."
    FAILS=0
    line() { if [ "$1" = 1 ]; then printf '\033[32mPASS\033[0m  %s\n' "$2"; else printf '\033[31mFAIL\033[0m  %s — %s\n' "$2" "$3"; FAILS=$((FAILS + 1)); fi; }

    printf 'Server  %s (PHP %s at %s), release %s\n\n' "$(hostname)" "$("$PHP" -r 'echo PHP_VERSION;')" "$PHP" "$(cat REVISION 2>/dev/null | cut -c1-7)"
    if crontab -l 2>/dev/null | grep -v '^#' | grep "artisan schedule:run" >/dev/null; then
        line 1 "Cron line for schedule:run is installed"
    else
        line 0 "Cron line for schedule:run is installed" "add it in cPanel › Cron Jobs (docs/DEPLOY-CHEMICLOUD.md)"
    fi
    FAILED_JOBS="$("$PHP" artisan tinker --execute='echo DB::table("failed_jobs")->where("failed_at", ">", now()->subDay())->count();' 2>/dev/null | tail -1 || echo '?')"
    QUEUED="$("$PHP" artisan tinker --execute='echo DB::table("jobs")->where("created_at", "<", now()->subMinutes(5)->timestamp)->count();' 2>/dev/null | tail -1 || echo '?')"
    if [ "$QUEUED" = "0" ]; then line 1 "No job has waited in the queue more than 5 minutes"; else line 0 "No job has waited in the queue more than 5 minutes" "$QUEUED waiting: is the cron running?"; fi
    if [ "$FAILED_JOBS" = "0" ]; then line 1 "No failed jobs in the last 24 hours"; else line 0 "No failed jobs in the last 24 hours" "$FAILED_JOBS failed: php artisan queue:failed"; fi
    PERMS="storage/app/private (700) and .env (600) are readable only by your user"
    if [ "$(stat -c %a "$SHARED/storage/app/private")" = 700 ] && [ "$(stat -c %a "$SHARED/.env")" = 600 ]; then line 1 "$PERMS"; else line 0 "$PERMS" "chmod 700 $SHARED/storage/app/private; chmod 600 $SHARED/.env"; fi
    echo
    RC=0
    if [ -n "$MAIL_TO" ]; then "$PHP" artisan prod:check --mail="$MAIL_TO" || RC=$?; else "$PHP" artisan prod:check || RC=$?; fi
    [ "$FAILS" = 0 ] && [ "$RC" = 0 ] || exit 1
    ;;

*)
    fail "Unknown command '$CMD'."
    ;;
esac
