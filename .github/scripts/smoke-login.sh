#!/usr/bin/env bash
# End-to-end smoke test against an installed Live Helper Chat.
#
#   smoke-login.sh <base-url> <username> <password>
#
# Starts PHP's built-in web server in the current directory (lhc_web), then:
#   1. the login page renders,
#   2. repeated wrong passwords trigger the brute-force lock,
#   3. the lock also blocks the REST API login with HTTP 429,
#   4. after the lock is removed, the right password logs in.
set -euo pipefail

BASE_URL="$1"; USERNAME="$2"; PASSWORD="$3"
PORT="${BASE_URL##*:}"
JAR="$(mktemp)"
LOG="$(mktemp)"

php -S "127.0.0.1:${PORT}" -t . > "$LOG" 2>&1 &
SERVER_PID=$!
trap 'kill $SERVER_PID 2>/dev/null || true; echo "--- php -S log"; cat "$LOG"' EXIT

for _ in $(seq 1 30); do
  curl -sf -o /dev/null "$BASE_URL/index.php/site_admin/user/login" && break
  sleep 1
done

fail() { echo "::error::$1"; exit 1; }

csrf_token() {
  curl -s -c "$JAR" -b "$JAR" "$BASE_URL/index.php/site_admin/user/login" \
    | grep -o 'name="csfr_token" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"$//'
}

post_login() { # $1 = password, prints response body
  local token; token="$(csrf_token)"
  [ -n "$token" ] || fail "could not read CSRF token from the login page"
  curl -s -c "$JAR" -b "$JAR" -X POST "$BASE_URL/index.php/site_admin/user/login" \
    --data-urlencode "Username=$USERNAME" --data-urlencode "Password=$1" \
    --data-urlencode "csfr_token=$token" --data-urlencode "Login=Login"
}

echo "1. login page renders"
curl -sf -c "$JAR" "$BASE_URL/index.php/site_admin/user/login" | grep 'name="csfr_token"' > /dev/null || fail "login page did not render a login form"

echo "1b. health probe answers 200 without details, details only with a login"
curl -sf "$BASE_URL/index.php/system/health" | grep '"status":"ok"' > /dev/null || fail "health probe is not ok"
curl -s "$BASE_URL/index.php/system/health" | grep -v '"checks"' > /dev/null || fail "anonymous health probe must not expose check details"

echo "2. wrong passwords trigger the throttle"
for i in 1 2 3 4; do
  post_login "wrong-$i" | grep 'Incorrect username or password' > /dev/null || fail "attempt $i: expected 'Incorrect username or password'"
done
post_login "wrong-5" | grep 'Too many failed login attempts' > /dev/null || fail "5th failure should lock the account"
post_login "$PASSWORD" | grep 'Too many failed login attempts' > /dev/null || fail "correct password must be rejected while locked"

echo "3. REST API login honours the lock"
STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE_URL/index.php/restapi/login" \
  --data-urlencode "username=$USERNAME" --data-urlencode "password=$PASSWORD")
[ "$STATUS" = "429" ] || fail "REST login while locked returned HTTP $STATUS, expected 429"
# Basic auth on any REST endpoint goes through the same throttle
BASIC=$(curl -s -u "$USERNAME:$PASSWORD" "$BASE_URL/index.php/restapi/departments")
grep 'Too many failed login attempts' <<< "$BASIC" > /dev/null || fail "REST API Basic auth is not throttled while locked (got: ${BASIC:0:200})"

echo "4. lock removal restores access"
php cron.php -s site_admin -c cron/login_monitoring > /dev/null   # prune must not delete an active lock
mysql_args=(--host=127.0.0.1 --user=lhc --password=lhcpass lhc)
LOCKS=$(mysql "${mysql_args[@]}" -N -e "SELECT COUNT(*) FROM lh_login_throttle WHERE locked_until > UNIX_TIMESTAMP()")
[ "$LOCKS" -ge 1 ] || fail "expected an active lock row in lh_login_throttle, found $LOCKS"
mysql "${mysql_args[@]}" -e "DELETE FROM lh_login_throttle"
post_login "$PASSWORD" > /dev/null
curl -s -b "$JAR" "$BASE_URL/index.php/site_admin" | grep 'user/logout' > /dev/null || fail "session is not logged in after a correct password"

