#!/usr/bin/env bash
# Installs the committed files on a disposable Apache container (official PHP image) and runs web-smoke.sh.
# A second site points at the whole project, the mistake the .htaccess of the root has to contain.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
name="starter-apache-$$"
temporary_root="${RUNNER_TEMP:-${TMPDIR:-/tmp}}"
stage="$(mktemp -d "$temporary_root/starter-apache.XXXXXXXX")"
cleanup() {
    docker rm -f "$name" >/dev/null 2>&1 || true
    if [[ "$stage" == "$temporary_root"/starter-apache.* ]]; then
        rm -rf -- "${stage:?}"
    fi
}
trap cleanup EXIT

git -C "$root" archive HEAD | tar -x -C "$stage"
composer install --working-dir="$stage" --no-dev --no-scripts --classmap-authoritative --no-interaction --no-progress
password="synthetic-$(openssl rand -hex 12)"

docker run -d --name "$name" -p 127.0.0.1::80 -p 127.0.0.1::81 php:8.5-apache >/dev/null
# The application is copied and set up by the user of the web server, which then owns its storage.
app() { docker exec -i -u www-data -w /tmp/app "$name" "$@"; }
docker exec -u www-data "$name" mkdir /tmp/app
tar -C "$stage" -cf - . | app tar -xf -
app php scripts/create-env.php
app php scripts/migrate.php
setup_code="$(docker exec -u www-data -w /tmp/app -e "APP_USER_PASSWORD=$password" "$name" \
    php scripts/create-user.php --tenant=acme --email=owner@acme.example.test --name=Owner --role=owner \
    | sed -n 's/^Two-factor setup code (shown only now): //p')"
[ -n "$setup_code" ] || exit 1
docker exec "$name" bash -c '
    set -e
    printf "Listen 81\n" >> /etc/apache2/ports.conf
    for site in "80 /tmp/app/public" "81 /tmp/app"; do
        set -- $site
        printf "<VirtualHost *:%s>\nDocumentRoot %s\n<Directory /tmp/app>\nAllowOverride All\nRequire all granted\n</Directory>\n</VirtualHost>\n" "$1" "$2"
    done > /etc/apache2/sites-available/000-default.conf
    a2enmod rewrite >/dev/null
    apache2ctl configtest
    apache2ctl graceful
'
right="http://$(docker port "$name" 80/tcp)"
wrong="http://$(docker port "$name" 81/tcp)"
for _ in $(seq 30); do curl -fs "$right/health" >/dev/null 2>&1 && break; sleep 1; done

bash "$root/tools/web-smoke.sh" "$right" "$password" "$setup_code" || { docker logs "$name" | tail -30; exit 1; }

failed=0
for path in "" composer.json .env .env.example config/app.php vendor/autoload.php storage/database/app.sqlite; do
    status="$(curl -s -o /dev/null -w '%{http_code}' --path-as-is "$wrong/$path" || true)"
    if [ "$status" = 403 ]; then echo "ok: wrong root /$path is 403"; else echo "FAILED: wrong root /$path is $status"; failed=1; fi
done
[ "$failed" = 0 ] || exit 1
echo "Apache check passed."
