#!/usr/bin/env bash
# Destin Rent A Car — `make prod-check`: checks the LIVE server over SSH and prints PASS or FAIL per line.
#   PHP version and extensions, debug off, HTTPS + HSTS + redirects, compression and cache headers, cron and queue
#   (heartbeats, waiting and failed jobs), uploads private, storage writable, backups and the nightly dump,
#   Stripe live keys, sitemap.xml and robots.txt, and a test email (to DEPLOY_TEST_EMAIL or the first argument).
# Exits 1 when anything fails. Never prints a key or a password.
set -Eeuo pipefail
# shellcheck source=deploy/common.sh
. "$(dirname "${BASH_SOURCE[0]}")/deploy/common.sh"

MAIL_TO="${1:-${DEPLOY_TEST_EMAIL:-}}"
[ -z "$MAIL_TO" ] || grep -Eq '^[^@ ]+@[^@ ]+\.[^@ ]+$' <<<"$MAIL_TO" || fail "'$MAIL_TO' is not an email address."
ssh_reachable
[ -n "$MAIL_TO" ] || warn "No test email: set DEPLOY_TEST_EMAIL in .deploy.env or run make prod-check MAIL=you@example.com"
remote_script check "$DEPLOY_PATH" "$DEPLOY_PHP" "$MAIL_TO"
