#!/usr/bin/env bash
# Scenario 4 — luany/starter (composer create-project): accounts end to end.
# Register, email verification (log mailer), login/logout, password reset,
# Portuguese validation, throttling.
# Usage: 04-starter.sh <project dir> [port]
. "$(dirname "$0")/lib.sh"
APP=$1; PORT=${2:-8104}
cd "$APP"
EMAIL="ana.$RANDOM@exemplo.ao"; PASS="segredo-123"; NEW_PASS="nova-senha-456"

# last link to <path> written by the log mailer (text part: "label (URL)")
mail_link() {
    cat storage/logs/*.log 2>/dev/null | grep -oP "https?://[^ )\"]*$1\?[^ )\"]*" | tail -1 | sed 's#^https\?://[^/]*##'
}
# new_mail_link <path> <previous link>: waits (up to 2 s) for a link other than the previous
# one; emails may be written after the response (AfterResponse, worker mode)
new_mail_link() {
    local link
    for _ in $(seq 1 20); do link=$(mail_link "$1"); [ -n "$link" ] && [ "$link" != "$2" ] && break; sleep 0.1; done
    printf '%s' "$link"
}
# value of a cookie in the jar
cookie() { awk -v n="$1" '$6 == n { print $7 }' "$JAR" | tail -1; }

section "Setup"
luany migrate >/dev/null 2>&1 && ok "luany migrate" || fail "luany migrate"
rm -rf storage/rate-limits  # rate-limit counters from earlier runs
start_server "$APP" "$PORT" AUTH_THROTTLE_MAX=100

section "Guests"
req GET /;        expect_status 200 "início"; expect_body 'lang="pt-AO"' "html lang=pt-AO"
req GET /painel;  expect_status 302 "painel without a session"; expect_location /entrar "→ entrar"

section "Register"
OLD_VERIFY=$(mail_link /email/verificar); OLD_RESET=$(mail_link /redefinir-palavra-passe)
req GET /registo; T=$(token)
req POST /registo --data-urlencode "_token=$T" -d nome= --data-urlencode "email=nao-e-email" -d password=curta -d password_confirmation=outra
expect_location /registo "invalid → back to registo"
req GET /registo; T=$(token)
expect_body 'class="erro"' "errors shown"
expect_body 'obrigatório' "required message in Portuguese"
expect_body 'value="nao-e-email"' "email kept after the error"
expect_no_body 'value="curta"' "password never repopulated"

req POST /registo --data-urlencode "_token=$T" -d nome=Ana --data-urlencode "email=$EMAIL" -d password="$PASS" -d password_confirmation="$PASS"
expect_location /painel "registered → painel"
req GET /painel;  expect_location /email/verificar-aviso "unverified → verificar-aviso"
req GET /email/verificar-aviso; expect_status 200 "verificar-aviso page"

section "Email verification"
LINK=$(new_mail_link /email/verificar "$OLD_VERIFY")
[ -n "$LINK" ] && ok "verification email in storage/logs" || fail "no verification link in the log"
BAD=$(printf '%s' "$LINK" | sed 's/signature=0/signature=X/; t; s/signature=./signature=0/')
[ "$BAD" != "$LINK" ] || fail "could not tamper the link"
req GET "$BAD"; expect_status 403 "tampered signature → 403"
req GET "$LINK";  expect_location /painel "valid link → painel"
req GET /painel;  expect_status 200 "painel after verification"; expect_body "Ana" "painel shows the name"

section "Logout / login"
SESSION_BEFORE=$(cookie PHPSESSID)
req GET /painel; T=$(token)
req POST /sair --data-urlencode "_token=$T"; expect_location / "sair → início"
req GET /painel;  expect_location /entrar "after sair, painel needs login"

req GET /entrar; T=$(token)
req POST /entrar --data-urlencode "_token=$T" --data-urlencode "email=$EMAIL" -d password=errada
expect_location /entrar "wrong password → entrar"
req GET /entrar; expect_body 'class="erro"' "login error shown"; expect_body "value=\"$EMAIL\"" "email kept"
T=$(token)
GUEST_SESSION=$(cookie PHPSESSID)
req POST /entrar --data-urlencode "_token=$T" --data-urlencode "email=${EMAIL^^}" -d password="$PASS"
expect_location /painel "login (email in capitals) → painel"
[ -n "$GUEST_SESSION" ] && [ "$(cookie PHPSESSID)" != "$GUEST_SESSION" ] && ok "session id regenerated on login" \
    || fail "session id not regenerated on login" "$(cat "$JAR")"
req GET /entrar;  expect_location /painel "logged in: entrar → painel"
req GET /painel; T=$(token); req POST /sair --data-urlencode "_token=$T"

section "Duplicate email"
req GET /registo; T=$(token)
req POST /registo --data-urlencode "_token=$T" -d nome=Outra --data-urlencode "email=$EMAIL" -d password="$PASS" -d password_confirmation="$PASS"
expect_location /registo "duplicate → back"; req GET /registo; expect_body 'class="erro"' "duplicate email error"
T=$(token)
req POST /registo --data-urlencode "_token=$T" -d nome=Outra --data-urlencode "email=${EMAIL^^}" -d password="$PASS" -d password_confirmation="$PASS"
expect_location /registo "duplicate in capitals → back, not 500"

section "Password reset"
req GET /recuperar-palavra-passe; T=$(token)
req POST /recuperar-palavra-passe --data-urlencode "_token=$T" -d email=ninguem@exemplo.ao
expect_location /recuperar-palavra-passe "unknown email: same answer"
req GET /recuperar-palavra-passe; expect_body "Se o email estiver registado" "no account enumeration"; T=$(token)
req POST /recuperar-palavra-passe --data-urlencode "_token=$T" --data-urlencode "email=$EMAIL"
LINK=$(new_mail_link /redefinir-palavra-passe "$OLD_RESET")
[ -n "$LINK" ] && ok "reset email in storage/logs" || fail "no reset link in the log"
req GET "$LINK"; expect_status 200 "redefinir page"; T=$(token)
RTOKEN=$(printf '%s' "$BODY" | grep -oP 'name="token"[^>]*value="\K[^"]+|value="\K[^"]+(?="[^>]*name="token")' | head -1)
req POST /redefinir-palavra-passe --data-urlencode "_token=$T" -d token="$RTOKEN" --data-urlencode "email=$EMAIL" -d password="$NEW_PASS" -d password_confirmation="$NEW_PASS"
expect_location /entrar "password reset → entrar"
req GET /entrar; T=$(token)
req POST /entrar --data-urlencode "_token=$T" --data-urlencode "email=$EMAIL" -d password="$PASS"
expect_location /entrar "old password refused"
req GET /entrar; T=$(token)
req POST /entrar --data-urlencode "_token=$T" --data-urlencode "email=$EMAIL" -d password="$NEW_PASS"
expect_location /painel "new password works"
req GET /painel; T=$(token); req POST /sair --data-urlencode "_token=$T"
req GET "$LINK"; T=$(token)
req POST /redefinir-palavra-passe --data-urlencode "_token=$T" -d token="$RTOKEN" --data-urlencode "email=$EMAIL" -d password=outra-123456 -d password_confirmation=outra-123456
expect_location /recuperar-palavra-passe "reset token cannot be reused"
stop_server "$PORT"

section "Throttling (AUTH_THROTTLE_MAX=3)"
start_server "$APP" "$PORT" AUTH_THROTTLE_MAX=3
CODES=""
for _ in 1 2 3 4; do
    req GET /entrar; T=$(token)
    req POST /entrar --data-urlencode "_token=$T" -d email=x@exemplo.ao -d password=errada
    CODES="$CODES $STATUS"
done
[ "${CODES##* }" = 429 ] && ok "4th attempt → 429 ($CODES)" || fail "no 429 after 3 attempts ($CODES)" "$BODY"
summary
