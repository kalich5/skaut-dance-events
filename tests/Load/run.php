<?php
/**
 * The load test driver: prepares each scenario, starts parallel workers at one moment, checks the invariants and
 * prints GitHub annotations. Exits 1 on any failure (ADR-0041).
 *
 * Usage: php run.php [workers] [scenario ...]
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions -- CLI driver.

use SkautDance\Events\Tests\Load\Load_Scenarios;

require __DIR__ . '/boot.php';

$workers   = max( 2, (int) ( $argv[1] ?? 20 ) );
$scenarios = array_slice( $argv, 2 );
$runner    = new Load_Scenarios();
$failed    = false;

foreach ( array() === $scenarios ? Load_Scenarios::NAMES : $scenarios as $scenario ) {
	$context = $runner->prepare( $scenario, $workers );
	$file    = (string) tempnam( sys_get_temp_dir(), 'sde-load' );
	file_put_contents( $file, (string) wp_json_encode( $context ) );
	$start     = microtime( true ) + 10;
	$processes = array();

	for ( $i = 0; $i < $workers; $i++ ) {
		$command = array( PHP_BINARY, __DIR__ . '/worker.php', $scenario, (string) $i, sprintf( '%.3F', $start ), $file );
		$pipes   = array();
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Parallel workers.
		$process = proc_open(
			$command,
			array(
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			),
			$pipes
		);

		if ( false === $process ) {
			fwrite( STDERR, "Cannot start a worker.\n" );
			exit( 1 );
		}

		$processes[ $i ] = array( $process, $pipes );
	}

	$results = array();

	foreach ( $processes as $i => list( $process, $pipes ) ) {
		$out = (string) stream_get_contents( $pipes[1] );
		$err = (string) stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		proc_close( $process );
		$at            = strrpos( $out, 'RESULT:' );
		$decoded       = false === $at ? null : json_decode( trim( substr( $out, $at + 7 ) ), true );
		$results[ $i ] = is_array( $decoded ) ? $decoded : array(
			'outcome' => 'error: no result: ' . substr( trim( $err . ' ' . $out ), 0, 500 ),
			'ms'      => 0,
			'late'    => false,
		);
	}

	unlink( $file );
	$outcomes = array_column( $results, 'outcome' );
	$problems = $runner->check( $scenario, $context, $outcomes );

	foreach ( $outcomes as $i => $outcome ) {
		if ( str_starts_with( $outcome, 'error' ) ) {
			$problems[] = "worker {$i}: {$outcome}";
		}
	}

	$times = array_column( $results, 'ms' );
	sort( $times );
	printf(
		"::notice title=load %s::%d workers, outcomes %s, ms median %d max %d, late %d\n",
		$scenario,
		$workers,
		str_replace( array( "\n", '%' ), array( ' ', '%25' ), (string) wp_json_encode( array_count_values( array_map( static fn ( string $o ): string => explode( ':', $o )[0], $outcomes ) ) ) ),
		$times[ intdiv( count( $times ), 2 ) ] ?? 0,
		end( $times ),
		count( array_filter( array_column( $results, 'late' ) ) )
	);

	foreach ( $problems as $problem ) {
		$failed = true;
		printf( "::error title=load %s::%s\n", $scenario, str_replace( array( '%', "\r", "\n" ), array( '%25', '%0D', '%0A' ), $problem ) );
	}
}

exit( $failed ? 1 : 0 );
