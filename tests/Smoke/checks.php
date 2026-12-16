<?php // phpcs:ignore SlevomatCodingStandard.TypeHints.DeclareStrictTypes.DeclareStrictTypesMissing -- wp eval-file runs the file inside a function.
/**
 * Checks a plugin installed from the release ZIP; run with `wp eval-file` (phase 34, ADR-0042).
 *
 * @package skaut-dance-events
 */

use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\Rest\Rest_Api;

$skaut_dance_events_failures = array();
$skaut_dance_events_check    = static function ( bool $ok, string $label ) use ( &$skaut_dance_events_failures ): void {
	echo ( $ok ? 'ok   ' : '::error title=Smoke check::FAIL ' ), $label, "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.

	if ( ! $ok ) {
		$skaut_dance_events_failures[] = $label;
	}
};

global $wpdb;

$skaut_dance_events_migrations = Migrations::shipped();
$skaut_dance_events_check( (int) get_option( Migrator::VERSION_OPTION ) === $skaut_dance_events_migrations->latest_version(), 'schema is at version ' . $skaut_dance_events_migrations->latest_version() );

foreach ( $skaut_dance_events_migrations->tables() as $skaut_dance_events_table ) {
	$skaut_dance_events_name = $wpdb->prefix . 'sd_' . $skaut_dance_events_table;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Smoke check.
	$skaut_dance_events_check( $skaut_dance_events_name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $skaut_dance_events_name ) ) ), 'table ' . $skaut_dance_events_name );
}

$skaut_dance_events_check( array_key_exists( '/' . Rest_Api::NAMESPACE, rest_get_server()->get_routes() ), 'REST namespace ' . Rest_Api::NAMESPACE );
$skaut_dance_events_check( WP_Block_Type_Registry::get_instance()->is_registered( 'skaut-dance-events/hall-map' ), 'hall map block' );
$skaut_dance_events_check( WP_Block_Type_Registry::get_instance()->is_registered( 'skaut-dance-events/order' ), 'order block' );

foreach ( array( 'hall-editor', 'hall-map-editor', 'hall-map-view', 'order-editor', 'checkin-scan' ) as $skaut_dance_events_entry ) {
	$skaut_dance_events_check( is_readable( WP_PLUGIN_DIR . '/skaut-dance-events/build/' . $skaut_dance_events_entry . '.js' ), 'build/' . $skaut_dance_events_entry . '.js' );
}

if ( array() !== $skaut_dance_events_failures ) {
	fwrite( STDERR, count( $skaut_dance_events_failures ) . " smoke check(s) failed.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
	exit( 1 );
}
