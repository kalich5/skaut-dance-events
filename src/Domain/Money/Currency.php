<?php
/**
 * Contains the Currency class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Money;

use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * A supported ISO 4217 currency (ADR-0012).
 */
final class Currency {

	/**
	 * Supported currencies and their number of minor units. Only CZK in the MVP (G9).
	 */
	private const MINOR_UNITS = array( 'CZK' => 2 );

	/**
	 * Constructs the currency.
	 *
	 * @param string $code The ISO 4217 code.
	 */
	private function __construct( private readonly string $code ) {}

	/**
	 * The currency with the given code.
	 *
	 * @param string $code The ISO 4217 code, e.g. `CZK`.
	 *
	 * @throws Domain_Exception If the currency is not supported.
	 */
	public static function from_code( string $code ): self {
		if ( ! array_key_exists( $code, self::MINOR_UNITS ) ) {
			throw new Domain_Exception( 'Unsupported currency.' );
		}

		return new self( $code );
	}

	/**
	 * Czech koruna, the default currency.
	 */
	public static function czk(): self {
		return new self( 'CZK' );
	}

	/**
	 * The ISO 4217 code.
	 */
	public function code(): string {
		return $this->code;
	}

	/**
	 * The number of minor units, e.g. 2 for CZK (haléře).
	 */
	public function minor_units(): int {
		return self::MINOR_UNITS[ $this->code ];
	}

	/**
	 * Whether another currency is the same.
	 *
	 * @param Currency $other The other currency.
	 */
	public function equals( Currency $other ): bool {
		return $other->code === $this->code;
	}
}
