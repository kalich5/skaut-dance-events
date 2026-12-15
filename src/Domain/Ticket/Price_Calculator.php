<?php
/**
 * Contains the Price_Calculator class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Ticket;

use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * Prices selections from the stored ticket types only; the caller never supplies a price (ADR-0003, ADR-0019).
 */
final class Price_Calculator {

	/**
	 * Prices one selection. A whole table costs the type's whole-table price when set, otherwise seats × price.
	 *
	 * @param Ticket_Selection $selection The selection.
	 *
	 * @throws Domain_Exception If the amount overflows.
	 */
	public static function line( Ticket_Selection $selection ): Priced_Line {
		$data        = $selection->type->data;
		$table_price = $selection->whole_table ? $data->table_price : null;

		return new Priced_Line(
			$selection,
			$data->price,
			$table_price ?? $data->price->multiply( $selection->quantity ),
			null !== $table_price
		);
	}

	/**
	 * Prices selections.
	 *
	 * @param non-empty-list<Ticket_Selection> $selections The selections.
	 *
	 * @return array{lines: non-empty-list<Priced_Line>, total: Money}
	 *
	 * @throws Domain_Exception If the currencies differ or the amount overflows.
	 */
	public static function quote( array $selections ): array {
		$lines = array_map( self::line( ... ), $selections );
		$total = Money::zero( $lines[0]->total->currency() );

		foreach ( $lines as $line ) {
			$total = $total->add( $line->total );
		}

		return array(
			'lines' => $lines,
			'total' => $total,
		);
	}

	/**
	 * The price of each ticket of a line: the unit price, or a whole-table price spread over the seats so the
	 * tickets add up to it exactly (the first tickets take the remainder, e.g. 1000 over 3 = 334, 333, 333).
	 *
	 * @param Priced_Line $line The line.
	 *
	 * @return list<Money>
	 */
	public static function per_ticket( Priced_Line $line ): array {
		$count = max( 1, $line->selection->quantity );

		if ( ! $line->table_price_used ) {
			return array_fill( 0, $count, $line->unit_price );
		}

		$amount = $line->total->minor_amount();
		$base   = intdiv( $amount, $count );
		$extra  = $amount - $base * $count;
		$prices = array();

		for ( $i = 0; $i < $count; $i++ ) {
			$prices[] = new Money( $base + ( $i < $extra ? 1 : 0 ), $line->total->currency() );
		}

		return $prices;
	}

	/**
	 * The sum of priced lines.
	 *
	 * @param non-empty-list<Priced_Line> $lines The lines.
	 *
	 * @throws Domain_Exception If the currencies differ or the amount overflows.
	 */
	public static function total( array $lines ): Money {
		$total = Money::zero( $lines[0]->total->currency() );

		foreach ( $lines as $line ) {
			$total = $total->add( $line->total );
		}

		return $total;
	}
}