echo "5. admin settings page shows the throttle section and active locks"
curl -s -o /dev/null -w '' -X POST "$BASE_URL/index.php/restapi/login" --data-urlencode "username=$USERNAME" --data-urlencode "password=nope-1"
curl -s -o /dev/null -w '' -X POST "$BASE_URL/index.php/restapi/login" --data-urlencode "username=$USERNAME" --data-urlencode "password=nope-2"
curl -s -o /dev/null -w '' -X POST "$BASE_URL/index.php/restapi/login" --data-urlencode "username=$USERNAME" --data-urlencode "password=nope-3"
curl -s -o /dev/null -w '' -X POST "$BASE_URL/index.php/restapi/login" --data-urlencode "username=$USERNAME" --data-urlencode "password=nope-4"
curl -s -o /dev/null -w '' -X POST "$BASE_URL/index.php/restapi/login" --data-urlencode "username=$USERNAME" --data-urlencode "password=nope-5"
PAGE=$(curl -s -b "$JAR" -c "$JAR" "$BASE_URL/index.php/site_admin/user/passwordrequirements")
echo "$PAGE" | grep 'name="throttle_ip_attempts"' > /dev/null || fail "password requirements page is missing the throttle settings"
echo "$PAGE" | grep "name=\"UnlockThrottle\"" > /dev/null || fail "active lock is not listed on the password requirements page"
LOCK_ID=$(echo "$PAGE" | grep -o 'name="UnlockThrottle" value="[0-9]*"' | head -1 | grep -o '[0-9]*')
TOKEN=$(echo "$PAGE" | grep -o 'name="csfr_token" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"$//')
curl -s -b "$JAR" -c "$JAR" -X POST "$BASE_URL/index.php/site_admin/user/passwordrequirements" \
  --data-urlencode "UnlockThrottle=$LOCK_ID" --data-urlencode "csfr_token=$TOKEN" | grep 'Lock removed' > /dev/null || fail "unlock action did not confirm"

echo "6. health probe shows check details to a logged-in operator"
curl -s -b "$JAR" "$BASE_URL/index.php/system/health" | grep '"database":{"status":"ok"' > /dev/null || fail "logged-in health probe is missing check details"

echo "7. REST API keys honour scopes and expiry"
mysql "${mysql_args[@]}" -e "DELETE FROM lh_abstract_rest_api_key; INSERT INTO lh_abstract_rest_api_key (api_key, user_id, active, ip_restrictions, scopes, expires_at, last_used) VALUES ('scopedkey000000000000000000000000000000', 1, 1, '', 'chats,chat', '', 0), ('expiredkey00000000000000000000000000000', 1, 1, '', '', '2000-01-01', 0), ('openkey000000000000000000000000000000000', 1, 1, '', '', '', 0)"
api() { curl -s -o /dev/null -w '%{http_code}' -u "$USERNAME:$1" "$BASE_URL/index.php/restapi/$2"; }
api_body() { curl -s -u "$USERNAME:$1" "$BASE_URL/index.php/restapi/$2"; }
[ "$(api scopedkey000000000000000000000000000000 chats)" = "200" ] || fail "scoped key must reach an endpoint inside its scope"
STATUS=$(api scopedkey000000000000000000000000000000 departments)
[ "$STATUS" = "403" ] || fail "scoped key reached an endpoint outside its scope (HTTP $STATUS)"
api_body scopedkey000000000000000000000000000000 departments | grep 'not allowed to call this endpoint' > /dev/null || fail "scope denial message missing"
STATUS=$(api expiredkey00000000000000000000000000000 chats)
[ "$STATUS" = "401" ] || fail "expired key was accepted (HTTP $STATUS)"
[ "$(api openkey000000000000000000000000000000000 departments)" = "200" ] || fail "unscoped, unexpired key must work everywhere"
LAST_USED=$(mysql "${mysql_args[@]}" -N -e "SELECT last_used FROM lh_abstract_rest_api_key WHERE api_key='openkey000000000000000000000000000000000'")
[ "$LAST_USED" -gt 0 ] || fail "last_used was not recorded for an accepted key"
DENIALS=$(mysql "${mysql_args[@]}" -N -e "SELECT COUNT(*) FROM lh_audits WHERE category='ApiKey'")
[ "$DENIALS" -ge 2 ] || fail "API key denials were not written to the audit log (found $DENIALS)"

