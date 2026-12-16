<?php
/**
 * Contains the Csv_Writer class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Csv;

use SkautDance\Events\Domain\Money\Money;

/**
 * Writes CSV for Czech Excel (ADR-0034): UTF-8 with BOM, `;`, decimal comma, text that cannot run as a formula.
 */
final class Csv_Writer {

	public const BOM = "\xEF\xBB\xBF";

	/**
	 * Constructs the writer and writes the BOM.
	 *
	 * @param resource $stream The open stream.
	 */
	public function __construct( private $stream ) {
		fwrite( $this->stream, self::BOM ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- A stream, not a file.
	}

	/**
	 * Writes one row.
	 *
	 * @param list<string|int|Money|null> $values The values; text is neutralized, numbers and money are not.
	 */
	public function row( array $values ): void {
		fwrite( $this->stream, self::line( $values ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- A stream, not a file.
	}

	/**
	 * One CSV line with CRLF.
	 *
	 * @param list<string|int|Money|null> $values The values.
	 */
	public static function line( array $values ): string {
		return implode( ';', array_map( array( self::class, 'field' ), $values ) ) . "\r\n";
	}

	/**
	 * One field, quoted when needed.
	 *
	 * @param string|int|Money|null $value The value.
	 */
	private static function field( string|int|Money|null $value ): string {
		$text = match ( true ) {
			null === $value => '',
			is_int( $value ) => (string) $value,
			$value instanceof Money => str_replace( '.', ',', $value->to_decimal() ),
			// A leading =, +, -, @, tab or CR would make a spreadsheet run the text as a formula.
			default => 1 === preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value,
		};

		return 1 === preg_match( '/[;"\r\n]/', $text ) ? '"' . str_replace( '"', '""', $text ) . '"' : $text;
	}
}
