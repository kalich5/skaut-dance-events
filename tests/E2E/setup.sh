#!/usr/bin/env bash
# Prepares a WordPress for the end-to-end tests (phase 37, ADR-0044): the plugin ZIP, its demo data, a bank
# account and a page with the Hall map and Order blocks, served by `wp server` on 127.0.0.1:8889.
# Usage: tests/E2E/setup.sh <zip> <wordpress-version>; writes E2E_* to $GITHUB_ENV.
# Needs: wp (WP-CLI), MySQL on 127.0.0.1 with user root and no password.
set -euo pipefail
trap 'echo "::error title=E2E setup::line $LINENO failed: $BASH_COMMAND"' ERR

zip="$(realpath "$1")"
version="$2"
url="http://127.0.0.1:8889"
root="$(mktemp -d)"
password="$(openssl rand -hex 16)"
echo "::add-mask::$password"
cd "$root"

wp core download --version="$version" --quiet
wp config create --dbname=e2e --dbuser=root --dbpass='' --dbhost=127.0.0.1 --skip-check --quiet
wp db create
wp core install --url="$url" --title=E2E --admin_user=admin --admin_password="$password" --admin_email=admin@example.org --skip-email --quiet
wp plugin install "$zip" --activate
wp option update skaut_dance_events_bank_account '19-2000145399/0800'
wp option update skaut_dance_events_account_holder 'Skautské středisko'
wp skaut-dance-events demo create --user=admin

event="$(wp option pluck skaut_dance_events_demo event)"
prefix="$(wp db prefix)"
wp rewrite structure "/%postname%/" --hard
page="$(wp post create --post_type=page --post_status=publish --post_title=Ples --post_name=ples --porcelain \
	--post_content="<!-- wp:skaut-dance-events/hall-map {\"event\":${event}} /--><!-- wp:skaut-dance-events/order /-->")"
wp option update skaut_dance_events_order_page "$page"

# Demo order 2 (paid by bank, two tickets, not checked in): its entrance code and order page.
order="$(wp db query "SELECT id FROM ${prefix}sd_orders WHERE email = 'demo2@example.org'" --skip-column-names)"
vs="$(wp db query "SELECT variable_symbol FROM ${prefix}sd_orders WHERE id = ${order}" --skip-column-names)"
code="$(wp eval "echo \\SkautDance\\Events\\Infrastructure\\WordPress\\Ticket_Codes::codec()->encode( ${event}, ${order} );")"
order_url="$(wp eval "echo \\SkautDance\\Events\\Infrastructure\\WordPress\\Order_Link::url( ${order}, '${vs}' );")"

PHP_CLI_SERVER_WORKERS=4 nohup wp server --host=127.0.0.1 --port=8889 > "$root/server.log" 2>&1 &
for _ in $(seq 1 30); do
	curl -fs "$url/" > /dev/null && break
	sleep 1
done

{
	echo "E2E_BASE_URL=$url"
	echo "E2E_PAGE=/ples/"
	echo "E2E_EVENT=$event"
	echo "E2E_TICKET_CODE=$code"
	echo "E2E_ORDER_URL=$order_url"
	echo "E2E_USER=admin"
	echo "E2E_PASSWORD=$password"
} >> "${GITHUB_ENV:-/dev/null}"
echo "WordPress for E2E is ready at $url (page $page, event $event)."
