#!/usr/bin/env bash
# Scenario 4 — luany/starter (composer create-project): accounts end to end.
# Register, email verification (log mailer), login/logout, password reset,
# validation, throttling.
# Usage: 04-starter.sh <project dir> [port]
. "$(dirname "$0")/lib.sh"
APP=$1; PORT=${2:-8104}
cd "$APP"
EMAIL="ana.$RANDOM@example.com"; PASS="secret-123"; NEW_PASS="new-secret-456"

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
req GET /;        expect_status 200 "home"; expect_body 'lang="en"' "html lang=en"
req GET /dashboard;  expect_status 302 "dashboard without a session"; expect_location /login "→ login"

section "Register"
OLD_VERIFY=$(mail_link /email/verify); OLD_RESET=$(mail_link /reset-password)
req GET /register; T=$(token)
req POST /register --data-urlencode "_token=$T" -d name= --data-urlencode "email=not-an-email" -d password=short -d password_confirmation=other
expect_location /register "invalid → back to register"
req GET /register; T=$(token)
expect_body 'class="error"' "errors shown"
expect_body 'required' "required message"
expect_body 'value="not-an-email"' "email kept after the error"
expect_no_body 'value="short"' "password never repopulated"

req POST /register --data-urlencode "_token=$T" -d name=Ana --data-urlencode "email=$EMAIL" -d password="$PASS" -d password_confirmation="$PASS"
expect_location /dashboard "registered → dashboard"
req GET /dashboard;  expect_location /email/verify-notice "unverified → verify-notice"
req GET /email/verify-notice; expect_status 200 "verify-notice page"

section "Email verification"
LINK=$(new_mail_link /email/verify "$OLD_VERIFY")
[ -n "$LINK" ] && ok "verification email in storage/logs" || fail "no verification link in the log"
BAD=$(printf '%s' "$LINK" | sed 's/signature=0/signature=X/; t; s/signature=./signature=0/')
[ "$BAD" != "$LINK" ] || fail "could not tamper the link"
req GET "$BAD"; expect_status 403 "tampered signature → 403"
req GET "$LINK";  expect_location /dashboard "valid link → dashboard"
req GET /dashboard;  expect_status 200 "dashboard after verification"; expect_body "Ana" "dashboard shows the name"

section "Logout / login"
SESSION_BEFORE=$(cookie PHPSESSID)
req GET /dashboard; T=$(token)
req POST /logout --data-urlencode "_token=$T"; expect_location / "logout → home"
req GET /dashboard;  expect_location /login "after logout, dashboard needs login"

req GET /login; T=$(token)
req POST /login --data-urlencode "_token=$T" --data-urlencode "email=$EMAIL" -d password=wrong
expect_location /login "wrong password → login"
req GET /login; expect_body 'class="error"' "login error shown"; expect_body "value=\"$EMAIL\"" "email kept"
T=$(token)
GUEST_SESSION=$(cookie PHPSESSID)
req POST /login --data-urlencode "_token=$T" --data-urlencode "email=${EMAIL^^}" -d password="$PASS"
expect_location /dashboard "login (email in capitals) → dashboard"
[ -n "$GUEST_SESSION" ] && [ "$(cookie PHPSESSID)" != "$GUEST_SESSION" ] && ok "session id regenerated on login" \
    || fail "session id not regenerated on login" "$(cat "$JAR")"
req GET /login;  expect_location /dashboard "logged in: login → dashboard"
req GET /dashboard; T=$(token); req POST /logout --data-urlencode "_token=$T"

section "Duplicate email"
req GET /register; T=$(token)
req POST /register --data-urlencode "_token=$T" -d name=Other --data-urlencode "email=$EMAIL" -d password="$PASS" -d password_confirmation="$PASS"
expect_location /register "duplicate → back"; req GET /register; expect_body 'class="error"' "duplicate email error"
T=$(token)
req POST /register --data-urlencode "_token=$T" -d name=Other --data-urlencode "email=${EMAIL^^}" -d password="$PASS" -d password_confirmation="$PASS"
expect_location /register "duplicate in capitals → back, not 500"

section "Password reset"
req GET /forgot-password; T=$(token)
req POST /forgot-password --data-urlencode "_token=$T" -d email=nobody@example.com
expect_location /forgot-password "unknown email: same answer"
req GET /forgot-password; expect_body "If the email is registered" "no account enumeration"; T=$(token)
req POST /forgot-password --data-urlencode "_token=$T" --data-urlencode "email=$EMAIL"
LINK=$(new_mail_link /reset-password "$OLD_RESET")
[ -n "$LINK" ] && ok "reset email in storage/logs" || fail "no reset link in the log"
req GET "$LINK"; expect_status 200 "reset page"; T=$(token)
RTOKEN=$(printf '%s' "$BODY" | grep -oP 'name="token"[^>]*value="\K[^"]+|value="\K[^"]+(?="[^>]*name="token")' | head -1)
req POST /reset-password --data-urlencode "_token=$T" -d token="$RTOKEN" --data-urlencode "email=$EMAIL" -d password="$NEW_PASS" -d password_confirmation="$NEW_PASS"
expect_location /login "password reset → login"
req GET /login; T=$(token)
req POST /login --data-urlencode "_token=$T" --data-urlencode "email=$EMAIL" -d password="$PASS"
expect_location /login "old password refused"
req GET /login; T=$(token)
req POST /login --data-urlencode "_token=$T" --data-urlencode "email=$EMAIL" -d password="$NEW_PASS"
expect_location /dashboard "new password works"
req GET /dashboard; T=$(token); req POST /logout --data-urlencode "_token=$T"
req GET "$LINK"; T=$(token)
req POST /reset-password --data-urlencode "_token=$T" -d token="$RTOKEN" --data-urlencode "email=$EMAIL" -d password=other-123456 -d password_confirmation=other-123456
expect_location /forgot-password "reset token cannot be reused"
stop_server "$PORT"

section "Throttling (AUTH_THROTTLE_MAX=3)"
start_server "$APP" "$PORT" AUTH_THROTTLE_MAX=3
CODES=""
for _ in 1 2 3 4; do
    req GET /login; T=$(token)
    req POST /login --data-urlencode "_token=$T" -d email=x@example.com -d password=wrong
    CODES="$CODES $STATUS"
done
[ "${CODES##* }" = 429 ] && ok "4th attempt → 429 ($CODES)" || fail "no 429 after 3 attempts ($CODES)" "$BODY"
summary
