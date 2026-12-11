# shellcheck shell=bash
# Shared by scripts/deploy.sh, rollback.sh, server-init.sh and prod-check.sh (run on your Mac).
# Loads .deploy.env, checks every value, and defines remote() / remote_script() over SSH (key only, no prompts).

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd -P)"
cd "$REPO_ROOT" || exit 1

say()  { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33mWARN:\033[0m %s\n' "$*" >&2; }
fail() { printf '\033[1;31mERROR:\033[0m %s\n' "$*" >&2; exit 1; }

[ -f .deploy.env ] || fail "Missing .deploy.env: cp .deploy.env.example .deploy.env and fill it in (docs/DEPLOY-CHEMICLOUD.md)."
# shellcheck source=/dev/null
. ./.deploy.env

DEPLOY_PORT="${DEPLOY_PORT:-21098}"
DEPLOY_PHP="${DEPLOY_PHP:-/usr/local/bin/php}"
DEPLOY_KEEP_RELEASES="${DEPLOY_KEEP_RELEASES:-5}"

[ -n "${DEPLOY_HOST:-}" ] || fail "DEPLOY_HOST is empty in .deploy.env."
[ -n "${DEPLOY_USER:-}" ] || fail "DEPLOY_USER is empty in .deploy.env."
[ -n "${DEPLOY_PATH:-}" ] || fail "DEPLOY_PATH is empty in .deploy.env."
grep -Eq '^[A-Za-z0-9.-]+$' <<<"$DEPLOY_HOST" || fail "DEPLOY_HOST has unexpected characters."
grep -Eq '^[A-Za-z0-9._-]+$' <<<"$DEPLOY_USER" || fail "DEPLOY_USER has unexpected characters."
grep -Eq '^[0-9]+$' <<<"$DEPLOY_PORT" || fail "DEPLOY_PORT must be a number."
grep -Eq '^[0-9]+$' <<<"$DEPLOY_KEEP_RELEASES" && [ "$DEPLOY_KEEP_RELEASES" -ge 2 ] || fail "DEPLOY_KEEP_RELEASES must be 2 or more (rollback needs the previous release)."
grep -Eq '^/[A-Za-z0-9._/-]+$' <<<"$DEPLOY_PATH" || fail "DEPLOY_PATH must be an absolute path, e.g. /home/cpuser/destinrentacar."
case "$DEPLOY_PATH" in */public_html|*/public_html/*) fail "DEPLOY_PATH must not be inside public_html: .env and storage would be on the web." ;; esac
DEPLOY_PATH="${DEPLOY_PATH%/}"
grep -Eq '^/[A-Za-z0-9._/-]+$' <<<"$DEPLOY_PHP" || fail "DEPLOY_PHP must be an absolute path."

SSH_OPTS=(-p "$DEPLOY_PORT" -o BatchMode=yes -o ConnectTimeout=15 -o ServerAliveInterval=30 -o LogLevel=ERROR)
if [ -n "${DEPLOY_SSH_KEY:-}" ]; then
    DEPLOY_SSH_KEY="${DEPLOY_SSH_KEY/#\~/$HOME}"
    [ -f "$DEPLOY_SSH_KEY" ] || fail "DEPLOY_SSH_KEY $DEPLOY_SSH_KEY does not exist."
    SSH_OPTS+=(-i "$DEPLOY_SSH_KEY" -o IdentitiesOnly=yes)
fi
TARGET="${DEPLOY_USER}@${DEPLOY_HOST}"

# remote 'command'  runs one command on the server; stdin goes to it (for uploads). remote_q: no stdin.
remote() { ssh "${SSH_OPTS[@]}" "$TARGET" "$@"; }
remote_q() { ssh -n "${SSH_OPTS[@]}" "$TARGET" "$@"; }

# remote_script <subcommand> [args…]  streams scripts/deploy/remote.sh from FILE (default: this checkout) and runs it.
remote_script() {
    local file="${REMOTE_SCRIPT_FILE:-$REPO_ROOT/scripts/deploy/remote.sh}"
    local args="" a
    for a in "$@"; do args="$args $(printf '%q' "$a")"; done
    ssh "${SSH_OPTS[@]}" "$TARGET" "bash -s -- $args" < "$file"
}

ssh_reachable() {
    remote_q true 2>/dev/null || fail "SSH to $TARGET on port $DEPLOY_PORT failed. Connect once by hand to accept the host key and check your key: ssh -p $DEPLOY_PORT $TARGET"
}
