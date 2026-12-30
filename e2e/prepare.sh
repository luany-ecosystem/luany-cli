#!/usr/bin/env bash
# Prepares the projects the scenarios run on, from Packagist:
#   <dir>/blog     luany new + make:feature Post            (01, 02, 06)
#   <dir>/starter  luany/starter 1.x, with accounts         (04, 06, 07)
# Usage: prepare.sh <dir>
set -euo pipefail
export LUANY_NO_UPDATE_CHECK=1
DIR=$1
mkdir -p "$DIR"; cd "$DIR"
rm -rf blog starter

echo "== blog"
luany new blog -n --no-git
(cd blog && luany make:feature Post title:string body:text published:boolean && luany migrate)

echo "== starter"
LUANY_CLI=1 composer create-project -n -- luany/starter starter "^1.6"
(cd starter && touch database/database.sqlite && luany migrate)
echo "ready: $DIR"
