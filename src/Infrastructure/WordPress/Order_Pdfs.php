<?php
/**
 * Contains the Order_Pdfs class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\WordPress;

use DateTimeImmutable;
use DateTimeZone;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Infrastructure\Pdf\Order_Pdf;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Query;

/**
 * The PDF of a paid order on the current site (ADR-0047), for the email and the order page.
 */
final class Order_Pdfs {

	/**
	 * Constructs the builder.
	 *
	 * @param Wpdb_Order_Query $orders The orders.
	 */
	public function __construct( private readonly Wpdb_Order_Query $orders ) {}

	/**
	 * The file name and bytes of a paid order's PDF, or null for an unknown, unpaid or anonymized order.
	 *
	 * @param int $order_id The order.
	 *
	 * @return array{name: string, bytes: string}|null
	 */
	public function pdf( int $order_id ): ?array {
		$order = $this->orders->find( $order_id );

		if ( null === $order || Order_Status::Paid->value !== $order['status'] || null !== ( $order['anonymized_at'] ?? null ) ) {
			return null;
		}

		$items   = $this->orders->children( 'items', $order_id );
		$total   = new Money( (int) $order['total_amount'], Currency::from_code( (string) $order['currency'] ) );
		$starts  = ( new DateTimeImmutable( (string) $order['event_starts_at'], new DateTimeZone( 'UTC' ) ) )->getTimestamp();
		$when    = (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $starts );
		$tickets = array_map(
			static fn ( array $item ): array => array( (string) $item['type_name'], (string) ( $item['seat_key'] ?? $item['table_id'] ?? '' ), (string) $item['attendee_name'] ),
			$items
		);

		return array(
			'name'  => 'tickets-' . $order['variable_symbol'] . '.pdf',
			'bytes' => Order_Pdf::render(
				array(
					'title'   => (string) $order['event_name'],
					'lines'   => array(
						implode( ' · ', array_filter( array( $when, (string) $order['event_venue'] ) ) ),
						/* translators: 1: variable symbol, 2: buyer name */
						sprintf( __( 'Order %1$s · %2$s', 'skaut-dance-events' ), $order['variable_symbol'], $order['first_name'] . ' ' . $order['last_name'] ),
					),
					'code'    => Ticket_Codes::codec()->encode( (int) $order['event_id'], $order_id ),
					'note'    => __( 'Show this QR code at the entrance, on your phone or printed. It admits the whole order.', 'skaut-dance-events' ),
					'headers' => array( __( 'Ticket', 'skaut-dance-events' ), __( 'Place', 'skaut-dance-events' ), __( 'Attendee', 'skaut-dance-events' ) ),
					'tickets' => $tickets,
					/* translators: 1: number of tickets, 2: total price */
					'total'   => sprintf( _n( '%1$d ticket · total %2$s', '%1$d tickets · total %2$s', count( $tickets ), 'skaut-dance-events' ), count( $tickets ), Money_Formatter::format( $total ) ),
				)
			),
		);
	}
}
