<?php
/**
 * Contains the Privacy_Tools class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Application\Clock;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Anonymizer;

/**
 * The plugin in the WordPress personal data tools and the privacy policy guide (requirement 12, ADR-0039).
 */
final class Privacy_Tools {

	public const ID = 'skaut-dance-events';

	/**
	 * Orders per exporter page.
	 */
	private const PAGE = 50;

	/**
	 * Most orders one erasure handles; a customer with more runs the erasure again.
	 */
	private const ERASE_LIMIT = 500;

	/**
	 * Constructs the tools.
	 *
	 * @param Wpdb_Order_Anonymizer $anonymizer The anonymizer.
	 * @param Clock                 $clock      The clock.
	 */
	public function __construct( private readonly Wpdb_Order_Anonymizer $anonymizer, private readonly Clock $clock ) {}

	/**
	 * Adds the exporter (`wp_privacy_personal_data_exporters`).
	 *
	 * @param array<string, mixed> $exporters The exporters.
	 *
	 * @return array<string, mixed>
	 */
	public function exporters( array $exporters ): array {
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'Skaut Dance Events orders', 'skaut-dance-events' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Adds the eraser (`wp_privacy_personal_data_erasers`).
	 *
	 * @param array<string, mixed> $erasers The erasers.
	 *
	 * @return array<string, mixed>
	 */
	public function erasers( array $erasers ): array {
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'Skaut Dance Events orders', 'skaut-dance-events' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * The personal data of a customer's orders.
	 *
	 * @param string $email The email.
	 * @param int    $page  The page, from 1.
	 *
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public function export( string $email, int $page = 1 ): array {
		$orders = $this->anonymizer->by_email( $email, $page, self::PAGE );
		$data   = array();

		foreach ( $orders as $order ) {
			$data[] = array(
				'group_id'    => self::ID,
				'group_label' => __( 'Event orders', 'skaut-dance-events' ),
				'item_id'     => 'sde-order-' . $order['id'],
				'data'        => array(
					self::pair( __( 'Event', 'skaut-dance-events' ), (string) $order['event'] ),
					self::pair( __( 'Variable symbol', 'skaut-dance-events' ), (string) $order['variable_symbol'] ),
					self::pair( __( 'Status', 'skaut-dance-events' ), Orders_Screen::status_label( (string) $order['status'] ) ),
					self::pair( __( 'Ordered', 'skaut-dance-events' ), (string) $order['created_at'] ),
					self::pair( __( 'Name', 'skaut-dance-events' ), $order['first_name'] . ' ' . $order['last_name'] ),
					self::pair( __( 'Email', 'skaut-dance-events' ), (string) $order['email'] ),
					self::pair( __( 'Phone', 'skaut-dance-events' ), (string) $order['phone'] ),
					self::pair( __( 'Names on the tickets', 'skaut-dance-events' ), implode( ', ', $this->anonymizer->attendees( (int) $order['id'] ) ) ),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $orders ) < self::PAGE,
		);
	}

	/**
	 * Anonymizes a customer's orders; orders with a payment waiting for review are kept and reported.
	 *
	 * @param string $email The email.
	 *
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public function erase( string $email ): array {
		$removed  = false;
		$messages = array();

		foreach ( $this->anonymizer->by_email( $email, 1, self::ERASE_LIMIT ) as $order ) {
			$result = $this->anonymizer->anonymize( (int) $order['id'], get_current_user_id(), $this->clock->now() );

			if ( Wpdb_Order_Anonymizer::DONE === $result ) {
				$removed = true;
			} elseif ( Wpdb_Order_Anonymizer::UNRESOLVED === $result ) {
				/* translators: %s: variable symbol */
				$messages[] = sprintf( __( 'Order %s was kept: a payment of it waits for review. Resolve it and erase again.', 'skaut-dance-events' ), (string) $order['variable_symbol'] );
			}
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => array() !== $messages,
			'messages'       => $messages,
			'done'           => true,
		);
	}

	/**
	 * Suggests the privacy policy text (`admin_init`).
	 */
	public function policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content(
			__( 'Skaut Dance Events', 'skaut-dance-events' ),
			wp_kses_post(
				wpautop(
					__(
						"When you order tickets we store your first and last name, email and phone, the names you give for the tickets, your seats, the amounts and the variable symbol, and the time you agreed to the processing. We use them to handle your order, to send you the order and payment emails and to check tickets at the door. Bank payments we receive are matched to orders by the variable symbol.\n\nOrganisers can anonymize the personal data of an order or of a whole event; the amounts, variable symbols and payments are kept as accounting records. You can ask for a copy or for the erasure of your data through the site's privacy request.\n\nYour selection before ordering is kept in your browser for at most 15 minutes. The link to your order page works until 30 days after the event.",
						'skaut-dance-events'
					)
				)
			)
		);
	}

	/**
	 * One exported value.
	 *
	 * @param string $name  The name.
	 * @param string $value The value.
	 *
	 * @return array{name: string, value: string}
	 */
	private static function pair( string $name, string $value ): array {
		return array(
			'name'  => $name,
			'value' => $value,
		);
	}
}
