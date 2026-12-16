#!/usr/bin/env bash
# Installs the release ZIP into a clean WordPress and checks it (phase 34, ADR-0042).
# Usage: tests/Smoke/smoke.sh <zip> <wordpress-version> [multisite]
# Needs: wp (WP-CLI) on PATH, MySQL on 127.0.0.1 with user root and no password.
set -euo pipefail
# Logs need a GitHub sign-in; annotations do not.
trap 'echo "::error title=Smoke::line $LINENO failed: $BASH_COMMAND"' ERR

zip="$(realpath "$1")"
version="$2"
multisite="${3:-}"
checks="$(realpath "$(dirname "$0")/checks.php")"
root="$(mktemp -d)"
cd "$root"

wp core download --version="$version" --quiet
wp config create --dbname=smoke --dbuser=root --dbpass='' --dbhost=127.0.0.1 --skip-check --quiet \
	--extra-php <<'PHP'
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', __DIR__ . '/debug.log' );
define( 'WP_DEBUG_DISPLAY', false );
PHP
wp db create
args=(--url=localhost --title=Smoke --admin_user=admin --admin_email=admin@example.org --skip-email --quiet)

if [ -n "$multisite" ]; then
	wp core multisite-install "${args[@]}"
	wp plugin install "$zip" --activate-network
	wp eval-file "$checks"
	# A site created after network activation gets its own tables.
	wp site create --slug=second --quiet
	wp eval-file "$checks" --url=localhost/second
	wp skaut-dance-events demo create --user=admin --url=localhost/second
	wp skaut-dance-events demo delete --url=localhost/second
	wp plugin deactivate skaut-dance-events --network
else
	wp core install "${args[@]}"
	wp plugin install "$zip" --activate
	wp eval-file "$checks"
	wp skaut-dance-events demo create --user=admin
	wp skaut-dance-events demo delete
	wp plugin deactivate skaut-dance-events
fi

wp plugin uninstall skaut-dance-events

if [ -f debug.log ] && grep -qi "skaut-dance-events" debug.log; then
	grep -i "skaut-dance-events" debug.log | head -5 | sed 's/^/::error title=Smoke debug log::/'
	exit 1
fi

echo "Smoke test passed (WordPress $version${multisite:+, multisite})."
