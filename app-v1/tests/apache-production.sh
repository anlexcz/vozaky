#!/usr/bin/env bash
set -euo pipefail
tmp=$(mktemp -d)
name="vozaky-ci-${GITHUB_RUN_ID:-$$}"
trap 'docker rm -f "$name" >/dev/null 2>&1 || true; rm -rf "$tmp"' EXIT
mkdir -p "$tmp/storage/sessions" "$tmp/storage/auth" "$tmp/config"
chmod 755 "$tmp"
chmod 777 "$tmp/storage" "$tmp/storage/sessions" "$tmp/storage/auth"
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=vozaky.anlex.cz -keyout "$tmp/key.pem" -out "$tmp/cert.pem" 2>/dev/null
printf '%s\n' '<?php return ["storage"=>"/private/storage","credentials"=>"/private/config/tramstats.php"];' > "$tmp/config/production.php"
printf '%s\n' '<?php return ["dsn"=>"invalid:test","username"=>"test","password"=>"test"];' > "$tmp/config/tramstats.php"
sed -e 's|/absolute/vozaky/app-v1|/app|g' -e 's|/absolute/private/vozaky|/private|g' -e 's|/absolute/tls/fullchain.pem|/private/cert.pem|g' -e 's|/absolute/tls/privkey.pem|/private/key.pem|g' app-v1/dev/apache-production.conf.example > "$tmp/site.conf"
docker run -d --name "$name" -p 127.0.0.1:18443:443 -p 127.0.0.1:18080:80 -v "$PWD/app-v1:/app:ro" -v "$tmp:/private" php:8.3-apache bash -ec 'a2enmod ssl rewrite env >/dev/null; a2dissite 000-default >/dev/null; cp /private/site.conf /etc/apache2/sites-available/vozaky.conf; a2ensite vozaky >/dev/null; apache2ctl configtest; exec apache2-foreground'
base=https://127.0.0.1:18443
req() { curl -ksS -H 'Host: vozaky.anlex.cz' "$@"; }
for i in {1..30}; do if req "$base/admin.css" -o /dev/null 2>/dev/null; then break; fi; sleep 1; done
check() {
  local expected=$1 path=$2 actual
  actual=$(req -o "$tmp/body" -D "$tmp/headers" -w '%{http_code}' "$base$path")
  if [[ "$actual" != "$expected" ]]; then cat "$tmp/headers"; docker logs "$name"; exit 1; fi
  echo "$path: $actual PASS"
}
for font in Barlow-Regular.ttf Barlow-SemiBold.ttf Barlow-Bold.ttf BebasNeue-Regular.ttf; do
  check 200 "/?asset=$font"
  grep -qi '^Content-Type: font/ttf' "$tmp/headers"
  cmp "$tmp/body" "app-v1/fonts/$font"
done
check 404 '/?asset=../config/production.php'
check 404 '/fonts/Barlow-Regular.ttf'
check 200 /admin.css
grep -qi '^Strict-Transport-Security: max-age=31536000' "$tmp/headers"
grep -qi '^Content-Type: text/css' "$tmp/headers"
for path in /http.mjs /local-bootstrap.mjs; do check 200 "$path"; done
for path in /config/production.php /storage/limiter.json /src/web.php /vendor/autoload.php /unknown; do check 404 "$path"; done
# Apache explicitly denies its own configuration files before rewriting.
check 403 /.htaccess
check 503 /
grep -qi '^Set-Cookie: vozaky_session=.*secure.*HttpOnly.*SameSite=Strict' "$tmp/headers"
grep -qi '^Cache-Control: no-store' "$tmp/headers"
! grep -qi '^X-Powered-By:' "$tmp/headers"
[[ $(curl -ksS -H 'Host: evil.example' -o /dev/null -w '%{http_code}' "$base/") == 400 ]]
[[ $(req -o /dev/null -w '%{http_code}' http://127.0.0.1:18080/) == 301 ]]
echo 'Apache TLS integration PASS'