echo "8. OpenID Connect single sign-on provisions and signs in an operator"
MOCK_PORT=9400
rm -f "${TMPDIR:-/tmp}/lhc-mock-oidc-key.pem" "${TMPDIR:-/tmp}/lhc-mock-oidc-codes.json"
php -S "127.0.0.1:${MOCK_PORT}" "$(dirname "$0")/mock-oidc.php" > /dev/null 2>&1 &
MOCK_PID=$!
trap 'kill $SERVER_PID $MOCK_PID 2>/dev/null || true; echo "--- php -S log"; cat "$LOG"' EXIT
for _ in $(seq 1 20); do curl -sf -o /dev/null "http://127.0.0.1:${MOCK_PORT}/.well-known/openid-configuration" && break; sleep 1; done
SSO_SETTINGS=$(php -r 'echo serialize(array("enabled"=>1,"issuer"=>"http://127.0.0.1:9400","client_id"=>"lhc-smoke","client_secret"=>"smoke-secret","scopes"=>"openid profile email","auto_provision"=>1,"default_group_id"=>0,"groups_claim"=>"groups","group_map"=>"support-agents=1","sync_groups"=>1,"force_sso"=>0));')
mysql "${mysql_args[@]}" -e "INSERT INTO lh_chat_config (\`identifier\`, \`value\`, \`type\`, \`explain\`, \`hidden\`) VALUES ('sso_oidc', '$SSO_SETTINGS', 0, 'OpenID Connect single sign-on settings', 1) ON DUPLICATE KEY UPDATE \`value\`='$SSO_SETTINGS'; DELETE FROM lh_users WHERE username='sso.user'"
SSO_JAR="$(mktemp)"
curl -s -c "$SSO_JAR" -b "$SSO_JAR" "$BASE_URL/index.php/site_admin/user/login" | grep 'sso/login' > /dev/null || fail "login page does not show the single sign-on button"
# follow: sso/login -> provider /authorize -> sso/callback -> site_admin
FINAL=$(curl -s -L -c "$SSO_JAR" -b "$SSO_JAR" -o /dev/null -w '%{url_effective}' "$BASE_URL/index.php/site_admin/sso/login")
echo "   landed on $FINAL"
curl -s -b "$SSO_JAR" "$BASE_URL/index.php/site_admin" | grep 'user/logout' > /dev/null || fail "SSO callback did not produce a logged-in session"
PROVISIONED=$(mysql "${mysql_args[@]}" -N -e "SELECT CONCAT(username,'|',email,'|',name,'|',disabled) FROM lh_users WHERE username='sso.user'")
[ "$PROVISIONED" = "sso.user|sso.user@example.com|Sso|0" ] || fail "operator was not provisioned from the ID token claims (got '$PROVISIONED')"
IN_GROUP=$(mysql "${mysql_args[@]}" -N -e "SELECT COUNT(*) FROM lh_groupuser gu JOIN lh_users u ON u.id=gu.user_id WHERE u.username='sso.user' AND gu.group_id=1")
[ "$IN_GROUP" = "1" ] || fail "group mapping support-agents=1 was not applied"
SSO_AUDIT=$(mysql "${mysql_args[@]}" -N -e "SELECT COUNT(*) FROM lh_audits WHERE category='SingleSignOn'")
[ "$SSO_AUDIT" -ge 1 ] || fail "SSO login was not written to the audit log"
LINKED=$(mysql "${mysql_args[@]}" -N -e "SELECT COUNT(*) FROM lh_users_setting s JOIN lh_users u ON u.id=s.user_id WHERE u.username='sso.user' AND s.identifier='sso_identity'")
[ "$LINKED" = "1" ] || fail "operator was not bound to the provider identity (got $LINKED links)"
# an identity-provider error message is shown escaped on the login page
ERR_JAR="$(mktemp)"
curl -s -c "$ERR_JAR" -b "$ERR_JAR" -o /dev/null "$BASE_URL/index.php/site_admin/sso/callback?error=access_denied&error_description=%3Cimg%20src%3Dx%20onerror%3Dalert(1)%3E"
ERR_PAGE=$(curl -s -c "$ERR_JAR" -b "$ERR_JAR" "$BASE_URL/index.php/site_admin/user/login")
grep -F '&lt;img src=x onerror=alert(1)&gt;' <<< "$ERR_PAGE" > /dev/null || fail "identity provider error was not shown (escaped) on the login page"
if grep -F '<img src=x onerror' <<< "$ERR_PAGE" > /dev/null; then fail "identity provider error was printed as raw HTML"; fi
# a forged state must be rejected
[ "$(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/index.php/site_admin/sso/callback?code=x&state=forged")" = "302" ] || fail "callback with a forged state should redirect back to the login page"
# "Hide the password form" must still allow the break-glass local login.
FORCED=$(php -r 'echo serialize(array("enabled"=>1,"issuer"=>"http://127.0.0.1:9400","client_id"=>"lhc-smoke","client_secret"=>"smoke-secret","force_sso"=>1));')
mysql "${mysql_args[@]}" -e "UPDATE lh_chat_config SET \`value\`='$FORCED' WHERE identifier='sso_oidc'"
curl -s "$BASE_URL/index.php/site_admin/user/login" | grep -o '<form id="form-start-chat"[^>]*>' | grep 'display:none' > /dev/null || fail "force_sso did not hide the password form"
curl -s "$BASE_URL/index.php/site_admin/user/login/(local)/1" | grep -o '<form id="form-start-chat"[^>]*>' | grep -v 'display:none' | grep '(local)/1' > /dev/null || fail "break-glass /(local)/1 login form is not available"
mysql "${mysql_args[@]}" -e "DELETE FROM lh_chat_config WHERE identifier='sso_oidc'"

