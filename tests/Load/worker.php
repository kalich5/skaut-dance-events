<?php
/**
 * One load test worker: boots, waits for the common start, runs one step and prints `RESULT:` and its JSON outcome.
 *
 * Usage: php worker.php <scenario> <index> <start> <context file>
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI worker.

use SkautDance\Events\Tests\Load\Load_Scenarios;

require __DIR__ . '/boot.php';

$scenario = (string) ( $argv[1] ?? '' );
$index    = (int) ( $argv[2] ?? 0 );
$start    = (float) ( $argv[3] ?? 0 );
$context  = json_decode( (string) file_get_contents( (string) ( $argv[4] ?? '' ) ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
$late     = microtime( true ) > $start;

while ( microtime( true ) < $start ) {
	usleep( 1000 );
}

$began   = microtime( true );
$outcome = ( new Load_Scenarios() )->step( $scenario, is_array( $context ) ? $context : array(), $index );

echo "\nRESULT:" . wp_json_encode(
	array(
		'outcome' => $outcome,
		'ms'      => (int) round( ( microtime( true ) - $began ) * 1000 ),
		'late'    => $late,
	)
) . "\n";
