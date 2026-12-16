<?php
/**
 * Tests of the CSV writer.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Csv;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Infrastructure\Csv\Csv_Writer;

/**
 * Tests the CSV format for Czech Excel (ADR-0034).
 *
 * @covers \SkautDance\Events\Infrastructure\Csv\Csv_Writer
 */
final class Csv_Writer_Test extends TestCase {

	/**
	 * Tests the BOM, delimiter, quoting, decimal comma and the formula guard.
	 */
	public function test_format(): void {
		$stream = fopen( 'php://memory', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- An in-memory stream.
		$this->assertIsResource( $stream );
		$writer = new Csv_Writer( $stream );
		$writer->row( array( 'Nováková', 'a;b', 'say "hi"', "two\nlines", 3, new Money( 35050, Currency::czk() ), null ) );
		$writer->row( array( '=1+2', '+420 777', '-5', '@SUM(A1)', "\tx", 'ok-' ) );
		rewind( $stream );

		$this->assertSame(
			Csv_Writer::BOM . "Nováková;\"a;b\";\"say \"\"hi\"\"\";\"two\nlines\";3;350,50;\r\n'=1+2;'+420 777;'-5;'@SUM(A1);'\tx;ok-\r\n",
			stream_get_contents( $stream )
		);
	}
}