echo "8b. upstream security fixes: cron over HTTP, JSONP callback, open redirect"
OUT=$(curl -s "$BASE_URL/cron.php?c=cron/workflow"); grep -q 'command line' <<< "$OUT" || fail "cron.php must refuse to run over HTTP"
JSONP=$(curl -s -u "$USERNAME:openkey000000000000000000000000000000000" "$BASE_URL/index.php/restapi/departments?callback=alert(1)//")
case "$JSONP" in alert*) fail "JSONP callback is not validated" ;; esac
JSONP=$(curl -s -u "$USERNAME:openkey000000000000000000000000000000000" "$BASE_URL/index.php/restapi/departments?callback=cb_1")
case "$JSONP" in "/**/cb_1("*) ;; *) fail "valid JSONP callback was not honoured" ;; esac
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -c "$JAR" -b "$JAR" "$BASE_URL/index.php/site_admin/user/login/(r)/$(php -r 'echo rawurlencode(base64_encode("//evil.example/x"));')")
case "$LOC" in *evil.example*) fail "login redirect parameter allows an off-site redirect" ;; esac

echo "8c. AI assistant: reply suggestions and auto-reply against an OpenAI compatible server"
LLM_PORT=9500
rm -f "${TMPDIR:-/tmp}/lhc-mock-llm-last.json"
php -S "127.0.0.1:${LLM_PORT}" "$(dirname "$0")/mock-llm.php" > /dev/null 2>&1 &
LLM_PID=$!
trap 'kill $SERVER_PID $MOCK_PID $LLM_PID 2>/dev/null || true; echo "--- php -S log"; cat "$LOG"' EXIT
AI_SETTINGS=$(php -r 'echo serialize(array("enabled"=>1,"base_url"=>"http://127.0.0.1:9500/v1","model"=>"ci-model","mask_pii"=>1,"suggest_enabled"=>1,"autoreply_enabled"=>1,"autoreply_departments"=>"1","autoreply_max"=>5,"timeout"=>10));')
mysql "${mysql_args[@]}" -e "INSERT INTO lh_chat_config (\`identifier\`, \`value\`, \`type\`, \`explain\`, \`hidden\`) VALUES ('ai_assistant', '$AI_SETTINGS', 0, 'AI assistant', 1) ON DUPLICATE KEY UPDATE \`value\`='$AI_SETTINGS'"
AI_CHAT=$(php "$(dirname "$0")/ai-fixture.php" . 2>/dev/null | tail -1)
AI_ID=$(echo "$AI_CHAT" | php -r 'echo json_decode(stream_get_contents(STDIN), true)["id"];')
AI_HASH=$(echo "$AI_CHAT" | php -r 'echo json_decode(stream_get_contents(STDIN), true)["hash"];')
[ -n "$AI_ID" ] || fail "AI fixture chat was not created"
CSRF=$(curl -s -b "$JAR" -c "$JAR" "$BASE_URL/index.php/site_admin/" | grep -o "confLH.csrf_token = '[^']*'" | head -1 | sed "s/.*= '//; s/'$//")
[ -n "$CSRF" ] || fail "could not read the CSRF token from the admin page"
[ "$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -X POST "$BASE_URL/index.php/site_admin/ai/suggest/$AI_ID")" = "403" ] || fail "suggestion without a CSRF token must be refused"
SUGGESTION=$(curl -s -b "$JAR" -X POST -H "X-CSRFToken: $CSRF" "$BASE_URL/index.php/site_admin/ai/suggest/$AI_ID")
grep -q 'We are open from 9:00' <<< "$SUGGESTION" || fail "no suggestion from the model server (got: $SUGGESTION)"
LAST_REQUEST=$(cat "${TMPDIR:-/tmp}/lhc-mock-llm-last.json")
grep -q '\[email\]' <<< "$LAST_REQUEST" || fail "personal data was not masked before reaching the model"
grep -q 'ai.visitor@example.com' <<< "$LAST_REQUEST" && fail "visitor e-mail reached the model server"
grep -q '"model":"ci-model"' <<< "$LAST_REQUEST" || fail "configured model was not requested"
# The visitor's request returns before the model is called (the reply is
# written after the response is sent). php -S serves one request at a time, so
# a follow-up request returns only once that background work has finished.
visitor_says() {
  curl -s -o /dev/null -X POST --data-urlencode "msg=$1" "$BASE_URL/index.php/chat/addmsguser/$AI_ID/$AI_HASH"
  curl -s -o /dev/null "$BASE_URL/index.php/system/health"
}
# visitor writes while waiting: the assistant answers as the bot
visitor_says "When are you open?"
BOT_REPLIES=$(mysql "${mysql_args[@]}" -N -e "SELECT COUNT(*) FROM lh_msg WHERE chat_id=$AI_ID AND user_id=-2 AND msg LIKE 'We are open from 9:00%'")
[ "$BOT_REPLIES" = "1" ] || fail "assistant did not answer the waiting visitor (found $BOT_REPLIES replies)"
# a question the model cannot answer hands the chat to the team, then the assistant stays quiet
visitor_says "I want a refund"
OUT=$(mysql "${mysql_args[@]}" -N -e "SELECT chat_variables FROM lh_chat WHERE id=$AI_ID"); grep -q '"handoff":true' <<< "$OUT" || fail "model [HANDOFF] did not hand the chat to the team"
OUT=$(mysql "${mysql_args[@]}" -N -e "SELECT COUNT(*) FROM lh_msg WHERE chat_id=$AI_ID AND user_id=-2 AND msg LIKE 'Let me connect you%'"); grep -qx 1 <<< "$OUT" || fail "handoff message was not shown to the visitor"
visitor_says "Hello again"
[ "$(mysql "${mysql_args[@]}" -N -e "SELECT COUNT(*) FROM lh_msg WHERE chat_id=$AI_ID AND user_id=-2")" = "2" ] || fail "assistant kept answering after the handoff"
AI_AUDITS=$(mysql "${mysql_args[@]}" -N -e "SELECT COUNT(*) FROM lh_audits WHERE category='AI'")
[ "$AI_AUDITS" -ge 3 ] || fail "AI calls were not written to the audit log (found $AI_AUDITS)"
OUT=$(mysql "${mysql_args[@]}" -N -e "SELECT message FROM lh_audits WHERE category='AI'"); grep -q 'When are you open' <<< "$OUT" && fail "message text leaked into the AI audit log"
# settings page: connection test against the model server, then save
FORM_TOKEN=$(curl -s -b "$JAR" -c "$JAR" "$BASE_URL/index.php/site_admin/ai/configuration" | grep -o 'name="csfr_token" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"$//')
[ -n "$FORM_TOKEN" ] || fail "AI settings page did not render"
AI_FORM=(--data-urlencode "csfr_token=$FORM_TOKEN" --data-urlencode "enabled=on" --data-urlencode "base_url=http://127.0.0.1:9500/v1" --data-urlencode "model=ci-model" --data-urlencode "suggest_enabled=on" --data-urlencode "mask_pii=on" --data-urlencode "autoreply_enabled=on" --data-urlencode "autoreply_departments[]=1")
AI_TEST_PAGE=$(curl -s -b "$JAR" -X POST "${AI_FORM[@]}" --data-urlencode "TestAiConnection=1" "$BASE_URL/index.php/site_admin/ai/configuration")
grep -q 'Connection works' <<< "$AI_TEST_PAGE" || fail "AI connection test failed: $(sed 's/<[^>]*>/ /g' <<< "$AI_TEST_PAGE" | tr -s ' \n' ' ' | grep -oiE '(alert|error|failed|permission|login)[^.]{0,200}' | head -3 | tr '\n' ' ')"
OUT=$(curl -s -b "$JAR" -X POST "${AI_FORM[@]}" --data-urlencode "StoreAiSettings=1" "$BASE_URL/index.php/site_admin/ai/configuration"); grep -q 'Settings updated' <<< "$OUT" || fail "AI settings were not saved"
OUT=$(mysql "${mysql_args[@]}" -N -e "SELECT value FROM lh_chat_config WHERE identifier='ai_assistant'"); grep -q 'ci-model' <<< "$OUT" || fail "saved AI settings not found"
# opening a chat accepts it, so another site must not be able to trigger it
[ "$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -H 'Sec-Fetch-Site: cross-site' "$BASE_URL/index.php/site_admin/chat/adminchat/$AI_ID")" = "403" ] || fail "cross-site chat/adminchat request was not refused"
[ "$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -H 'Origin: https://evil.example' "$BASE_URL/index.php/site_admin/chat/adminchat/$AI_ID")" = "403" ] || fail "chat/adminchat from a foreign Origin was not refused"
# opening the chat as an operator shows the suggestion button (done last: it may assign the chat)
OUT=$(curl -s -b "$JAR" "$BASE_URL/index.php/site_admin/chat/adminchat/$AI_ID"); grep -q "chat-ai-suggest-$AI_ID" <<< "$OUT" || fail "suggestion button missing from the operator chat window"
mysql "${mysql_args[@]}" -e "DELETE FROM lh_chat_config WHERE identifier='ai_assistant'"

