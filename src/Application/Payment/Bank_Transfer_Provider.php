<?php
/**
 * Contains the Bank_Transfer_Provider class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Payment;

use SkautDance\Events\Application\Order\Placed_Order;
use SkautDance\Events\Domain\Payment\Spd_Payment;

/**
 * Bank transfer to the site's account with QR Platba (ADR-0026).
 */
final class Bank_Transfer_Provider implements Payment_Provider {

	/**
	 * Constructs the provider.
	 *
	 * @param Payee_Settings $settings The site's account.
	 */
	public function __construct( private readonly Payee_Settings $settings ) {}

	/**
	 * How to pay the order, or null when no account is configured.
	 *
	 * @param Placed_Order $order      The order.
	 * @param string       $event_name The event, for the payment message.
	 */
	public function instructions( Placed_Order $order, string $event_name ): ?Payment_Instructions {
		$account = $this->settings->account();

		if ( null === $account ) {
			return null;
		}

		$due_at  = $order->due_at->setTimezone( $this->settings->timezone() );
		$message = $event_name . ' ' . $order->variable_symbol;

		return new Payment_Instructions(
			(string) $account,
			$account->iban(),
			$this->settings->holder(),
			$order->total,
			$order->variable_symbol,
			$due_at,
			$message,
			Spd_Payment::build( $account, $order->total, $order->variable_symbol, $due_at, $message )
		);
	}
}
