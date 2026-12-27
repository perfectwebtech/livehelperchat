#!/usr/bin/env bash
# First deployment on a server that already runs nginx, exactly as DEPLOYMENT.md
# describes it: deploy/setup.sh, the generated nginx site next to an existing
# one, then deploy/verify.sh from outside. Runs after smoke-compose.sh.
set -euo pipefail

DOMAIN=chat.lhc-ci.test
OTHER=other.lhc-ci.test
WORK="$(mktemp -d)"
fail() { echo "::error::$1"; docker compose ps || true; docker compose logs --tail=60 || true; docker logs lhc-ci-nginx 2>&1 | tail -20 || true; exit 1; }
cleanup() { docker rm -f lhc-ci-nginx > /dev/null 2>&1 || true; docker compose down -v > /dev/null 2>&1 || true; rm -f .env "deploy/$DOMAIN.nginx.conf"; }
trap cleanup EXIT
[ ! -e .env ] || { echo "::error::.env already exists"; trap - EXIT; exit 1; }
echo "127.0.0.1 $DOMAIN $OTHER" | sudo tee -a /etc/hosts > /dev/null

echo "1. an application is already running behind nginx on 80 and 443"
# 443 only on 127.0.0.1: some GitHub runners have a service of their own on 127.0.0.2:443
openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj "/CN=$DOMAIN" -keyout "$WORK/key.pem" -out "$WORK/cert.pem" 2> /dev/null
chmod 644 "$WORK"/*.pem; chmod 755 "$WORK"; mkdir "$WORK/conf.d"
cat > "$WORK/conf.d/other.conf" <<CONF
server {
    listen 80;
    listen 127.0.0.1:443 ssl;
    server_name $OTHER;
    ssl_certificate /work/cert.pem;
    ssl_certificate_key /work/key.pem;
    location / { return 200 "the other application\n"; }
}
CONF
docker run -d --name lhc-ci-nginx --network host -v "$WORK:/work:ro" -v "$WORK/conf.d:/etc/nginx/conf.d:ro" nginx:1.28 > /dev/null
for _ in $(seq 1 20); do curl -s "http://$OTHER/" | grep 'the other application' > /dev/null && break; sleep 1; done

echo "2. setup refuses to take ports 80/443 from it and changes nothing"
if OUT=$(deploy/setup.sh --domain "$DOMAIN" --email ci@example.com --proxy caddy 2>&1); then fail "setup --proxy caddy ignored that port 80 is in use"; fi
grep -F 'port 80 is already used' <<< "$OUT" > /dev/null || fail "unexpected refusal: $OUT"
[ ! -e .env ] || fail "a refused setup left a .env behind"

echo "3. setup next to it"
deploy/setup.sh --domain "$DOMAIN" --email ci@example.com --proxy nginx || fail "setup failed"
[ "$(stat -c %a .env)" = "600" ] || fail ".env is readable by others"
[ "$(docker compose exec -T web printenv LHC_TRUSTED_HOST_PATTERNS)" = '^chat\.lhc-ci\.test$' ] || fail "LHC_TRUSTED_HOST_PATTERNS did not survive .env quoting"
if deploy/setup.sh --domain "$DOMAIN" --email ci@example.com --proxy nginx > /dev/null 2>&1; then fail "setup ran again over an existing .env"; fi

echo "4. the generated nginx site, with what certbot adds"
{
  sed "s#listen 80;#listen 127.0.0.1:443 ssl; ssl_certificate /work/cert.pem; ssl_certificate_key /work/key.pem;#; /listen \[::\]/d" "deploy/$DOMAIN.nginx.conf"
  echo "server { listen 80; server_name $DOMAIN; return 301 https://\$host\$request_uri; }"
} > "$WORK/conf.d/chat.conf"
docker exec lhc-ci-nginx nginx -t 2> /dev/null || fail "nginx refuses the generated site"
docker exec lhc-ci-nginx nginx -s reload 2> /dev/null; sleep 2

echo "5. checks from outside"
deploy/verify.sh "https://$DOMAIN" --insecure || fail "deploy/verify.sh reported problems"
if deploy/verify.sh "https://$OTHER" --insecure > /dev/null; then fail "deploy/verify.sh accepted another application"; fi
curl -sk "https://$OTHER/" | grep 'the other application' > /dev/null || fail "the existing application stopped working"

echo "6. the administrator can sign in over HTTPS; spoofed client IPs are ignored"
BASE="https://$DOMAIN/index.php/site_admin"
JAR="$(mktemp)"
login() {
  local token
  token=$(curl -sk -c "$JAR" -b "$JAR" "$BASE/user/login" | grep -o 'name="csfr_token" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"$//')
  curl -sk -c "$JAR" -b "$JAR" -o /dev/null -H 'X-Forwarded-For: 203.0.113.50' -H 'X-Real-IP: 203.0.113.51' -X POST "$BASE/user/login" \
    --data-urlencode "Username=admin" --data-urlencode "Password=$1" --data-urlencode "csfr_token=$token" --data-urlencode "Login=Login"
}
login wrong-on-purpose
IP=$(docker compose exec -T db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE" -N -e "SELECT ip FROM lh_users_login ORDER BY id DESC LIMIT 1"')
[ "$IP" = "127.0.0.1" ] || fail "the app logged client IP '$IP' instead of the real peer 127.0.0.1"
login "$(sed -n 's/^LHC_ADMIN_PASSWORD=//p' .env)"
curl -sk -b "$JAR" "$BASE" | grep 'user/logout' > /dev/null || fail "the administrator from .env cannot sign in"

echo "setup behind an existing nginx passed"
