# Helpers for the Luany end-to-end scenarios (bash). Source this file.
# HTTP with a cookie jar, CSRF token extraction, assertions, a server per app.

export LUANY_NO_UPDATE_CHECK=1
E2E_FAILS=0
E2E_PASSES=0

ok()   { E2E_PASSES=$((E2E_PASSES+1)); printf '  \033[32m✓\033[0m %s\n' "$1"; }
fail() { E2E_FAILS=$((E2E_FAILS+1)); printf '  \033[31m✗ %s\033[0m\n' "$1"; [ -n "$2" ] && printf '%s\n' "$2" | head -c 1500 | sed 's/^/      /'; echo; }
section() { printf '\n\033[1m== %s\033[0m\n' "$1"; }

# stop_server <port>: whatever listens on the port (luany serve runs php -S or
# frankenphp inside a shell, so match by port, not by command line); waits until it is free
stop_server() {
    fuser -k "$1/tcp" >/dev/null 2>&1
    for _ in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$1/" || return 0; sleep 0.1; done
    echo "port $1 still busy" >&2
}

# start_server <dir> <port> [VAR=value…]: luany serve in the background, stopped on exit.
# With E2E_WORKER=1 it is `luany serve --worker` (FrankenPHP worker mode): the app boots
# once and serves every request from memory, so the scenarios also check Kernel::reset().
start_server() {
    local dir=$1 port=$2; shift 2
    local mode=(); [ "${E2E_WORKER:-}" = 1 ] && mode=(--worker)
    stop_server "$port"
    (cd "$dir" && env "$@" luany serve 127.0.0.1 "$port" "${mode[@]}" >"/tmp/e2e-server-$port.log" 2>&1 </dev/null &)
    for _ in $(seq 1 100); do curl -s -o /dev/null "http://127.0.0.1:$port/" && break; sleep 0.2; done
    BASE="http://127.0.0.1:$port"
    JAR=$(mktemp)
    trap "stop_server $port; rm -f $JAR" EXIT
}

# req <METHOD> <path> [curl data args…] → sets STATUS, BODY, LOCATION
req() {
    local method=$1 path=$2; shift 2
    local out; out=$(mktemp)
    local hdr; hdr=$(mktemp)
    STATUS=$(curl -s -o "$out" -D "$hdr" -w '%{http_code}' -b "$JAR" -c "$JAR" -X "$method" "$@" "$BASE$path")
    BODY=$(cat "$out")
    HEADERS=$(cat "$hdr")
    LOCATION=$(grep -i '^location:' "$hdr" | tr -d '\r' | sed 's/^[Ll]ocation: *//')
    rm -f "$out" "$hdr"
}

# token: the CSRF token of the last page (hidden _token field or meta tag)
token() {
    printf '%s' "$BODY" | grep -oP 'name="_token"[^>]*value="\K[^"]+|value="\K[^"]+(?="[^>]*name="_token")|name="csrf-token" content="\K[^"]+' | head -1
}

expect_status() { [ "$STATUS" = "$1" ] && ok "$2 ($STATUS)" || fail "$2: expected $1, got $STATUS" "$BODY"; }
expect_body()   { printf '%s' "$BODY" | grep -qF -- "$1" && ok "$2" || fail "$2: body lacks [$1]" "$BODY"; }
expect_no_body(){ printf '%s' "$BODY" | grep -qF -- "$1" && fail "$2: body has [$1]" "$BODY" || ok "$2"; }
expect_location(){ [ "$LOCATION" = "$1" ] || [ "$LOCATION" = "$BASE$1" ] && ok "$2 → $1" || fail "$2: expected redirect to $1, got [$LOCATION] ($STATUS)" "$BODY"; }

summary() {
    printf '\n\033[1m%s passed, %s failed\033[0m\n' "$E2E_PASSES" "$E2E_FAILS"
    [ "$E2E_FAILS" -eq 0 ]
}
