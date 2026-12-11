#!/usr/bin/env bash
# =============================================================================
# Destin Rent A Car — deploy main from your Mac to ChemiCloud over SSH (make deploy).
#
#   scripts/deploy.sh               lint + tests, build, upload, migrate, switch, health check
#   scripts/deploy.sh --check       preflight only: config, git, SSH, server folders and .env; changes nothing
#   scripts/deploy.sh --build-only  build the release folder locally and stop (no SSH)
#   scripts/deploy.sh --yes         skip the confirmation prompt
#   scripts/deploy.sh --skip-tests  emergencies only: skip make lint / make test-all
#
# 1. Reads .deploy.env. Needs a clean working tree on main, equal to origin/main.
# 2. make lint + make test-all.
# 3. Builds from a clean `git archive` of that commit in a temp folder:
#    composer install --no-dev --optimize-autoloader, npm ci && npm run build.
# 4. rsync over SSH into <DEPLOY_PATH>/releases/<timestamp> (unchanged files are hard-linked to the live release).
# 5. On the server (scripts/deploy/remote.sh activate): link shared/.env and shared/storage, storage:link,
#    optimize (config/route/view/event caches), maintenance mode with a secret bypass while migrate --force
#    runs, atomic switch of `current`, queue:restart, health check on /up, keep the last 5 releases.
#    If /up does not answer 200, `current` goes back to the previous release by itself.
# See docs/DEPLOY-CHEMICLOUD.md.
# =============================================================================
set -Eeuo pipefail

CHECK_ONLY=0; BUILD_ONLY=0; ASSUME_YES=0; SKIP_TESTS=0
for arg in "$@"; do
    case "$arg" in
        --check) CHECK_ONLY=1 ;;
        --build-only) BUILD_ONLY=1 ;;
        --yes|-y) ASSUME_YES=1 ;;
        --skip-tests) SKIP_TESTS=1 ;;
        -h|--help) sed -n '2,22p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
        *) printf 'Unknown option: %s\n' "$arg" >&2; exit 2 ;;
    esac
done

if [ "$BUILD_ONLY" = 1 ]; then
    # No server needed: skip .deploy.env.
    REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"; cd "$REPO_ROOT" || exit 1
    say()  { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
    fail() { printf '\033[1;31mERROR:\033[0m %s\n' "$*" >&2; exit 1; }
else
    # shellcheck source=deploy/common.sh
    . "$(dirname "${BASH_SOURCE[0]}")/deploy/common.sh"
fi

# --- git: clean, on main, pushed ----------------------------------------------
BRANCH="$(git symbolic-ref --quiet --short HEAD || echo '(detached)')"
if [ -n "$(git status --porcelain)" ]; then
    git status --short | sed -n '1,15p' >&2
    fail "Working tree is not clean (untracked files count too). Commit or stash first."
fi
if [ "$BUILD_ONLY" = 0 ]; then
    [ "$BRANCH" = "main" ] || fail "You are on '$BRANCH'. Deploys go from main: git switch main && git pull."
    git fetch --quiet origin main || fail "Could not reach GitHub (git fetch origin main)."
    [ "$(git rev-parse HEAD)" = "$(git rev-parse origin/main)" ] \
        || fail "Local main ($(git rev-parse --short HEAD)) differs from origin/main ($(git rev-parse --short origin/main)). Pull or push until they match."
fi
SHA="$(git rev-parse HEAD)"
RELEASE="$(date -u +%Y%m%d-%H%M%S)"

# --- server preflight -----------------------------------------------------------
LIVE=""; APP_URL=""
if [ "$BUILD_ONLY" = 0 ]; then
    say "Target:  $TARGET:$DEPLOY_PATH (port $DEPLOY_PORT)"
    say "Commit:  $(git log -1 --format='%h %s' "$SHA")"
    ssh_reachable
    PRE="$(remote_script preflight "$DEPLOY_PATH" "$DEPLOY_PHP")" || fail "Server preflight failed (see above)."
    printf '%s\n' "$PRE" | grep -v '^\(LIVE\|APP_URL\)=' || true
    LIVE="$(printf '%s\n' "$PRE" | sed -n 's/^LIVE=//p')"
    APP_URL="$(printf '%s\n' "$PRE" | sed -n 's/^APP_URL=//p')"
    say "Live:    ${LIVE:-(nothing yet: first deploy)}   Site: $APP_URL"
    if [ "$CHECK_ONLY" = 1 ]; then say "Preflight passed. Nothing was changed."; exit 0; fi
    if [ "$ASSUME_YES" = 0 ]; then
        printf 'Deploy %s to %s? [y/N] ' "$(git rev-parse --short "$SHA")" "$APP_URL"
        read -r answer
        case "$answer" in y|Y|yes|YES) ;; *) fail "Aborted." ;; esac
    fi
