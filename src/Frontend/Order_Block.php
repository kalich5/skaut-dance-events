<?php
/**
 * Contains the Order_Block class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Frontend;

use DateTimeImmutable;
use DateTimeZone;
use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Order\Order_Token;
use SkautDance\Events\Application\Order\Placed_Order;
use SkautDance\Events\Application\Payment\Payment_Provider;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Domain\Payment\Variable_Symbol;
use SkautDance\Events\Hooks;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Query;
use SkautDance\Events\Infrastructure\Rest\Rate_Limiter;
use SkautDance\Events\Infrastructure\WordPress\Money_Formatter;
use SkautDance\Events\Infrastructure\WordPress\Order_Link;
use SkautDance\Events\Infrastructure\WordPress\Order_Pdfs;
use SkautDance\Events\Infrastructure\WordPress\Qr_Code;
use SkautDance\Events\Infrastructure\WordPress\Ticket_Codes;

/**
 * The guest order block (ADR-0031): shows one order to whoever has its signed link, read-only.
 */
final class Order_Block {

	public const EDITOR_HANDLE = 'skaut-dance-events-order-editor';

	/**
	 * The rate-limited action of wrong tokens.
	 */
	private const LIMIT_ACTION = 'order_page';

	/**
	 * The query parameter that downloads the order's PDF (ADR-0047).
	 */
	public const PDF_PARAM = 'sde_pdf';

	/**
	 * Constructs the block.
	 *
	 * @param string           $plugin_file The main plugin file.
	 * @param Wpdb_Order_Query $orders      The orders of the current site.
	 * @param Payment_Provider $payments    The payment instructions.
	 * @param Rate_Limiter     $limiter     Limits wrong tokens per client.
	 * @param Clock            $clock       The clock.
	 * @param Order_Pdfs       $pdfs        The order PDFs.
	 */
	public function __construct(
		private readonly string $plugin_file,
		private readonly Wpdb_Order_Query $orders,
		private readonly Payment_Provider $payments,
		private readonly Rate_Limiter $limiter,
		private readonly Clock $clock,
		private readonly Order_Pdfs $pdfs
	) {}

	/**
	 * Registers the hooks.
	 *
	 * @param Hooks $hooks The hook registrar.
	 */
	public function register( Hooks $hooks ): void {
		$hooks->add_action( 'init', array( $this, 'register_block' ) );
		$hooks->add_action( 'template_redirect', array( $this, 'protect' ) );
	}

	/**
	 * Registers the block and its editor script.
	 */
	public function register_block(): void {
		$asset_file = dirname( $this->plugin_file ) . '/build/order-editor.asset.php';
		$src        = plugins_url( 'build/order-editor.js', $this->plugin_file );

		if ( '' !== $src && is_readable( $asset_file ) ) {
			$asset = require $asset_file;
			wp_register_script(
				self::EDITOR_HANDLE,
				$src,
				is_array( $asset ) && is_array( $asset['dependencies'] ?? null ) ? array_values( array_filter( $asset['dependencies'], static fn( mixed $dependency ): bool => is_string( $dependency ) && '' !== $dependency ) ) : array(),
				is_array( $asset ) && is_string( $asset['version'] ?? null ) ? $asset['version'] : null,
				array( 'in_footer' => true )
			);
			wp_set_script_translations( self::EDITOR_HANDLE, 'skaut-dance-events', dirname( $this->plugin_file ) . '/languages' );
		}

		register_block_type( dirname( $this->plugin_file ) . '/blocks/order', array( 'render_callback' => array( $this, 'render' ) ) );
	}

	/**
	 * Keeps the order page out of caches, search engines and referrers (`template_redirect`).
	 */
	public function protect(): void {
		if ( '' === $this->token() ) {
			return;
		}

		nocache_headers();
		header( 'Cache-Control: no-store, private' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A signed read-only link, verified in download().
		if ( ! isset( $_GET[ self::PDF_PARAM ] ) ) {
			return;
		}

		$pdf = $this->download( $this->token() );

		if ( null === $pdf ) {
			return;
		}

		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $pdf['name'] . '"' );
		header( 'Content-Length: ' . strlen( $pdf['bytes'] ) );
		echo $pdf['bytes']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- PDF bytes.
		exit;
	}

	/**
	 * The PDF of the order of a valid link, rate limited like the page; null shows the page instead.
	 *
	 * @param string $token The token.
	 *
	 * @return array{name: string, bytes: string}|null
	 */
	private function download( string $token ): ?array {
		$client = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		if ( $this->limiter->blocked( self::LIMIT_ACTION, $client ) ) {
			return null;
		}

		$order = $this->order( $token );

		if ( null === $order ) {
			$this->limiter->hit( self::LIMIT_ACTION, $client );

			return null;
		}

		return $this->pdfs->pdf( (int) $order['id'] );
	}

