#!/usr/bin/env bash
# Scenario 2 — operations on a project from 01: doctor, route cache,
# encrypted .env without a plain .env, production error pages.
# Usage: 02-ops.sh <project dir> [port]
. "$(dirname "$0")/lib.sh"
APP=$1; PORT=${2:-8102}
cd "$APP"

section "CLI"
J=$(luany doctor --json); printf '%s' "$J" | php -r '$j=json_decode(stream_get_contents(STDIN),true); exit($j["data"]["healthy"]?0:1);' && ok "doctor: healthy" || fail "doctor not healthy" "$J"
J=$(luany migrate:status --json); printf '%s' "$J" | grep -q '"ran": true' && ok "migrate:status --json" || fail "migrate:status --json" "$J"
J=$(luany migrate:rollback --dry-run --json); printf '%s' "$J" | grep -q 'create_posts_table' && ok "rollback --dry-run lists the last batch" || fail "rollback --dry-run" "$J"
J=$(luany ai:context --json); printf '%s' "$J" | grep -q '"agents": "unchanged"' && ok "ai:context: AGENTS.md from luany new is current" || fail "ai:context changed a fresh AGENTS.md" "$J"

# A route that fails, for the error pages.
cat > routes/zz-e2e.php <<'PHP'
<?php
use Luany\Core\Routing\Route;
Route::get('/e2e-boom', function () { throw new \RuntimeException('segredo-interno-123'); });
PHP

section "Development errors (APP_DEBUG=true)"
start_server "$APP" "$PORT"
req GET /e2e-boom; expect_status 500 "exception → 500"; expect_body "segredo-interno-123" "debug page shows the message"
stop_server "$PORT"

section "Route cache"
OUT=$(luany route:cache 2>&1); printf '%s' "$OUT" | grep -q "closure actions.*cannot be cached" && ok "route:cache refuses closures with a clear message" || fail "route:cache with a closure" "$OUT"
mv routes/zz-e2e.php /tmp/zz-e2e.php
luany route:cache >/dev/null && [ -f storage/cache/routes.php ] && ok "route:cache wrote storage/cache/routes.php" || fail "route:cache"
start_server "$APP" "$PORT"
req GET /posts; expect_status 200 "app works with the route cache"
stop_server "$PORT"
luany route:clear >/dev/null; [ ! -f storage/cache/routes.php ] && ok "route:clear" || fail "route:clear"
mv /tmp/zz-e2e.php routes/zz-e2e.php

section "Encrypted .env, production (APP_ENV=production, APP_DEBUG=false)"
cp .env .env.e2e-backup
sed -i 's/^APP_ENV=.*/APP_ENV=production/; s/^APP_DEBUG=.*/APP_DEBUG=false/' .env
OUT=$(luany env:encrypt --env=production 2>&1); KEY=$(printf '%s' "$OUT" | grep -oE 'base64:[A-Za-z0-9+/=]+' | head -1)
[ -f .env.production.encrypted ] && [ -n "$KEY" ] && ok "env:encrypt (key shown once)" || fail "env:encrypt" "$OUT"
grep -q "APP_KEY" .env.production.encrypted && fail "plaintext in the encrypted file" || ok "no plaintext in .env.production.encrypted"
mv .env .env.e2e-plain
LOGS_BEFORE=$(cat storage/logs/*.log 2>/dev/null | grep -c "segredo-interno-123")
start_server "$APP" "$PORT" APP_ENV=production LUANY_ENV_KEY_PRODUCTION="$KEY"
req GET /posts;    expect_status 200 "app boots from the encrypted .env"
req GET /e2e-boom; expect_status 500 "production 500"; expect_no_body "segredo-interno-123" "production hides the exception"
req GET /nope;     expect_status 404 "production 404"
stop_server "$PORT"
[ "$(cat storage/logs/*.log 2>/dev/null | grep -c "segredo-interno-123")" -gt "$LOGS_BEFORE" ] && ok "production exception logged in storage/logs" || fail "production exception not logged" "$(ls storage/logs)"

# Restore
mv .env.e2e-backup .env; rm -f .env.e2e-plain .env.production.encrypted routes/zz-e2e.php
summary
