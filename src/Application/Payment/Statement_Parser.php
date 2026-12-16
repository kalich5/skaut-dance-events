<?php
/**
 * Contains the Statement_Parser class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Payment;

use DateTimeImmutable;
use DateTimeZone;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Payment\Bank_Payment;
use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * Reads incoming payments from a bank statement CSV (ADR-0028): UTF-8 or Windows-1250, `;` or `,`, the header
 * row found by the mapped column names (lines before it are skipped), exact amounts, never floats.
 */
final class Statement_Parser {

	/**
	 * The most data rows a statement may have.
	 */
	public const MAX_ROWS = 5000;

	/**
	 * The accepted date formats; a time after the date is ignored.
	 */
	private const DATE_FORMATS = array( 'd.m.Y', 'j.n.Y', 'Y-m-d', 'd/m/Y' );

	/**
	 * Parses a statement.
	 *
	 * @param string            $content The file content.
	 * @param Statement_Mapping $mapping The columns.
	 *
	 * @throws Invalid_Statement If the header row is not found or the file has too many rows.
	 */
	public function parse( string $content, Statement_Mapping $mapping ): Parsed_Statement {
		$rows   = $this->rows( self::utf8( $content ), $mapping );
		$count  = 0;
		$found  = array();
		$skip   = 0;
		$errors = array();

		foreach ( $rows as $row ) {
			if ( array() === array_filter( $row, static fn ( string $cell ): bool => '' !== $cell ) ) {
				continue;
			}

			if ( ++$count > self::MAX_ROWS ) {
				throw new Invalid_Statement( 'too_many_rows' );
			}

			$result = $this->payment( $row );

			if ( is_string( $result ) ) {
				$errors[] = array(
					'row'   => $count,
					'field' => $result,
				);
			} elseif ( null === $result ) {
				++$skip;
			} else {
				$found[] = $result;
			}
		}

		return new Parsed_Statement( $count, $found, $skip, $errors );
	}

	/**
	 * The data rows as field => value, starting after the header row.
	 *
	 * @param string            $content The UTF-8 content.
	 * @param Statement_Mapping $mapping The columns.
	 *
	 * @return list<array<string, string>>
	 *
	 * @throws Invalid_Statement If the header row is not found.
	 */
	private function rows( string $content, Statement_Mapping $mapping ): array {
		if ( ! $mapping->is_complete() ) {
			throw new Invalid_Statement( 'header' );
		}

		$wanted = array_map( 'mb_strtolower', $mapping->columns );

		foreach ( array( ';', ',', "\t" ) as $delimiter ) {
			$rows = $this->read( $content, $delimiter, $wanted );

			if ( null !== $rows ) {
				return $rows;
			}
		}

		throw new Invalid_Statement( 'header' );
	}

