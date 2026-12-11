#!/usr/bin/env bash
# Destin Rent A Car — switch `current` back to the previous release (make rollback).
# Only the code goes back: the database keeps any migrations the newer release ran. docs/DEPLOY-CHEMICLOUD.md
set -Eeuo pipefail
# shellcheck source=deploy/common.sh
. "$(dirname "${BASH_SOURCE[0]}")/deploy/common.sh"

ssh_reachable
say "Rolling back $TARGET:$DEPLOY_PATH/current to the previous release"
if [ "${1:-}" != "--yes" ]; then
    printf 'Roll back the live site? [y/N] '
    read -r answer
    case "$answer" in y|Y|yes|YES) ;; *) fail "Aborted." ;; esac
fi
remote_script rollback "$DEPLOY_PATH" "$DEPLOY_PHP" || fail "Rollback failed (see above)."
say "Done. Run make prod-check."