	/**
	 * Renders the order of the token in the URL.
	 */
	public function render(): string {
		$wrapper = get_block_wrapper_attributes( array( 'class' => 'sde-order' ) );
		$token   = $this->token();
		$client  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$order   = '' === $token || $this->limiter->blocked( self::LIMIT_ACTION, $client ) ? null : $this->order( $token );

		if ( null === $order ) {
			if ( '' !== $token ) {
				$this->limiter->hit( self::LIMIT_ACTION, $client );
			}

			return Templates::render(
				'unavailable',
				array(
					'wrapper' => $wrapper,
					'message' => '' === $token ? __( 'Open this page from the link in your order email.', 'skaut-dance-events' ) : __( 'This link is not valid or has expired.', 'skaut-dance-events' ),
				)
			);
		}

		$status  = Order_Status::from( (string) $order['status'] );
		$total   = new Money( (int) $order['total_amount'], Currency::from_code( (string) $order['currency'] ) );
		$due_at  = new DateTimeImmutable( (string) $order['due_at'], new DateTimeZone( 'UTC' ) );
		$unpaid  = Order_Status::Pending_Payment === $status || Order_Status::Overdue === $status;
		$payment = $unpaid ? $this->payments->instructions( new Placed_Order( (int) $order['id'], Variable_Symbol::from_string( (string) $order['variable_symbol'] ), $status, $total, $due_at ), (string) $order['event_name'] ) : null;

		return Templates::render(
			'order',
			array(
				'wrapper'         => $wrapper,
				'event'           => (string) $order['event_name'],
				'variable_symbol' => (string) $order['variable_symbol'],
				'status'          => $status->value,
				'status_label'    => self::status_label( $status ),
				'total'           => Money_Formatter::format( $total ),
				'due'             => $unpaid ? (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $due_at->getTimestamp() ) : '',
				'tickets'         => $this->tickets( $order ),
				'entry'           => self::entry( $order, $status ),
				'payment'         => null === $payment ? null : array(
					'account' => $payment->account,
					'iban'    => $payment->iban,
					'holder'  => $payment->holder,
					'message' => $payment->message,
					'qr'      => 'data:image/svg+xml;base64,' . base64_encode( Qr_Code::svg( $payment->spd ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- An inline image.
				),
			)
		);
	}

	/**
	 * The entrance QR code and the PDF link of a paid order (ADR-0047).
	 *
	 * @param array<string, string|null> $order  The order row.
	 * @param Order_Status               $status Its status; nothing before payment.
	 *
	 * @return array{qr: string, pdf: string}|null
	 */
	private static function entry( array $order, Order_Status $status ): ?array {
		return Order_Status::Paid !== $status ? null : array(
			'qr'  => Ticket_Codes::svg_uri( (int) $order['event_id'], (int) $order['id'] ),
			'pdf' => add_query_arg( self::PDF_PARAM, '1' ),
		);
	}

	/**
	 * The tickets of an order for the page.
	 *
	 * @param array<string, string|null> $order The order row.
	 *
	 * @return list<array{name: string, place: string, price: string, attendee: string}>
	 */
	private function tickets( array $order ): array {
		return array_map(
			static fn ( array $item ): array => array(
				'name'     => (string) $item['type_name'],
				'place'    => (string) ( $item['seat_key'] ?? $item['table_id'] ?? '' ),
				'price'    => Money_Formatter::format( new Money( (int) $item['unit_amount'], Currency::from_code( (string) $item['currency'] ) ) ),
				'attendee' => (string) $item['attendee_name'],
			),
			$this->orders->children( 'items', (int) $order['id'] )
		);
	}

	/**
	 * The order of a valid, unexpired token.
	 *
	 * @param string $token The token.
	 *
	 * @return array<string, string|null>|null
	 */
	private function order( string $token ): ?array {
		$id    = Order_Token::order_id( $token );
		$order = $id > 0 ? $this->orders->find( $id ) : null;

		// An anonymized order has nothing left to show (ADR-0039).
		if ( null === $order || null !== ( $order['anonymized_at'] ?? null ) || ! Order_Link::tokens()->verify( $token, get_current_blog_id(), $id, (string) $order['variable_symbol'] ) ) {
			return null;
		}

		$expires = ( new DateTimeImmutable( (string) $order['event_ends_at'], new DateTimeZone( 'UTC' ) ) )->modify( Order_Link::VALID_AFTER_EVENT );

		return $this->clock->now() < $expires ? $order : null;
	}

	/**
	 * The token from the URL.
	 */
	private function token(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A signed read-only link, verified in order().
		return isset( $_GET[ Order_Link::PARAM ] ) && is_string( $_GET[ Order_Link::PARAM ] ) ? sanitize_text_field( wp_unslash( $_GET[ Order_Link::PARAM ] ) ) : '';
	}

	/**
	 * The customer's name of a status.
	 *
	 * @param Order_Status $status The status.
	 */
	private static function status_label( Order_Status $status ): string {
		return match ( $status ) {
			Order_Status::Pending_Payment => __( 'Waiting for payment', 'skaut-dance-events' ),
			Order_Status::Overdue         => __( 'Payment overdue', 'skaut-dance-events' ),
			Order_Status::Paid            => __( 'Paid', 'skaut-dance-events' ),
			Order_Status::Cancelled       => __( 'Cancelled', 'skaut-dance-events' ),
		};
	}
}
