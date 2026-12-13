#!/usr/bin/env bash
# Scenario 6 — a real database server (MySQL / PostgreSQL: local containers
# or CI services): copies the blog (01), the loja (03) and the starter (04),
# points them at the server and runs those scenarios again, plus migrations.
# Usage: 06-db.sh <mysql|pgsql> <blog dir> <starter dir> <loja dir> <work dir>
# Servers: see e2e/README.md (luany-e2e-mysql :3319, luany-e2e-pgsql :5439).
. "$(dirname "$0")/lib.sh"
DRIVER=$1; BLOG=$2; STARTER=$3; LOJA=$4; WORK=$5
HERE=$(cd "$(dirname "$0")" && pwd)
case "$DRIVER" in
    mysql) PORT_DB=3319 ;;
    pgsql) PORT_DB=5439 ;;
    *) echo "driver: mysql | pgsql"; exit 2 ;;
esac

# SQL on the server through PDO (works with local containers and CI services):
# sql <database|""> <statement…> — prints the first column of a query.
sql() {
    php -r '
        [$_, $driver, $port, $db] = $argv; $stmts = array_slice($argv, 4);
        [$user, $pass] = $driver === "mysql" ? ["root", "e2e-root"] : ["luany", "e2e-pass"];
        $db = $db !== "" ? $db : ($driver === "mysql" ? "mysql" : "postgres");
        $pdo = new PDO("$driver:host=127.0.0.1;port=$port;dbname=$db", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach ($stmts as $s) { $q = $pdo->query($s); if ($q->columnCount() > 0) { foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $v) echo $v, "\n"; } }
    ' "$DRIVER" "$PORT_DB" "$@"
}
# Fresh database <name> on the server.
fresh_db() {
    if [ "$DRIVER" = mysql ]; then
        sql "" "DROP DATABASE IF EXISTS $1" "CREATE DATABASE $1 CHARACTER SET utf8mb4" "GRANT ALL ON $1.* TO 'luany'@'%'"
    else
        sql "" "DROP DATABASE IF EXISTS $1" "CREATE DATABASE $1"
    fi
}
# Point a project's .env at the server (test credentials of our own container).
use_db() {
    sed -i '/^#\? \?DB_\(CONNECTION\|HOST\|PORT\|NAME\|USER\|PASS\|PASSWORD\)=/d' "$1/.env"
    printf 'DB_CONNECTION=%s\nDB_HOST=127.0.0.1\nDB_PORT=%s\nDB_NAME=%s\nDB_USER=luany\nDB_PASS=e2e-pass\n' "$DRIVER" "$PORT_DB" "$2" >> "$1/.env"
}
tables() {
    if [ "$DRIVER" = mysql ]; then
        sql "$1" "SHOW TABLES" | sort | tr '\n' ' '
    else
        sql "$1" "SELECT tablename FROM pg_tables WHERE schemaname='public' ORDER BY 1" | tr '\n' ' '
    fi
}

mkdir -p "$WORK"
section "Blog on $DRIVER"
B="$WORK/blog-$DRIVER"; rm -rf "$B"; cp -r "$BLOG" "$B"; rm -f "$B/storage/cache/routes.php"
fresh_db e2e_blog; use_db "$B" e2e_blog
cd "$B"
J=$(luany doctor --json); printf '%s' "$J" | php -r '$j=json_decode(stream_get_contents(STDIN),true); exit($j["data"]["healthy"]?0:1);' && ok "doctor: healthy on $DRIVER" || fail "doctor on $DRIVER" "$J"
OUT=$(luany migrate 2>&1) && ok "migrate" || fail "migrate" "$OUT"
T=$(tables e2e_blog); echo "$T" | grep -q posts && ok "tables: $T" || fail "posts table missing" "$T"
luany migrate:status --json | grep -q '"ran": true' && ok "migrate:status" || fail "migrate:status"
J=$(luany migrate:rollback --dry-run --json); printf '%s' "$J" | grep -q create_posts_table && ok "rollback --dry-run" || fail "rollback --dry-run" "$J"
OUT=$(luany migrate:rollback 2>&1); tables e2e_blog | grep -q posts && fail "rollback left posts" "$OUT" || ok "rollback drops posts"
OUT=$(luany migrate 2>&1) && ok "migrate again" || fail "migrate again" "$OUT"
OUT=$(luany migrate:fresh --force 2>&1) && tables e2e_blog | grep -q posts && ok "migrate:fresh --force" || fail "migrate:fresh" "$OUT"
cd "$HERE"
R=$(bash 01-blog.sh "$B" 8161 2>&1); printf '%s\n' "$R" | grep -E "✗" ; printf '%s' "$R" | grep -q " 0 failed" && ok "scenario 01 (CRUD over HTTP) on $DRIVER: $(printf '%s' "$R" | grep -oE '[0-9]+ passed')" || fail "scenario 01 on $DRIVER" "$(printf '%s' "$R" | grep -E 'passed')"

section "Loja (PT, decimal, boolean) on $DRIVER"
L="$WORK/loja-$DRIVER"; rm -rf "$L"; cp -r "$LOJA" "$L"
fresh_db e2e_loja; use_db "$L" e2e_loja
(cd "$L" && luany migrar >/dev/null 2>&1) && ok "migrar" || fail "migrar"
R=$(bash 03-loja.sh "$L" 8163 2>&1); printf '%s\n' "$R" | grep -E "✗" -A2; printf '%s' "$R" | grep -q " 0 failed" && ok "scenario 03 (PT CRUD) on $DRIVER: $(printf '%s' "$R" | grep -oE '[0-9]+ passed')" || fail "scenario 03 on $DRIVER" "$(printf '%s' "$R" | grep -E 'passed')"

section "Starter on $DRIVER"
S="$WORK/starter-$DRIVER"; rm -rf "$S"; cp -r "$STARTER" "$S"
fresh_db e2e_starter; use_db "$S" e2e_starter
R=$(bash 04-starter.sh "$S" 8164 2>&1); printf '%s\n' "$R" | grep -E "✗" -A2; printf '%s' "$R" | grep -q " 0 failed" && ok "scenario 04 (accounts) on $DRIVER: $(printf '%s' "$R" | grep -oE '[0-9]+ passed')" || fail "scenario 04 on $DRIVER" "$(printf '%s' "$R" | grep -E 'passed')"
T=$(tables e2e_starter); echo "$T" | grep -q utilizadores && ok "tables: $T" || fail "utilizadores missing" "$T"
summary
