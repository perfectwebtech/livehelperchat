#!/usr/bin/env bash
# Runs .github/scripts/browser-check.js against an installed Live Helper Chat
# (from lhc_web, after the install smoke test). Installs Playwright and
# Chromium into $RUNNER_TEMP so nothing is added to the repository.
#
#   browser-check.sh <username> <password>
set -euo pipefail

USERNAME="$1"
PASSWORD="$2"
PORT=8080
BASE_URL="http://127.0.0.1:${PORT}/index.php"
PW_DIR="${RUNNER_TEMP:-/tmp}/lhc-playwright"
LOG="$(mktemp)"

mkdir -p "$PW_DIR"
npm install --no-save --no-audit --no-fund --prefix "$PW_DIR" playwright@1.49.1 > /dev/null
"$PW_DIR/node_modules/.bin/playwright" install --with-deps chromium > /dev/null

PHP_CLI_SERVER_WORKERS=4 php -S "127.0.0.1:${PORT}" -t . > "$LOG" 2>&1 &
SERVER_PID=$!
trap 'kill $SERVER_PID 2>/dev/null || true' EXIT
for _ in $(seq 1 30); do curl -sf -o /dev/null "$BASE_URL/site_admin/user/login" && break; sleep 1; done

CHAT_ID=$(php "$(dirname "$0")/ai-fixture.php" . 2>/dev/null | tail -1 | php -r 'echo json_decode(stream_get_contents(STDIN), true)["id"];')
[ -n "$CHAT_ID" ] || { echo "::error::could not create the test chat"; exit 1; }

if ! NODE_PATH="$PW_DIR/node_modules" node "$(dirname "$0")/browser-check.js" "$BASE_URL" "$USERNAME" "$PASSWORD" "$CHAT_ID"; then
  echo "::error::back office browser check failed (see above)"
  echo "--- php -S log"; tail -n 40 "$LOG"
  exit 1
fi
