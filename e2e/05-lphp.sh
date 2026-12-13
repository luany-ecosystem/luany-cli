#!/usr/bin/env bash
# Scenario 5 — L4 (.lphp) in a starter project: compile, line mapping,
# --check, the pre-commit hook, compile errors, HTTP.
# Usage: 05-lphp.sh <starter dir to copy> <work dir> [port]
. "$(dirname "$0")/lib.sh"
SRC=$1; APP=$2; PORT=${3:-8105}
rm -rf "$APP"; cp -r "$SRC" "$APP"; cd "$APP"
rm -rf storage/rate-limits

section "Setup"
git init -q && git add -A && git -c user.name=e2e -c user.email=e2e@exemplo.ao commit -qm base && ok "git repo"
composer require -q luany/lphp 2>&1 | tail -2; [ -f vendor/bin/lphp ] && ok "composer require luany/lphp" || fail "luany/lphp not installed"

# An existing controller converted to .lphp, and a new one using most of the vocabulary.
rm app/Controllers/InicioControlador.php
cat > app/Controllers/InicioControlador.lphp <<'LPHP'
<?php

namespace App\Controllers;

classe InicioControlador estende Controller
{
    publico funcao index(): string
    {
        retornar vista('pages.inicio');
    }
}
LPHP
cat > app/Controllers/EncomendaControlador.lphp <<'LPHP'
<?php

namespace App\Controllers;

usar Luany\Core\Http\Request;

classe EncomendaControlador estende Controller
{
    privado constante IVA = 0.14;

    publico funcao __construtor(protegido apenasleitura string $moeda = 'AOA') {}

    publico funcao total(Request $requisicao): array
    {
        $itens = [['preco' => 1000, 'qtd' => 2], ['preco' => 500, 'qtd' => 0], ['preco' => 250, 'qtd' => 4]];
        $total = 0.0;
        paracada ($itens como $item) {
            se ($item['qtd'] <= 0) {
                continuar;
            } senaose ($item['qtd'] > 100) {
                interromper;
            }
            $total += $item['preco'] * $item['qtd'];
        }
        $escalao = corresponder (true) {
            $total >= 5000 => 'grande',
            padrao => 'pequena',
        };
        // "se", "retornar" e "classe" dentro de strings e comentários ficam intactos
        retornar ['total' => $total * (1 + estatico::IVA), 'escalao' => $escalao, 'moeda' => $this->moeda, 'texto' => 'se retornar classe'];
    }

    publico funcao falhar(): string
    {
        tentar {
            lancar novo \RuntimeException('falha-lphp-e2e');
        } capturar (\LogicException $e) {
            retornar 'nunca';
        } finalmente {
            $x = 1;
        }
    }
}
LPHP
cat > routes/zz-lphp.php <<'PHP'
<?php
use App\Controllers\EncomendaControlador;
use Luany\Pt\Rota;
Rota::get('/encomenda/total', [EncomendaControlador::class, 'total']);
Rota::get('/encomenda/falhar', [EncomendaControlador::class, 'falhar']);
PHP

section "Compile"
OUT=$(luany compilar 2>&1); echo "$OUT" | grep -q "pre-commit" && ok "luany compilar (installs the hook)" || fail "luany compilar" "$OUT"
for f in InicioControlador EncomendaControlador; do
    [ -s "app/Controllers/$f.php" ] && ok "$f.php generated" || fail "$f.php missing"
