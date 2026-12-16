<?php
/**
 * Contains the Statement_Parser_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Payment;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Application\Payment\Invalid_Statement;
use SkautDance\Events\Application\Payment\Statement_Mapping;
use SkautDance\Events\Application\Payment\Statement_Parser;
use SkautDance\Events\Domain\Payment\Bank_Payment;

/**
 * Tests reading bank statements.
 *
 * @covers \SkautDance\Events\Application\Payment\Statement_Parser
 * @covers \SkautDance\Events\Application\Payment\Statement_Mapping
 * @covers \SkautDance\Events\Application\Payment\Parsed_Statement
 * @covers \SkautDance\Events\Application\Payment\Invalid_Statement
 * @covers \SkautDance\Events\Domain\Payment\Bank_Payment
 */
final class Statement_Parser_Test extends TestCase {

	/**
	 * A Fio export: preamble, incoming, outgoing and invalid rows.
	 */
	public const FIO = "\xEF\xBB\xBF\"accountId\";\"2000145399\"\n\"bankId\";\"2010\"\n\n"
		. "\"ID pohybu\";\"Datum\";\"Objem\";\"Měna\";\"Protiúčet\";\"Název protiúčtu\";\"Kód banky\";\"VS\";\"Zpráva pro příjemce\"\n"
		. "\"26001\";\"16.12.2026\";\"350,00\";\"CZK\";\"19-2000145399\";\"Jana\";\"0800\";\"2026000001\";\"Ples  Jana\"\n"
		. "\"26002\";\"16.12.2026\";\"-1 200,50\";\"CZK\";\"\";\"\";\"\";\"\";\"Nájem\"\n"
		. "\"26003\";\"31.02.2026\";\"100,00\";\"CZK\";\"\";\"\";\"\";\"\";\"\"\n"
		. "\"26004\";\"17.12.2026\";\"1 500,5\";\"CZK\";\"123/0100\";\"\";\"0300\";\"0002026000002\";\"\"\n";

	/**
	 * Tests the Fio preset.
	 */
	public function test_fio(): void {
		$statement = ( new Statement_Parser() )->parse( self::FIO, Statement_Mapping::fio() );

		$this->assertSame( 4, $statement->rows );
		$this->assertSame( 1, $statement->skipped );
		$this->assertSame(
			array(
				array(
					'row'   => 3,
					'field' => 'date',
				),
			),
			$statement->errors
		);
		$this->assertSame(
			array(
				array( '26001', '2026-12-16', 35000, 'CZK', '2026000001', '19-2000145399/0800', 'Ples Jana' ),
				array( '26004', '2026-12-17', 150050, 'CZK', '2026000002', '123/0100', '' ),
			),
			array_map( self::row( ... ), $statement->payments )
		);
	}

	/**
	 * Tests a mapped export: commas, Windows-1250, ISO dates, thousands separators, no currency or ID columns.
	 */
	public function test_mapped(): void {
		$mapping = Statement_Mapping::from_array(
			array(
				'date'            => 'Booking date',
				'amount'          => 'Amount',
				'variable_symbol' => 'VS',
				'message'         => 'Note',
				'unknown'         => 'x',
				'account'         => 42,
			)
		);
		$csv     = "Booking date,Amount,VS,Note\n2026-12-16,\"1.234,50\",7,\"\x9elut\xfd k\xf9\xf2\"\n\n2026-12-16,abc,7,\n";

		$statement = ( new Statement_Parser() )->parse( $csv, $mapping );

		$this->assertSame( array( 'date', 'amount', 'variable_symbol', 'message' ), array_keys( $mapping->columns ) );
		$this->assertSame( array( array( null, '2026-12-16', 123450, 'CZK', '7', '', 'žlutý kůň' ) ), array_map( self::row( ... ), $statement->payments ) );
		$this->assertSame( 2, $statement->rows, 'Empty lines are not rows.' );
		$this->assertSame( 'amount', $statement->errors[0]['field'] );
	}

	/**
	 * Tests the fingerprint: the bank ID when there is one, otherwise all fields.
	 */
	public function test_fingerprint(): void {
		$parser = new Statement_Parser();
		$first  = $parser->parse( self::FIO, Statement_Mapping::fio() )->payments;
		$again  = $parser->parse( str_replace( 'Ples  Jana', 'Changed', self::FIO ), Statement_Mapping::fio() )->payments;

		$this->assertSame( $first[0]->fingerprint(), $again[0]->fingerprint(), 'Same bank ID.' );

		$mapping = Statement_Mapping::from_array(
			array(
				'date'    => 'D',
				'amount'  => 'A',
				'message' => 'M',
			)
		);
		$rows    = $parser->parse( "D;A;M\n1.12.2026;10;a\n1.12.2026;10;a\n1.12.2026;10;b\n", $mapping )->payments;

		$this->assertSame( $rows[0]->fingerprint(), $rows[1]->fingerprint() );
		$this->assertNotSame( $rows[0]->fingerprint(), $rows[2]->fingerprint() );
	}

	/**
	 * Tests files that cannot be imported.
	 */
	public function test_invalid_files(): void {
		$parser = new Statement_Parser();

		foreach ( array(
			'header'        => array( "a;b\n1;2\n", Statement_Mapping::fio() ),
			'too_many_rows' => array( "Datum;Objem\n" . str_repeat( "1.1.2026;1\n", Statement_Parser::MAX_ROWS + 1 ), Statement_Mapping::fio() ),
		) as $code => $case ) {
			try {
				$parser->parse( $case[0], $case[1] );
				$this->fail( 'Expected ' . $code );
			} catch ( Invalid_Statement $exception ) {
				$this->assertSame( $code, $exception->error_code );
			}
		}

		$this->assertFalse( Statement_Mapping::from_array( array( 'date' => 'D' ) )->is_complete() );
	}

	/**
	 * A payment as a comparable row.
	 *
	 * @param Bank_Payment $payment The payment.
	 *
	 * @return list<mixed>
	 */
	private static function row( Bank_Payment $payment ): array {
		return array( $payment->transaction_id, $payment->booked_on->format( 'Y-m-d' ), $payment->amount->minor_amount(), $payment->amount->currency()->code(), $payment->variable_symbol, $payment->counter_account, $payment->message );
	}
}
