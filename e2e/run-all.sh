#!/usr/bin/env bash
# Every scenario on the projects of prepare.sh. Without MySQL/PostgreSQL
# servers (E2E_DB unset), 06 is skipped.
# Usage: run-all.sh <dir>     E2E_DB="mysql pgsql" run-all.sh <dir>
DIR=$(cd "$1" && pwd)
HERE=$(cd "$(dirname "$0")" && pwd)
cd "$HERE"
FAILED=()
run() {
    local name=$1; shift
    printf '\n\033[1m######## %s\033[0m\n' "$name"
    bash "$@" || FAILED+=("$name")
}
run 01-blog    01-blog.sh "$DIR/blog"
run 02-ops     02-ops.sh "$DIR/blog"
run 03-loja    03-loja.sh "$DIR/loja"
run 04-starter 04-starter.sh "$DIR/starter"
run 05-lphp    05-lphp.sh "$DIR/starter" "$DIR/starter-lphp"
for driver in ${E2E_DB:-}; do
    run "06-$driver" 06-db.sh "$driver" "$DIR/blog" "$DIR/starter" "$DIR/loja" "$DIR/db"
done
echo
if [ ${#FAILED[@]} -eq 0 ]; then printf '\033[32mall scenarios passed\033[0m\n'; else printf '\033[31mfailed: %s\033[0m\n' "${FAILED[*]}"; exit 1; fi
