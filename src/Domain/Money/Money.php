<?php
/**
 * Contains the Money class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Money;

use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * A non-negative amount of money in integer minor units (ADR-0012). Never a float.
 */
final class Money {

	/**
	 * Constructs the amount.
	 *
	 * @param int      $minor_amount The amount in minor units, e.g. haléře.
	 * @param Currency $currency     The currency.
	 *
	 * @throws Domain_Exception If the amount is negative.
	 */
	public function __construct( private readonly int $minor_amount, private readonly Currency $currency ) {
		if ( $minor_amount < 0 ) {
			throw new Domain_Exception( 'An amount of money cannot be negative.' );
		}
	}

	/**
	 * Zero in a currency.
	 *
	 * @param Currency $currency The currency.
	 */
	public static function zero( Currency $currency ): self {
		return new self( 0, $currency );
	}

	/**
	 * Parses a decimal amount such as `350`, `350,5` or `2 500.00` without floating point.
	 *
	 * @param string   $value    The amount in major units, with `.` or `,` and at most the currency's minor digits.
	 * @param Currency $currency The currency.
	 *
	 * @throws Domain_Exception If the value is not a non-negative amount or is too large.
	 */
	public static function from_decimal( string $value, Currency $currency ): self {
		$digits = $currency->minor_units();
		$value  = (string) preg_replace( '/[\s\x{00A0}\x{202F}]+/u', '', $value );

		if ( 1 !== preg_match( '/^(\d{1,12})(?:[.,](\d{1,' . $digits . '}))?$/', $value, $matches ) ) {
			throw new Domain_Exception( 'Not a valid amount of money.' );
		}

		$minor = str_pad( $matches[2] ?? '', $digits, '0' );

		return new self( (int) ( $matches[1] . $minor ), $currency );
	}

	/**
	 * The amount as a decimal string with a dot, e.g. `2500.00`.
	 */
	public function to_decimal(): string {
		$digits = $this->currency->minor_units();
		$factor = 10 ** $digits;

		return intdiv( $this->minor_amount, $factor ) . ( 0 === $digits ? '' : '.' . str_pad( (string) ( $this->minor_amount % $factor ), $digits, '0', STR_PAD_LEFT ) );
	}

	/**
	 * The amount in minor units.
	 */
	public function minor_amount(): int {
		return $this->minor_amount;
	}

	/**
	 * The currency.
	 */
	public function currency(): Currency {
		return $this->currency;
	}

	/**
	 * The sum of two amounts.
	 *
	 * @param Money $other The amount to add.
	 *
	 * @throws Domain_Exception If the currencies differ or the sum overflows.
	 */
	public function add( Money $other ): self {
		$this->assert_same_currency( $other );

		if ( $this->minor_amount > PHP_INT_MAX - $other->minor_amount ) {
			throw new Domain_Exception( 'The amount of money is too large.' );
		}

		return new self( $this->minor_amount + $other->minor_amount, $this->currency );
	}

	/**
	 * The difference of two amounts.
	 *
	 * @param Money $other The amount to subtract.
	 *
	 * @throws Domain_Exception If the currencies differ or the result would be negative.
	 */
	public function subtract( Money $other ): self {
		$this->assert_same_currency( $other );

		return new self( $this->minor_amount - $other->minor_amount, $this->currency );
	}

	/**
	 * The amount multiplied by a quantity, e.g. a unit price times the number of tickets.
	 *
	 * @param int $quantity The quantity.
	 *
	 * @throws Domain_Exception If the quantity is negative or the product overflows.
	 */
	public function multiply( int $quantity ): self {
		if ( $quantity < 0 ) {
			throw new Domain_Exception( 'A quantity cannot be negative.' );
		}

		if ( 0 !== $quantity && $this->minor_amount > intdiv( PHP_INT_MAX, $quantity ) ) {
			throw new Domain_Exception( 'The amount of money is too large.' );
		}

		return new self( $this->minor_amount * $quantity, $this->currency );
	}

	/**
	 * Compares two amounts.
	 *
	 * @param Money $other The other amount.
	 *
	 * @return int -1, 0 or 1 when this amount is smaller, equal or larger.
	 *
	 * @throws Domain_Exception If the currencies differ.
	 */
	public function compare( Money $other ): int {
		$this->assert_same_currency( $other );

		return $this->minor_amount <=> $other->minor_amount;
	}

	/**
	 * Whether another amount has the same value and currency.
	 *
	 * @param Money $other The other amount.
	 */
	public function equals( Money $other ): bool {
		return $this->currency->equals( $other->currency ) && $this->minor_amount === $other->minor_amount;
	}

	/**
	 * Whether the amount is zero.
	 */
	public function is_zero(): bool {
		return 0 === $this->minor_amount;
	}

	/**
	 * Rejects arithmetic across currencies.
	 *
	 * @param Money $other The other amount.
	 *
	 * @throws Domain_Exception If the currencies differ.
	 */
	private function assert_same_currency( Money $other ): void {
		if ( ! $this->currency->equals( $other->currency ) ) {
			throw new Domain_Exception( 'Amounts in different currencies cannot be combined.' );
		}
	}
}
