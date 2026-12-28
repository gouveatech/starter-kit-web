#!/usr/bin/env bash
# Installs the committed files behind Nginx and PHP-FPM in disposable containers and runs web-smoke.sh.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
suffix="$$"
network="starter-nginx-network-$suffix"
php="starter-php-$suffix"
nginx="starter-nginx-$suffix"
temporary_root="${RUNNER_TEMP:-${TMPDIR:-/tmp}}"
stage="$(mktemp -d "$temporary_root/starter-nginx.XXXXXXXX")"
cleanup() {
    docker rm -f "$nginx" "$php" >/dev/null 2>&1 || true
    docker network rm "$network" >/dev/null 2>&1 || true
    if [[ "$stage" == "$temporary_root"/starter-nginx.* ]]; then
        rm -rf -- "${stage:?}"
    fi
}
trap cleanup EXIT

git -C "$root" archive HEAD | tar -x -C "$stage"
composer install --working-dir="$stage" --no-dev --no-scripts --classmap-authoritative --no-interaction --no-progress
password="synthetic-$(openssl rand -hex 12)"

docker network create "$network" >/dev/null
docker run -d --name "$php" --network "$network" --network-alias starter-php php:8.5-fpm >/dev/null
app() { docker exec -i -u www-data -w /tmp/app "$php" "$@"; }
docker exec -u www-data "$php" mkdir /tmp/app
tar -C "$stage" -cf - . | app tar -xf -
app php scripts/create-env.php
app php scripts/migrate.php
setup_code="$(docker exec -u www-data -w /tmp/app -e "APP_USER_PASSWORD=$password" "$php" \
    php scripts/create-user.php --tenant=acme --email=owner@acme.example.test --name=Owner --role=owner \
    | sed -n 's/^Two-factor setup code (shown only now): //p')"
[ -n "$setup_code" ] || exit 1

docker run -d --name "$nginx" --network "$network" -p 127.0.0.1::80 \
    -v "$root/tools/nginx-check.conf:/etc/nginx/conf.d/default.conf:ro" nginx:stable-alpine >/dev/null
docker exec "$nginx" mkdir -p /tmp/app/public
docker cp "$root/public/." "$nginx:/tmp/app/public"

base="http://$(docker port "$nginx" 80/tcp)"
for _ in $(seq 30); do curl -fs "$base/health" >/dev/null 2>&1 && break; sleep 1; done

bash "$root/tools/web-smoke.sh" "$base" "$password" "$setup_code" || { docker logs "$nginx" | tail -30; docker logs "$php" | tail -30; exit 1; }
echo "Nginx and PHP-FPM check passed."
