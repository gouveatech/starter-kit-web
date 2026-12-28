#!/usr/bin/env bash
# Exercises an installed copy behind a real web server: static files, internal files and the account security flow.
# Usage: web-smoke.sh http://host:port password [setup_code]   (owner@acme.example.test must exist and have no second factor)
set -euo pipefail

base="$1"
password="$2"
setup_code="${3:-}"
work="$(mktemp -d)"
jar="$work/cookies"
trap 'rm -f -- "$work/cookies" "$work/body" "$work/headers"; rmdir -- "$work"' EXIT
failed=0

# request PATH [curl options]: prints the status; the response stays in $work.
request() {
    local path="$1"
    shift
    curl -s -b "$jar" -c "$jar" -D "$work/headers" -o "$work/body" -w '%{http_code}' --path-as-is "$@" "$base$path" || true
}
expect() {
    if [[ " $1 " == *" $2 "* ]]; then echo "ok: $3"; else echo "FAILED: $3 answered $2, expected $1"; failed=1; fi
}
contains() {
    if grep -qi -- "$1" "$work/$2"; then echo "ok: $3"; else echo "FAILED: $3"; failed=1; fi
}
token() {
    sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' "$work/body" | head -n 1
}

expect 200 "$(request /)" "GET /"
expect 200 "$(request /health)" "GET /health"
expect 200 "$(request /css/app.css)" "stylesheet"
expect 200 "$(request /js/recovery-codes.js)" "script of the recovery codes"
expect 404 "$(request /missing)" "unknown address"
expect "403 404" "$(request /.env)" ".env is not served"
expect "403 404" "$(request /composer.json)" "composer.json is not served"
expect 303 "$(request /admin)" "admin needs a session"
expect 200 "$(request /password/forgot)" "password recovery form"

expect 200 "$(request /login)" "sign in form"
csrf="$(token)"
expect 303 "$(request /login --data-urlencode "_token=$csrf" --data-urlencode email=owner@acme.example.test \
    --data-urlencode "password=$password")" "sign in"
contains '^location: /account/security' headers "the owner is sent to set up the second factor"
contains '^set-cookie: .*httponly' headers "session cookie is HttpOnly"
contains '^set-cookie: .*samesite=lax' headers "session cookie has SameSite"
expect 303 "$(request /admin)" "admin stays closed without the second factor"
expect 200 "$(request /account/security)" "account security page"
contains '^content-security-policy:' headers "content security policy"
csrf="$(token)"
if [ -n "$setup_code" ]; then
    expect 422 "$(request /account/security/2fa/start --data-urlencode "_token=$csrf" --data-urlencode "password=$password")" \
        "password alone is refused on first setup"
    csrf="$(token)"
    expect 200 "$(request /account/security/2fa/start --data-urlencode "_token=$csrf" --data-urlencode "password=$password" --data-urlencode "setup_code=$setup_code")" \
        "second factor setup"
else
    expect 200 "$(request /account/security/2fa/start --data-urlencode "_token=$csrf" --data-urlencode "password=$password")" \
        "second factor setup"
fi
contains '<svg' body "QR code drawn"
contains '^cache-control: no-store' headers "setup page is not cached"

# The link of a recovery message must leave the address bar before any form.
expect 303 "$(request "/password/reset?token=$(printf 'a%.0s' $(seq 43))")" "recovery link redirects"

[ "$failed" = 0 ] || exit 1
echo "Web smoke passed: $base"
