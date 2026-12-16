<?php
/**
 * Boots WordPress with the plugin on the installed test database, without the test suite: no reinstall, no
 * transaction, so parallel processes see each other's writes (ADR-0041). Require it from the file scope.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Load test bootstrap.

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

$_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( '' === $_tests_dir || false === $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

require_once $_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		require dirname( __DIR__, 2 ) . '/skaut-dance-events.php';
	}
);

require $_tests_dir . '/wp-tests-config.php';

$_SERVER['HTTP_HOST']      = (string) constant( 'WP_TESTS_DOMAIN' );
$_SERVER['SERVER_NAME']    = (string) constant( 'WP_TESTS_DOMAIN' );
$_SERVER['SERVER_PORT']    = '80';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR']    = '127.0.0.1';
$_SERVER['PHP_SELF']       = '/index.php';
$_SERVER['REQUEST_URI']    = '/';

require ABSPATH . 'wp-settings.php';
