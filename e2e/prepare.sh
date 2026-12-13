#!/usr/bin/env bash
# Prepares the projects the scenarios run on, from Packagist:
#   <dir>/blog     luany new + make:feature Post            (01, 02, 06)
#   <dir>/loja     luany novo, Portuguese, criar:funcionalidade (03, 06)
#   <dir>/starter  composer create-project luany/starter     (04, 05, 06)
# Usage: prepare.sh <dir>
set -euo pipefail
export LUANY_NO_UPDATE_CHECK=1
DIR=$1
mkdir -p "$DIR"; cd "$DIR"
rm -rf blog loja starter

echo "== blog"
luany new blog -n --no-git
(cd blog && luany make:feature Post title:string body:text published:boolean && luany migrate)

echo "== loja"
luany novo loja -n --no-git
cd loja
sed -i 's/^LUANY_SYNTAX=.*/LUANY_SYNTAX=pt/; s/^LUANY_DEV_LANGUAGE=.*/LUANY_DEV_LANGUAGE=pt/; s/^APP_LOCALE=.*/APP_LOCALE=pt_AO/' .env
composer require -q luany/pt
luany criar:funcionalidade Produto nome:texto preco:decimal descricao:texto_longo? ativo:booleano
luany migrar
cd ..

echo "== starter"
composer create-project -q luany/starter starter
(cd starter && luany migrar)
echo "ready: $DIR"
