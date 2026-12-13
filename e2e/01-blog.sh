#!/usr/bin/env bash
# Scenario 1 — `luany new` (English skeleton) + make:feature Post, over HTTP.
# Usage: 01-blog.sh <project dir> [port]
. "$(dirname "$0")/lib.sh"
APP=$1; PORT=${2:-8101}
start_server "$APP" "$PORT"

section "Pages"
req GET /;                 expect_status 200 "home"
req GET /nope;             expect_status 404 "unknown URL"; expect_body "404" "404 page"
req GET /posts;            expect_status 200 "posts index (empty)"

section "Create"
req GET /posts/create;     expect_status 200 "create form"
T=$(token); [ -n "$T" ] && ok "form has a CSRF token" || fail "no CSRF token in the form" "$BODY"
req POST /posts --data-urlencode "title=Olá Luany" --data-urlencode "body=Primeiro post" -d published=1
                           expect_status 419 "POST without _token is refused"
req POST /posts --data-urlencode "_token=$T" --data-urlencode "title=" --data-urlencode "body=x"
                           expect_status 302 "invalid data redirects back"
req GET /posts/create;     expect_body 'class="form-error">' "validation error shown"; expect_body '>x</textarea>' "typed text kept after the error"
T=$(token)
req POST /posts --data-urlencode "_token=$T" --data-urlencode "title=Olá <Luany>" --data-urlencode "body=Primeiro post" -d published=1
                           expect_status 302 "valid POST redirects"
req GET /posts;            expect_body "Olá &lt;Luany&gt;" "listed and escaped"; expect_no_body "Olá <Luany>" "no raw HTML"
ID=$(printf '%s' "$BODY" | grep -oP '/posts/\K[0-9]+' | head -1)
[ -n "$ID" ] && ok "post id $ID" || fail "no link to the post" "$BODY"

section "Show / edit / update / delete"
req GET /posts/$ID;        expect_status 200 "show"; expect_body "Primeiro post" "body shown"
req GET /posts/999;        expect_status 404 "missing post → 404"
req GET /posts/$ID/edit;   expect_status 200 "edit form"; T=$(token)
req POST /posts/$ID --data-urlencode "_token=$T" -d _method=PUT --data-urlencode "title=Editado" --data-urlencode "body=Novo corpo"
                           expect_status 302 "update (method spoofing)"
req GET /posts/$ID;        expect_body "Editado" "updated title"
req GET /posts/$ID/edit;   T=$(token)
req POST /posts/$ID --data-urlencode "_token=$T" -d _method=DELETE
                           expect_status 302 "delete"
req GET /posts/$ID;        expect_status 404 "deleted post → 404"

section "JSON / headers"
FRESH=$(curl -s -D - -o /dev/null "$BASE/posts/create")
printf '%s' "$FRESH" | grep -qi "set-cookie:.*httponly" && ok "session cookie HttpOnly" || fail "session cookie not HttpOnly" "$FRESH"
printf '%s' "$FRESH" | grep -qi "set-cookie:.*samesite=lax" && ok "session cookie SameSite=Lax" || fail "session cookie without SameSite=Lax" "$FRESH"
req GET /nope -H "Accept: application/json"
expect_status 404 "JSON 404"; printf '%s' "$HEADERS" | grep -qi "content-type: application/json" && ok "404 as JSON when asked" || fail "404 not JSON with Accept: application/json" "$HEADERS$BODY"

summary
