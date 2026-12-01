#!/usr/bin/env bash
# WordPress 6.5 smoke for the PixelFlow settings page (change externalize-admin-react).
# Starts a disposable WordPress 6.5 site in Docker, installs build/pixelflow.zip, runs the
# Playwright spec against it and removes everything. Run by hand; see README.md.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
E2E_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
PLUGIN_DIR="$(cd "$E2E_DIR/.." && pwd)"
ZIP="$PLUGIN_DIR/build/pixelflow.zip"

WP_IMAGE="${COMPAT_WP_IMAGE:-wordpress:6.5-php8.1-apache}"
CLI_IMAGE="${COMPAT_CLI_IMAGE:-wordpress:cli-php8.1}"
DB_IMAGE="${COMPAT_DB_IMAGE:-mariadb:10.11}"

command -v docker >/dev/null || { echo "docker is required" >&2; exit 1; }
[ -f "$ZIP" ] || { echo "$ZIP is missing; run ./build_plugin.sh first" >&2; exit 1; }
[ -d "$E2E_DIR/node_modules/@playwright" ] || { echo "run npm install in e2e/ first" >&2; exit 1; }

RUN_ID="pfcompat$$"
NETWORK="${RUN_ID}_net"
DB="${RUN_ID}_db"
WP="${RUN_ID}_wp"
PORT="$(python3 -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1",0)); print(s.getsockname()[1])')"
# Fictional credentials, generated per run and never stored.
DB_PASS="$(openssl rand -hex 12)"
ADMIN_USER="compat_admin"
ADMIN_PASS="$(openssl rand -hex 12)"
BASE_URL="http://localhost:$PORT"

cleanup() {
  docker rm -f "$WP" "$DB" >/dev/null 2>&1 || true
  docker network rm "$NETWORK" >/dev/null 2>&1 || true
}
trap cleanup EXIT

wpcli() {
  docker run --rm --network "$NETWORK" --volumes-from "$WP" --user 33:33 \
    -e WORDPRESS_DB_HOST="$DB" -e WORDPRESS_DB_USER=wp -e WORDPRESS_DB_PASSWORD="$DB_PASS" -e WORDPRESS_DB_NAME=wp \
    "$CLI_IMAGE" wp --path=/var/www/html "$@"
}

echo "== starting containers ($WP_IMAGE, $DB_IMAGE) on port $PORT"
docker network create "$NETWORK" >/dev/null
docker run -d --name "$DB" --network "$NETWORK" \
  -e MARIADB_DATABASE=wp -e MARIADB_USER=wp -e MARIADB_PASSWORD="$DB_PASS" -e MARIADB_RANDOM_ROOT_PASSWORD=1 \
  "$DB_IMAGE" >/dev/null
docker run -d --name "$WP" --network "$NETWORK" -p "127.0.0.1:$PORT:80" \
  -e WORDPRESS_DB_HOST="$DB" -e WORDPRESS_DB_USER=wp -e WORDPRESS_DB_PASSWORD="$DB_PASS" -e WORDPRESS_DB_NAME=wp \
  "$WP_IMAGE" >/dev/null

echo "== waiting for WordPress files and the database"
for _ in $(seq 1 60); do
  # No `wp db` subcommands (they use the mysql client, which refuses the server's missing TLS) and
  # no wp eval (it stops on a site that is not installed yet).
  if docker exec "$WP" test -f /var/www/html/wp-config.php 2>/dev/null \
    && docker exec "$DB" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then
    ready=1
    break
  fi
  sleep 2
done
[ "${ready:-0}" = 1 ] || { echo "WordPress or the database did not come up" >&2; exit 1; }

echo "== installing WordPress and the plugin"
wpcli core install --url="$BASE_URL" --title="PixelFlow compat" \
  --admin_user="$ADMIN_USER" --admin_password="$ADMIN_PASS" --admin_email="admin@example.test" --skip-email >/dev/null
WP_VERSION="$(wpcli core version)"
case "$WP_VERSION" in
  6.5*) ;;
  *) echo "expected WordPress 6.5, got $WP_VERSION" >&2; exit 1 ;;
esac
# The Docker daemon may not see host paths, so the zip is copied in rather than bind-mounted.
docker cp "$ZIP" "$WP:/var/www/html/pixelflow.zip"
docker exec "$WP" chown 33:33 /var/www/html/pixelflow.zip
wpcli plugin install /var/www/html/pixelflow.zip --activate >/dev/null
docker exec "$WP" rm -f /var/www/html/pixelflow.zip
# A decided, configured site, so the settings panel with its tabs renders.
wpcli option update pixelflow_general_options '{"enabled":0,"enabled_decided":1}' --format=json >/dev/null
echo "WordPress $WP_VERSION, plugin active"

echo "== running the smoke spec"
cd "$E2E_DIR"
COMPAT_BASE_URL="$BASE_URL" COMPAT_ADMIN_USER="$ADMIN_USER" COMPAT_ADMIN_PASS="$ADMIN_PASS" \
  COMPAT_WP_VERSION="$WP_VERSION" npx playwright test --config=compat/playwright.config.ts