	/**
	 * The data rows with one delimiter, or null when the header row is not found.
	 *
	 * @param string                $content   The UTF-8 content.
	 * @param string                $delimiter The delimiter.
	 * @param array<string, string> $wanted    Field => lower-case column header.
	 *
	 * @return list<array<string, string>>|null
	 */
	private function read( string $content, string $delimiter, array $wanted ): ?array {
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream.

		if ( false === $handle ) {
			return null;
		}

		fwrite( $handle, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- In-memory stream.
		rewind( $handle );
		$columns = null;
		$rows    = array();
		$read    = 0;

		while ( $read <= self::MAX_ROWS + 1 && false !== ( $line = fgetcsv( $handle, null, $delimiter, '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Reading a stream.
			$cells = array_map( static fn ( mixed $cell ): string => trim( (string) $cell ), $line );

			if ( null !== $columns ) {
				$rows[] = array_map( static fn ( int $position ): string => $cells[ $position ] ?? '', $columns );
				++$read;
			} else {
				$columns = self::columns( $cells, $wanted );
			}
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.

		return null === $columns ? null : $rows;
	}

	/**
	 * The position of each mapped field if this is the header row, otherwise null.
	 *
	 * @param list<string>          $cells  The row.
	 * @param array<string, string> $wanted Field => lower-case column header.
	 *
	 * @return array<string, int>|null
	 */
	private static function columns( array $cells, array $wanted ): ?array {
		$index = array_flip( array_map( 'mb_strtolower', $cells ) );

		if ( ! isset( $index[ $wanted['date'] ], $index[ $wanted['amount'] ] ) ) {
			return null;
		}

		return array_filter( array_map( static fn ( string $header ): ?int => $index[ $header ] ?? null, $wanted ), 'is_int' );
	}

	/**
	 * A payment from a row, null for an outgoing or zero row, or the name of the invalid field.
	 *
	 * @param array<string, string> $row Field => value.
	 */
	private function payment( array $row ): Bank_Payment|string|null {
		$date = self::date( $row['date'] );

		if ( null === $date ) {
			return 'date';
		}

		try {
			$currency = Currency::from_code( strtoupper( '' === ( $row['currency'] ?? '' ) ? 'CZK' : $row['currency'] ) );
		} catch ( Domain_Exception ) {
			return 'currency';
		}

		$amount = self::amount( $row['amount'], $currency );

		if ( null === $amount ) {
			return 'amount';
		}

		if ( $amount <= 0 ) {
			return null;
		}

		$symbol = ltrim( (string) preg_replace( '/\s+/', '', $row['variable_symbol'] ?? '' ), '0' );

		if ( 1 !== preg_match( '/^\d{0,10}$/', $symbol ) ) {
			return 'variable_symbol';
		}

		$account = $row['account'] ?? '';
		$bank    = $row['bank_code'] ?? '';
		$id      = mb_substr( $row['transaction_id'] ?? '', 0, 64 );

		return new Bank_Payment(
			'' === $id ? null : $id,
			$date,
			new Money( $amount, $currency ),
			$symbol,
			mb_substr( '' !== $bank && '' !== $account && ! str_contains( $account, '/' ) ? $account . '/' . $bank : $account, 0, 50 ),
			mb_substr( (string) preg_replace( '/\s+/u', ' ', $row['message'] ?? '' ), 0, 140 )
		);
	}

	/**
	 * Parses a signed amount such as `1 234,50`, `-200.00` or `1.234,50` exactly into minor units.
	 *
	 * @param string   $value    The cell.
	 * @param Currency $currency The currency.
	 */
	private static function amount( string $value, Currency $currency ): ?int {
		$value    = (string) preg_replace( '/[\s\x{00A0}\x{202F}]+/u', '', $value );
		$negative = str_starts_with( $value, '-' );
		$value    = ltrim( $value, '+-' );

		if ( str_contains( $value, ',' ) && str_contains( $value, '.' ) ) {
			// The separator that comes first groups thousands.
			$value = str_replace( strrpos( $value, ',' ) > strrpos( $value, '.' ) ? '.' : ',', '', $value );
		}

		try {
			$minor = Money::from_decimal( $value, $currency )->minor_amount();
		} catch ( Domain_Exception ) {
			return null;
		}

		return $negative ? -$minor : $minor;
	}

	/**
	 * Parses a booking date.
	 *
	 * @param string $value The cell, optionally with a time.
	 */
	private static function date( string $value ): ?DateTimeImmutable {
		$value = explode( ' ', trim( $value ) )[0];

		foreach ( self::DATE_FORMATS as $format ) {
			$date = DateTimeImmutable::createFromFormat( '!' . $format, $value, new DateTimeZone( 'UTC' ) );

			if ( false !== $date && $date->format( $format ) === $value ) {
				return $date;
			}
		}

		return null;
	}

	/**
	 * The content as UTF-8 without a byte order mark.
	 *
	 * @param string $content The file content.
	 */
	private static function utf8( string $content ): string {
		if ( str_starts_with( $content, "\xEF\xBB\xBF" ) ) {
			$content = substr( $content, 3 );
		}

		if ( mb_check_encoding( $content, 'UTF-8' ) ) {
			return $content;
		}

		// shortcut: without iconv, ISO-8859-2 is used, which differs from Windows-1250 in a few letters (š, ť, ž, Š, Ť, Ž); fine while hosts have iconv.
		$converted = function_exists( 'iconv' ) ? iconv( 'Windows-1250', 'UTF-8//IGNORE', $content ) : false;

		return false === $converted ? mb_convert_encoding( $content, 'UTF-8', 'ISO-8859-2' ) : $converted;
	}
}