fi

# --- lint and tests -------------------------------------------------------------
if [ "$SKIP_TESTS" = 0 ] && [ "$BUILD_ONLY" = 0 ]; then
    say "make lint"
    make lint >/dev/null || fail "make lint failed. Run it to see why."
    say "make test-all (MySQL testing database must be up: make up)"
    make test-all || fail "Tests failed. Nothing was uploaded."
elif [ "$SKIP_TESTS" = 1 ]; then
    say "Skipping lint and tests (--skip-tests)."
fi

# --- build in a clean export ------------------------------------------------------
command -v composer >/dev/null || fail "composer is not installed on this Mac."
command -v npm >/dev/null || fail "npm is not installed on this Mac."
BUILD="$(mktemp -d "${TMPDIR:-/tmp}/drc-release.XXXXXX")"
# mktemp makes it 700 and rsync -a copies that: the web server could not read public/ on the server.
chmod 755 "$BUILD"
cleanup() { [ "$BUILD_ONLY" = 1 ] || rm -rf "$BUILD"; }
trap cleanup EXIT

say "Building $SHA in $BUILD"
git archive --format=tar "$SHA" | tar -xf - -C "$BUILD"
(
    cd "$BUILD"
    # No .env in the build: artisan runs on defaults (package discovery, Filament assets).
    export APP_ENV=production APP_DEBUG=false CACHE_STORE=array SESSION_DRIVER=array DB_CONNECTION=sqlite DB_DATABASE=:memory:
    composer install --no-dev --optimize-autoloader --no-interaction --no-progress --prefer-dist --quiet
    npm ci --no-audit --no-fund --loglevel=error
    VITE_APP_NAME="Destin Rent A Car" NODE_ENV=production npm run build >/dev/null
) || fail "Build failed."
[ -f "$BUILD/public/build/manifest.json" ] || fail "The build produced no public/build/manifest.json."
[ -d "$BUILD/public/js/filament" ] || fail "Filament's assets were not published to public/js/filament."

# Only what runs in production goes up. storage/ and .env come from shared/ on the server.
(
    cd "$BUILD"
    rm -rf node_modules tests .github coverage qa-screenshots docker docker-compose.yml storage .env .env.* \
        playwright.config.js phpunit.xml phpstan.neon pint.json lighthouse-budget.json .editorconfig .npmrc \
        docs ./*.md .deploy.env.example .gitattributes .gitignore scripts/*.mjs scripts/*.py public/hot bootstrap/cache/config.php bootstrap/cache/routes-v7.php
    printf '%s\n' "$SHA" > REVISION
)
say "Release folder: $(du -sh "$BUILD" | awk '{print $1}')"

if [ "$BUILD_ONLY" = 1 ]; then
    say "Build only: $BUILD (delete it when you are done)."
    exit 0
fi

# --- upload -----------------------------------------------------------------------
say "Uploading to releases/$RELEASE"
LINK_DEST=()
[ -n "$LIVE" ] && LINK_DEST=(--link-dest="$DEPLOY_PATH/releases/$LIVE/")
rsync -az --delete ${LINK_DEST[@]+"${LINK_DEST[@]}"} -e "ssh ${SSH_OPTS[*]}" "$BUILD/" "$TARGET:$DEPLOY_PATH/releases/$RELEASE/" \
    || fail "Upload failed. Nothing changed on the live site (releases/$RELEASE may be half-uploaded; the next deploy ignores it)."

# --- activate on the server ---------------------------------------------------------
say "Activating on the server"
REMOTE_SCRIPT_FILE="$BUILD/scripts/deploy/remote.sh"
export REMOTE_SCRIPT_FILE
if ! remote_script activate "$DEPLOY_PATH" "$DEPLOY_PHP" "$RELEASE" "$DEPLOY_KEEP_RELEASES" "$SHA"; then
    fail "Deploy FAILED. The server kept or restored the previous release; read the lines above. Logs: $DEPLOY_PATH/shared/storage/logs"
fi

# --- second health check, from here -------------------------------------------------
CODE="$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$APP_URL/up" || true)"
if [ "$CODE" != "200" ]; then
    warn "$APP_URL/up answers ${CODE:-nothing} from this Mac. Rolling back."
    remote_script rollback "$DEPLOY_PATH" "$DEPLOY_PHP" || true
    fail "Rolled back to the previous release. Check DNS/SSL and $DEPLOY_PATH/shared/storage/logs."
fi
say "Deployed $(git rev-parse --short "$SHA") as releases/$RELEASE. $APP_URL/up → 200."
say "Next: make prod-check"