echo "8d. a chat is protected by its hash, accounts by permissions"
ACCESS=$(php "$(dirname "$0")/access-fixture.php" . 2>/dev/null | tail -1)
field() { echo "$ACCESS" | php -r '$d = json_decode(stream_get_contents(STDIN), true); echo $d[$argv[1]] ?? "";' "$1"; }
A_ID=$(field id); A_HASH=$(field hash); A_VID=$(field vid); OP_ID=$(field user); OP_GROUP=$(field group)
[ -n "$OP_GROUP" ] || fail "access fixture was not created (got: ${ACCESS:0:300})"
# the number of a chat must not be enough to get its hash
OUT=$(curl -s "$BASE_URL/index.php/file/fileoptions/$A_ID/wrong"); grep -q "$A_HASH" <<< "$OUT" && fail "file/fileoptions gives the chat hash to anyone"
OUT=$(curl -s "$BASE_URL/index.php/file/fileoptions/$A_ID/$A_HASH"); grep -q "$A_HASH" <<< "$OUT" || fail "file/fileoptions refuses the visitor of the chat (got: ${OUT:0:200})"
# the visitor id alone does not change a chat, the chat hash does
nick() { mysql "${mysql_args[@]}" -N -e "SELECT nick FROM lh_chat WHERE id=$A_ID"; }
curl -s -o /dev/null --data-urlencode 'data={"smoke_nick":"Changed Nick"}' "$BASE_URL/index.php/chat/updatejsvars/(vid)/$A_VID"
[ "$(nick)" = "Original Nick" ] || fail "chat was changed with the visitor id alone"
curl -s -o /dev/null --data-urlencode 'data={"smoke_nick":"Changed Nick"}' "$BASE_URL/index.php/chat/updatejsvars/(vid)/$A_VID/(hash)/${A_ID}_${A_HASH}"
[ "$(nick)" = "Changed Nick" ] || fail "chat variables are not updated with the chat hash (nick: $(nick))"
# JSON true is not a hash
OUT=$(curl -s -X POST -H 'Content-Type: application/json' -d "{\"id\":$A_ID,\"hash\":true}" "$BASE_URL/index.php/widgetrestapi/fetchmessages"); grep -q '"messages":\[{' <<< "$OUT" && fail "JSON true was accepted as a chat hash"
# a push subscription may point only to a push service of the browsers
subscribe() { curl -s -o /dev/null --data-urlencode "data={\"endpoint\":\"$1\",\"keys\":{\"p256dh\":\"x\",\"auth\":\"y\"}}" "$BASE_URL/index.php/notifications/subscribe/(hash)/${A_ID}_${A_HASH}"; mysql "${mysql_args[@]}" -N -e "SELECT COUNT(*) FROM lh_notification_subscriber WHERE chat_id=$A_ID"; }
[ "$(subscribe 'https://127.0.0.1:9500/internal')" = "0" ] || fail "a visitor stored a push subscription for an internal address"
[ "$(subscribe 'https://fcm.googleapis.com/fcm/send/smoke')" = "1" ] || fail "a valid push subscription was not stored"
mysql "${mysql_args[@]}" -e "DELETE FROM lh_notification_subscriber WHERE chat_id=$A_ID"
# names in the URL are not cleaned into a valid module
[ "$(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/index.php/sys~tem/health")" = "404" ] || fail "a malformed module name was accepted"
# operators cannot give themselves more access through the REST API
put_self() { curl -s -X PUT -u "plain.operator:plainkey00000000000000000000000000000000" -H 'Content-Type: application/json' -d "$1" "$BASE_URL/index.php/restapi/user/$2"; }
OUT=$(put_self '{"surname":"Renamed"}' "$OP_ID"); grep -q '"error":false' <<< "$OUT" || fail "an operator cannot change their own name over the REST API (got: ${OUT:0:300})"
OUT=$(put_self '{"all_departments":true,"departments":[0],"departments_read":[]}' "$OP_ID"); grep -q '"error":true' <<< "$OUT" || fail "an operator got all departments over the REST API"
OUT=$(put_self '{"user_groups":[1]}' "$OP_ID"); grep -q '"error":true' <<< "$OUT" || fail "an operator changed their own groups over the REST API"
OUT=$(put_self '{"password":"Taken!12345"}' 1); grep -q '"error":true' <<< "$OUT" || fail "an operator changed the administrator over the REST API"
OP_STATE=$(mysql "${mysql_args[@]}" -N -e "SELECT CONCAT(surname,'|',all_departments,'|',(SELECT GROUP_CONCAT(group_id) FROM lh_groupuser WHERE user_id=$OP_ID),'|',(SELECT COUNT(*) FROM lh_userdep WHERE user_id=$OP_ID)) FROM lh_users WHERE id=$OP_ID")
[ "$OP_STATE" = "Renamed|0|$OP_GROUP|0" ] || fail "unexpected operator state after refused changes: $OP_STATE"
# the legacy XML API uses the same lock as the login form
xml_login() { curl -s --data-urlencode "username=plain.operator" --data-urlencode "password=$1" "$BASE_URL/index.php/xml/checklogin"; }
OUT=$(xml_login 'PlainOperator!123'); grep -q '"result":true' <<< "$OUT" || fail "XML API login does not work (got: ${OUT:0:200})"
for i in 1 2 3 4 5; do xml_login "wrong-$i" > /dev/null; done
OUT=$(xml_login 'PlainOperator!123'); grep -q '"result":false' <<< "$OUT" || fail "XML API login is not locked after repeated wrong passwords"
mysql "${mysql_args[@]}" -e "DELETE FROM lh_login_throttle; DELETE FROM lh_abstract_chat_variable WHERE var_name='Smoke nick'; DELETE FROM lh_abstract_rest_api_key WHERE user_id=$OP_ID"

