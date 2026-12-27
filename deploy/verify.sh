#!/usr/bin/env bash
# Checks a deployment from outside, the way visitors and attackers see it.
# Read-only: no login, no data is changed. Run it from any machine.
#
#   deploy/verify.sh https://chat.example.com [--insecure]
#
#   --insecure   accept a self-signed certificate (test servers only)
set -uo pipefail

URL="${1:-}"; URL="${URL%/}"
[[ "$URL" =~ ^https://[A-Za-z0-9.-]+(:[0-9]+)?$ ]] || { echo "usage: deploy/verify.sh https://chat.example.com [--insecure]" >&2; exit 2; }
HOST="${URL#https://}"
CURL=(curl -s -m 20)
[ "${2:-}" = "--insecure" ] && CURL+=(-k)

FAILED=0
ok() { echo "  ok    $1"; }
bad() { echo "  FAIL  $1"; FAILED=$((FAILED + 1)); }
note() { echo "  note  $1"; }
code() { "${CURL[@]}" -o /dev/null -w '%{http_code}' "$@"; }

echo "Checking $URL"

if ! "${CURL[@]}" -o /dev/null "$URL/"; then
  bad "no HTTPS connection with a valid certificate (curl exit $?)"
  echo "1 check failed"; exit 1
fi
ok "HTTPS works with a valid certificate"

HEALTH="$("${CURL[@]}" "$URL/index.php/system/health")"
if ! grep -q '"status":"ok"' <<< "$HEALTH"; then
  bad "this is not a healthy Live Helper Chat: /index.php/system/health did not answer ok"
  echo "$FAILED check(s) failed"; exit 1
fi
ok "health check answers ok"
if grep -q '"checks"' <<< "$HEALTH"; then bad "health details are visible without a token"; else ok "health details need a token"; fi

if [[ "$HOST" != *:* ]]; then
  LOCATION="$(curl -s -m 20 -o /dev/null -w '%{http_code} %{redirect_url}' "http://$HOST/index.php/site_admin/user/login")"
  if [[ "$LOCATION" =~ ^30[1278]\ https:// ]]; then ok "HTTP redirects to HTTPS"; else bad "HTTP does not redirect to HTTPS (got: $LOCATION)"; fi
fi

HEADERS="$("${CURL[@]}" -D - -o /dev/null "$URL/index.php/site_admin/user/login" | tr -d '\r')"
has() { grep -qi "$1" <<< "$HEADERS"; }
if has '^set-cookie: PHPSESSID=.*; *secure'; then ok "session cookie is HTTPS-only"; else bad "session cookie has no Secure flag: the proxy must send X-Forwarded-Proto and LHC_PROXY_MODE must be 1"; fi
if has '^content-security-policy:'; then ok "Content-Security-Policy is sent"; else bad "no Content-Security-Policy header"; fi
if has '^x-content-type-options: *nosniff'; then ok "nosniff is sent"; else bad "no X-Content-Type-Options header"; fi
if has '^strict-transport-security:'; then ok "HSTS is on"; else note "HSTS is off: set LHC_HSTS_MAX_AGE=31536000 once HTTPS works for everyone"; fi

for path in settings/settings.ini.php cache/ lib/core/lhcore/lhmodule.php doc/update_db/structure.json .env .git/config; do
  C="$(code "$URL/$path")"
  if [ "$C" = "403" ] || [ "$C" = "404" ]; then ok "/$path is not public"; else bad "/$path answers $C, it must not be public"; fi
done

if "${CURL[@]}" -L "$URL/index.php/install/install" | grep -qi 'name="DatabaseUsername"\|name="Install"'; then bad "the web installer is open to everyone"; else ok "the web installer is closed"; fi

C="$(code "$URL/index.php/system/metrics")"
if [ "$C" = "401" ] || [ "$C" = "404" ]; then ok "metrics need a token"; else bad "metrics answer $C without a token"; fi

C="$(code "$URL/design/defaulttheme/js/widgetv2/index.js")"
if [ "$C" = "200" ]; then ok "the chat widget script is served"; else bad "the chat widget script answers $C"; fi

# 5 MB to a page that ignores it: a proxy with a small body limit answers 413.
C="$(head -c 5000000 /dev/zero | "${CURL[@]}" -o /dev/null -w '%{http_code}' -H 'Expect:' -H 'Content-Type: application/octet-stream' --data-binary @- "$URL/index.php/system/health")"
if [ "$C" = "413" ]; then bad "the proxy refuses uploads over its size limit (nginx: client_max_body_size 25m)"; else ok "uploads of 5 MB pass the proxy"; fi

if [ "$FAILED" -gt 0 ]; then echo "$FAILED check(s) failed"; exit 1; fi
echo "All checks passed"
