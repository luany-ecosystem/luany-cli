#!/usr/bin/env bash
# Scenario 3 — Portuguese project: LUANY_SYNTAX=pt, APP_LOCALE=pt_AO, luany/pt,
# `luany criar:funcionalidade Produto nome:texto preco:decimal descricao:texto_longo? ativo:booleano`.
# Usage: 03-loja.sh <project dir> [port]
. "$(dirname "$0")/lib.sh"
APP=$1; PORT=${2:-8103}
start_server "$APP" "$PORT"

section "Páginas"
req GET /produtos;          expect_status 200 "lista (vazia)"
req GET /produtos/criar;   expect_status 200 "formulário"; T=$(token)
[ -n "$T" ] && ok "token CSRF" || fail "sem token CSRF" "$BODY"

section "Validação em português"
req POST /produtos --data-urlencode "_token=$T" --data-urlencode "nome=" --data-urlencode "preco=abc"
expect_status 302 "dados inválidos voltam ao formulário"; expect_location "/produtos/criar" "redireciona"
req GET /produtos/criar
expect_body 'class="form-error">O campo nome é obrigatório' "erro do nome mostrado, em português"
expect_body 'class="form-error">' "erros mostrados no formulário"
expect_body 'lang="pt-AO"' "html lang=pt-AO (APP_LOCALE=pt_AO)"
expect_no_body "is required" "sem mensagens em inglês"
expect_body 'value="abc"' "valor anterior repovoado"

section "Criar / ler / atualizar / apagar"
T=$(token)
req POST /produtos --data-urlencode "_token=$T" --data-urlencode "nome=Café de Angola" --data-urlencode "preco=1250.5" --data-urlencode "descricao=Torrado em Luanda" -d ativo=1
expect_status 302 "criar"
req GET /produtos; expect_body "Café de Angola" "listado"; expect_body "Produto criado com sucesso." "mensagem flash"
ID=$(printf '%s' "$BODY" | grep -oP '/produtos/\K[0-9]+' | head -1); [ -n "$ID" ] && ok "id $ID" || fail "sem link para o produto" "$BODY"
req GET /produtos/$ID; expect_status 200 "ver"; expect_body "1250.50" "preço com 2 casas (decimal:2)"
req GET /produtos/$ID/editar; T=$(token)
req POST /produtos/$ID --data-urlencode "_token=$T" -d _method=PUT --data-urlencode "nome=Café" --data-urlencode "preco=900"
expect_status 302 "atualizar (sem ativo = falso)"
req GET /produtos/$ID; expect_body "Café" "nome atualizado"
# The row as the database stores it (sqlite, mysql or pgsql, from the project's .env).
(cd "$APP" && php -r 'require "vendor/autoload.php"; Dotenv\Dotenv::createImmutable(".")->safeLoad();
    $d = $_ENV["DB_CONNECTION"] ?? "sqlite";
    $p = $d === "sqlite" ? new PDO("sqlite:" . $_ENV["DB_NAME"])
        : new PDO("$d:host={$_ENV["DB_HOST"]};port={$_ENV["DB_PORT"]};dbname={$_ENV["DB_NAME"]}", $_ENV["DB_USER"], $_ENV["DB_PASS"]);
    echo json_encode($p->query("SELECT ativo, created_at, updated_at FROM produtos")->fetch(PDO::FETCH_ASSOC));') > /tmp/e2e-row.json
grep -q '"ativo":0\|"ativo":"0"\|"ativo":false' /tmp/e2e-row.json && ok "checkbox desmarcado guardado como 0" || fail "ativo não ficou 0" "$(cat /tmp/e2e-row.json)"
grep -q '"created_at":"20' /tmp/e2e-row.json && ok "datas automáticas" || fail "sem created_at" "$(cat /tmp/e2e-row.json)"
req GET /produtos/$ID/editar; T=$(token)
req POST /produtos/$ID --data-urlencode "_token=$T" -d _method=DELETE; expect_status 302 "apagar"
req GET /produtos/$ID; expect_status 404 "apagado → 404"
req GET /nao-existe; expect_status 404 "404"

summary
