#!/usr/bin/env bash
# Prepares the projects the scenarios run on, from Packagist:
#   <dir>/blog     luany new + make:feature Post            (01, 02, 06)
#   <dir>/starter  luany new --starter, with accounts        (04, 06, 07)
# Usage: prepare.sh <dir>
set -euo pipefail
export LUANY_NO_UPDATE_CHECK=1
DIR=$1
mkdir -p "$DIR"; cd "$DIR"

# Until 2.0 is released, `luany new` has to get the 2.x branches: a composer
# that adds the version to create-project. Delete this block at the release.
COMPOSER_BIN=$(command -v composer); SHIM=$(mktemp -d); trap 'rm -r "$SHIM"' EXIT
printf '#!/bin/sh\nif [ "$1" = create-project ]; then exec "%s" "$@" "^2.0@dev"; fi\nexec "%s" "$@"\n' "$COMPOSER_BIN" "$COMPOSER_BIN" > "$SHIM/composer"
chmod +x "$SHIM/composer"; export PATH="$SHIM:$PATH"

rm -rf blog starter

echo "== blog"
luany new blog -n --no-git
(cd blog && luany make:feature Post title:string body:text published:boolean && luany migrate)

echo "== starter"
luany new starter --starter -n --no-git
echo "ready: $DIR"
