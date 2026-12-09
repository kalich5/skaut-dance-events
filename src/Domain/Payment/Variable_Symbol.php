<?php
/**
 * Contains the Variable_Symbol class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Payment;

use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * A variable symbol `YYYYNNNNNN`: the year the order was created and a per-site sequence (ADR-0005).
 */
final class Variable_Symbol {

	public const MAX_SEQUENCE = 999999;

	/**
	 * Constructs the symbol.
	 *
	 * @param int $year     The year the order was created.
	 * @param int $sequence The sequence number within the site and year.
	 *
	 * @throws Domain_Exception If the year or sequence is out of range.
	 */
	private function __construct( private readonly int $year, private readonly int $sequence ) {
		if ( $year < 2000 || $year > 9999 ) {
			throw new Domain_Exception( 'The variable symbol year is out of range.' );
		}

		if ( $sequence < 1 || $sequence > self::MAX_SEQUENCE ) {
			throw new Domain_Exception( 'The variable symbol sequence is out of range.' );
		}
	}

	/**
	 * The symbol for a year and sequence number.
	 *
	 * @param int $year     The year the order was created.
	 * @param int $sequence The sequence number, 1 to 999 999.
	 */
	public static function from_parts( int $year, int $sequence ): self {
		return new self( $year, $sequence );
	}

	/**
	 * Parses a symbol, e.g. from a bank statement. Accepts exactly ten ASCII digits.
	 *
	 * @param string $symbol The symbol.
	 *
	 * @throws Domain_Exception If the symbol is malformed.
	 */
	public static function from_string( string $symbol ): self {
		if ( 1 !== preg_match( '/^[0-9]{10}$/D', $symbol ) ) {
			throw new Domain_Exception( 'A variable symbol has exactly ten digits.' );
		}

		return new self( (int) substr( $symbol, 0, 4 ), (int) substr( $symbol, 4 ) );
	}

	/**
	 * The year the order was created.
	 */
	public function year(): int {
		return $this->year;
	}

	/**
	 * The sequence number within the site and year.
	 */
	public function sequence(): int {
		return $this->sequence;
	}

	/**
	 * Whether another symbol is the same.
	 *
	 * @param Variable_Symbol $other The other symbol.
	 */
	public function equals( Variable_Symbol $other ): bool {
		return $other->year === $this->year && $other->sequence === $this->sequence;
	}

	/**
	 * The ten-digit symbol.
	 */
	public function __toString(): string {
		return sprintf( '%04d%06d', $this->year, $this->sequence );
	}
}