done
head -1 app/Controllers/EncomendaControlador.php | grep -q "@lphp" && ok "line 1: @lphp header" || fail "no @lphp header" "$(head -2 app/Controllers/EncomendaControlador.php)"
[ "$(wc -l < app/Controllers/EncomendaControlador.lphp)" = "$(wc -l < app/Controllers/EncomendaControlador.php)" ] && ok "same number of lines" || fail "line count differs"
php -l app/Controllers/EncomendaControlador.php >/dev/null && ok "php -l on the generated file" || fail "generated file is not valid PHP"
grep -q "'se retornar classe'" app/Controllers/EncomendaControlador.php && ok "strings untouched" || fail "string was translated"
grep -q '"se", "retornar" e "classe"' app/Controllers/EncomendaControlador.php && ok "comments untouched" || fail "comment was translated"
LINE=$(grep -n "lancar novo" app/Controllers/EncomendaControlador.lphp | cut -d: -f1)
sed -n "${LINE}p" app/Controllers/EncomendaControlador.php | grep -q "throw new" && ok "lancar novo → throw new on the same line ($LINE)" || fail "line $LINE moved"
OUT=$(luany compilar 2>&1); J=$(luany compilar --json); printf '%s' "$J" | grep -q '"ok": true' && ok "compilar --json" || fail "compilar --json" "$J"
luany compilar --check >/dev/null 2>&1 && ok "--check passes when up to date" || fail "--check fails on fresh output"

section "HTTP"
start_server "$APP" "$PORT"
req GET /; expect_status 200 "início from InicioControlador.lphp"
req GET /encomenda/total -H "Accept: application/json"; expect_status 200 "encomenda/total"
printf '%s' "$BODY" | php -r '$j=json_decode(stream_get_contents(STDIN),true); exit(abs($j["total"]-3420)<0.001 && $j["escalao"]==="pequena" && $j["moeda"]==="AOA" ? 0 : 1);' \
    && ok "result: 3000 × 1.14 = 3420, pequena, AOA" || fail "wrong result" "$BODY"
req GET /encomenda/falhar; expect_status 500 "lancar → 500"; expect_body "falha-lphp-e2e" "exception message"
expect_body "EncomendaControlador.php" "debug page names the generated file"
TEXT=$(printf '%s' "$BODY" | sed 's/<[^>]*>/ /g' | tr -s ' \n' ' ')
printf '%s' "$TEXT" | grep -qE "EncomendaControlador\.php Line $LINE " && ok "…at line $LINE, the same line as in the .lphp" || fail "debug page line is not $LINE" "$(printf '%s' "$TEXT" | grep -oE 'Line [0-9]+' | head -1)"
stop_server "$PORT"

section "--check and the pre-commit hook"
sed -i "s/'AOA'/'USD'/" app/Controllers/EncomendaControlador.lphp
luany compilar --check >/dev/null 2>&1 && fail "--check passed with an outdated .php" || ok "--check fails when a .lphp changed"
git add -A
git -c user.name=e2e -c user.email=e2e@exemplo.ao commit -qm stale >/dev/null 2>&1 && fail "hook let an outdated .php be committed" || ok "pre-commit refuses an outdated .php"
luany compilar >/dev/null 2>&1; git add -A
git -c user.name=e2e -c user.email=e2e@exemplo.ao commit -qm fresh >/dev/null 2>&1 && ok "commit after compilar" || fail "commit refused after compilar"
echo "/* à mão */" >> app/Controllers/EncomendaControlador.php; git add -A
git -c user.name=e2e -c user.email=e2e@exemplo.ao commit -qm edited >/dev/null 2>&1 && fail "hook accepted a hand-edited .php" || ok "pre-commit refuses a hand-edited .php"
luany compilar >/dev/null 2>&1; git add -A; git -c user.name=e2e -c user.email=e2e@exemplo.ao commit -qm fix >/dev/null 2>&1

section "Compile errors"
cp app/Controllers/EncomendaControlador.php /tmp/e2e-before.php
sed -i '0,/retornar \[/s//retornar retornar [/' app/Controllers/EncomendaControlador.lphp
OUT=$(luany compilar 2>&1); CODE=$?
[ "$CODE" -ne 0 ] && ok "syntax error → exit $CODE" || fail "compilar succeeded on a syntax error" "$OUT"
echo "$OUT" | grep -q "retornar" && ok "message uses the Portuguese word" || fail "message without the written word" "$OUT"
echo "$OUT" | grep -qE "EncomendaControlador.lphp.*[0-9]+|linha|line" && ok "message points to the .lphp and line" || fail "no file/line in the message" "$OUT"
cmp -s /tmp/e2e-before.php app/Controllers/EncomendaControlador.php && ok "previous .php kept" || fail "the .php was overwritten on error"
rm -f /tmp/e2e-before.php
summary