echo "9. data retention policy and data subject requests"
IDS=$(php "$(dirname "$0")/gdpr-fixture.php" . 2>/dev/null | tail -1)
id_of() { echo "$IDS" | php -r '$d = json_decode(stream_get_contents(STDIN), true); echo $d[$argv[1]];' "$1"; }
RETENTION=$(php -r 'echo serialize(array("anonymize_after_days"=>30,"delete_after_days"=>365,"anonymize_operator_messages"=>0,"batch_size"=>500));')
mysql "${mysql_args[@]}" -e "INSERT INTO lh_chat_config (\`identifier\`, \`value\`, \`type\`, \`explain\`, \`hidden\`) VALUES ('gdpr_retention', '$RETENTION', 0, 'Data retention and anonymisation policy', 1) ON DUPLICATE KEY UPDATE \`value\`='$RETENTION'"
php cron.php -s site_admin -c cron/data_retention 2>/dev/null | grep '3 chats anonymised, 1 chats deleted' > /dev/null || fail "retention run did not anonymise 3 and delete 1 chat"
ANON=$(mysql "${mysql_args[@]}" -N -e "SELECT CONCAT(anonymized,'|',nick,'|',email,'|',phone,'|',ip,'|',remarks,'|',additional_data) FROM lh_chat WHERE id=$(id_of anon)")
[ "$ANON" = "2|Visitor|||||" ] || fail "chat was not fully anonymised: $ANON"
[ "$(mysql "${mysql_args[@]}" -N -e "SELECT COUNT(*) FROM lh_msg WHERE chat_id=$(id_of anon) AND user_id=0 AND msg<>'[anonymized]'")" = "0" ] || fail "visitor messages were not blanked"
[ "$(mysql "${mysql_args[@]}" -N -e "SELECT COUNT(*) FROM lh_chat_file WHERE chat_id=$(id_of anon)")" = "0" ] || fail "uploaded files were not deleted"
[ "$(mysql "${mysql_args[@]}" -N -e "SELECT COUNT(*) FROM lh_chat WHERE id=$(id_of delete)")" = "0" ] || fail "expired chat was not deleted"
[ "$(mysql "${mysql_args[@]}" -N -e "SELECT anonymized FROM lh_chat WHERE id=$(id_of active)")" = "0" ] || fail "an active chat was anonymised"
[ "$(mysql "${mysql_args[@]}" -N -e "SELECT anonymized FROM lh_chat_archive_900 WHERE id=$(id_of archived_anon)")" = "2" ] || fail "archived chat was not anonymised"
php cli/gdpr.php export 'Bob.Subject@example.com' 2>/dev/null | grep '"chat_count": 2' > /dev/null || fail "subject export did not find the live and archived chat"
php cli/gdpr.php erase 'bob.subject@example.com' --yes 2>/dev/null | grep '2 chat(s) erased' > /dev/null || fail "subject erase did not delete 2 chats"
[ "$(mysql "${mysql_args[@]}" -N -e "SELECT COUNT(*) FROM lh_audits WHERE category='DataProtection' AND message LIKE '%bob.subject%'")" = "0" ] || fail "the audit log stored the data subject's e-mail address"

echo "smoke test passed"
