#!/usr/bin/env bash
# Scenario 7 — worker mode (FrankenPHP, `luany serve --worker`) on luany/starter.
# One app in memory serves two members and guests, one after the other and at the
# same time: nobody sees anyone else's session, name, old input or flash message,
# and emails sent after the response go out right away, not when the worker dies.
# Usage: 07-worker.sh <starter dir> [port]      Needs frankenphp (PATH or FRANKENPHP_BINARY).
. "$(dirname "$0")/lib.sh"
APP=$1; PORT=${2:-8107}
cd "$APP"
export E2E_WORKER=1
PASS="secret-123"; N=$RANDOM
ANA="ana.$N@example.com"; BRUNO="bruno.$N@example.com"

mail_link() {
    cat storage/logs/*.log 2>/dev/null | grep -F "$2" -A40 | grep -oP "https?://[^ )\"]*$1\?[^ )\"]*" | tail -1 | sed 's#^https\?://[^/]*##'
}
as() { JAR=$1; shift; req "$@"; }   # as <jar> METHOD path … : req with that visitor's cookies

section "Setup"
grep -q -- '->run()' public/index.php && ok "public/index.php calls run()" || fail "public/index.php does not call run()"
luany migrate >/dev/null 2>&1 && ok "luany migrate" || fail "luany migrate"
rm -rf storage/rate-limits
start_server "$APP" "$PORT" AUTH_THROTTLE_MAX=1000
A=$(mktemp); B=$(mktemp); G=$(mktemp); H=$(mktemp)
trap "stop_server $PORT; rm -f $JAR $A $B $G $H" EXIT
pgrep -af "frankenphp php-server.*--worker public/index.php" >/dev/null && ok "served by frankenphp in worker mode" \
    || fail "no frankenphp worker running" "$(cat /tmp/e2e-server-$PORT.log)"

section "Two members"
for who in Ana Bruno; do
    J=$A; EMAIL=$ANA; [ $who = Bruno ] && J=$B && EMAIL=$BRUNO
    as $J GET /register; T=$(token)
    as $J POST /register --data-urlencode "_token=$T" -d name=$who --data-urlencode "email=$EMAIL" -d password="$PASS" -d password_confirmation="$PASS"
    expect_location /dashboard "$who registered"
    LINK=""; for _ in $(seq 1 20); do LINK=$(mail_link /email/verify "$EMAIL"); [ -n "$LINK" ] && break; sleep 0.1; done
    [ -n "$LINK" ] && ok "$who's verification email sent right after the response" || fail "no verification email for $who"
    as $J GET "$LINK"; expect_location /dashboard "$who verified"
done

section "Alternating requests (30 rounds)"
BAD=0
for i in $(seq 1 30); do
    as $A GET /dashboard; { [ "$STATUS" = 200 ] && grep -qF Ana <<<"$BODY" && ! grep -qF Bruno <<<"$BODY"; } || { BAD=$((BAD+1)); echo "    round $i Ana: $STATUS"; }
    as $B GET /dashboard; { [ "$STATUS" = 200 ] && grep -qF Bruno <<<"$BODY" && ! grep -qF Ana <<<"$BODY"; } || { BAD=$((BAD+1)); echo "    round $i Bruno: $STATUS"; }
    : > "$G"; as $G GET /dashboard; [ "$STATUS" = 302 ] || { BAD=$((BAD+1)); echo "    round $i guest /dashboard: $STATUS"; }
    : > "$G"; as $G GET /; { [ "$STATUS" = 200 ] && ! grep -qE "Ana|Bruno" <<<"$BODY"; } || { BAD=$((BAD+1)); echo "    round $i guest /: $STATUS"; }
done
[ $BAD = 0 ] && ok "120 requests: each member sees only their own dashboard, guests see neither" || fail "$BAD of 120 requests saw the wrong visitor"

section "Concurrent requests (400, 8 at a time)"
check() {  # check <jar> <name|guest>: one request, prints a line only when it is wrong
    local code body; body=$(curl -s -w '\n%{http_code}' -b "$1" "$BASE/dashboard"); code=${body##*$'\n'}
    case $2 in
        guest) [ "$code" = 302 ] || echo "guest got $code" ;;
        Ana)   [ "$code" = 200 ] && grep -qF Ana <<<"$body" && ! grep -qF Bruno <<<"$body" || echo "Ana got $code" ;;
        Bruno) [ "$code" = 200 ] && grep -qF Bruno <<<"$body" && ! grep -qF Ana <<<"$body" || echo "Bruno got $code" ;;
    esac
}
export -f check; export BASE
: > "$G"
WRONG=$(for i in $(seq 1 100); do echo "$A Ana"; echo "$B Bruno"; echo "$G guest"; echo "/dev/null guest"; done \
    | xargs -P 8 -L 1 bash -c 'check "$0" "$1"' | sort | uniq -c)
[ -z "$WRONG" ] && ok "400 concurrent requests: no visitor saw another's page" || fail "concurrent requests saw the wrong visitor" "$WRONG"

section "Old input and errors stay with their visitor"
: > "$G"; : > "$H"
as $G GET /login; T=$(token)
as $G POST /login --data-urlencode "_token=$T" --data-urlencode "email=$ANA" -d password=wrong
expect_location /login "wrong password → login"
as $H GET /login; expect_no_body "$ANA" "another guest does not get the email typed by the first"; expect_no_body 'class="error"' "nor the error"
as $G GET /login; expect_body "value=\"$ANA\"" "the first guest gets the email back"; expect_body 'class="error"' "and the error"
as $A GET /dashboard; expect_body "Ana" "Ana still logged in"

section "Logout of one member"
as $B GET /dashboard; T=$(token)
as $B POST /logout --data-urlencode "_token=$T"; expect_location / "Bruno logs out"
as $B GET /dashboard; expect_location /login "Bruno is a guest again"
as $A GET /dashboard; expect_status 200 "Ana is still logged in"; expect_body "Ana" "and still sees her name"
as $B GET /login; T=$(token)
as $B POST /login --data-urlencode "_token=$T" --data-urlencode "email=$BRUNO" -d password="$PASS"
expect_location /dashboard "Bruno logs back in"
as $B GET /dashboard; expect_body "Bruno" "Bruno sees his name"; expect_no_body "Ana" "not Ana's"

section "Email sent after the response (password reset)"
: > "$G"
as $G GET /forgot-password; T=$(token)
BEFORE=$(cat storage/logs/*.log 2>/dev/null | grep -c "reset-password?")
as $G POST /forgot-password --data-urlencode "_token=$T" --data-urlencode "email=$ANA"
expect_location /forgot-password "reset requested"
SENT=0; for _ in $(seq 1 20); do [ "$(cat storage/logs/*.log 2>/dev/null | grep -c "reset-password?")" -gt "$BEFORE" ] && SENT=1 && break; sleep 0.1; done
[ $SENT = 1 ] && ok "reset email written while the worker keeps running" || fail "reset email not sent (after-response jobs held until the worker exits?)"

section "Server log"
REBOOTS=$(grep -c "rebooting all PHP threads" /tmp/e2e-server-$PORT.log)
[ "$REBOOTS" = 0 ] && ok "the workers stayed up for the whole scenario (no restart)" \
    || fail "the workers restarted $REBOOTS times: a restart hides leaks (watching storage/?)"
grep -qiE "fatal|uncaught|still open" /tmp/e2e-server-$PORT.log storage/logs/*.log 2>/dev/null \
    && fail "errors in the logs" "$(grep -hiE 'fatal|uncaught|still open' /tmp/e2e-server-$PORT.log storage/logs/*.log | tail -5)" \
    || ok "no fatal errors or open transactions in the logs"
summary
