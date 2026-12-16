<?php
/**
 * Contains the Email_Sender class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\WordPress;

use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Email\Email_Type;
use SkautDance\Events\Application\Email\Queued_Email;
use SkautDance\Events\Application\Payment\Payment_Instructions;
use SkautDance\Events\Application\Payment\Payment_Provider;
use SkautDance\Events\Hooks;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Email_Queue;
use WP_Error;

/**
 * Sends the queued customer emails through `wp_mail`: at the end of the request that queued them and every
 * five minutes, with retries (ADR-0027).
 */
final class Email_Sender {

	public const HOOK = 'skaut_dance_events_email_queue';

	public const BATCH = 20;

	private const QR_CID = 'sde-qr';


	/**
	 * Constructs the sender.
	 *
	 * @param Wpdb_Email_Queue $queue     The queue.
	 * @param Payment_Provider $payments  The payment instructions.
	 * @param Email_Templates  $templates The templates and sender.
	 * @param Clock            $clock     The clock.
	 * @param Order_Pdfs|null  $pdfs   The order PDFs, attached to the paid email (ADR-0047); none without.
	 */
	public function __construct(
		private readonly Wpdb_Email_Queue $queue,
		private readonly Payment_Provider $payments,
		private readonly Email_Templates $templates,
		private readonly Clock $clock,
		private readonly ?Order_Pdfs $pdfs = null
	) {}

	/**
	 * Hooks the schedule, the job and sending at the end of a request that queued an email.
	 *
	 * @param Hooks $hooks The hook registrar.
	 */
	public function register( Hooks $hooks ): void {
		$hooks->add_action( 'init', array( $this, 'schedule' ) );
		$hooks->add_action( self::HOOK, array( $this, 'run' ) );
		$hooks->add_action( 'shutdown', array( $this, 'flush' ) );
	}

	/**
	 * Schedules the job on the current site unless it is (`init`).
	 */
	public function schedule(): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time(), Reservation_Cleanup::SCHEDULE, self::HOOK );
		}
	}

	/**
	 * Sends what this request queued (`shutdown`).
	 */
	public function flush(): void {
		if ( $this->queue->has_queued() ) {
			$this->send_due();
		}
	}

	/**
	 * Queues the payment reminders and sends the due emails (cron).
	 */
	public function run(): void {
		$now = $this->clock->now();

		$this->queue->queue_reminders( $now, $now->modify( '+1 day' ) );
		$this->send_due();
	}

	/**
	 * Removes the job from the current site (deactivation, uninstall).
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Sends one batch of due emails.
	 *
	 * @return int The number of emails sent.
	 */
	public function send_due(): int {
		$now  = $this->clock->now();
		$sent = 0;

		foreach ( $this->queue->due( $now, self::BATCH ) as $email ) {
			if ( ! $email->is_current() ) {
				$this->queue->finish( $email->id, $now, 'skipped' );
				continue;
			}

			$error = $this->send( $email );

			if ( null === $error ) {
				$this->queue->finish( $email->id, $now );
				++$sent;
			} else {
				$this->queue->fail( $email, $email->retry_at( $now ), $error );
			}
		}

		return $sent;
	}

	/**
	 * Renders and sends one email.
	 *
	 * @param Queued_Email $email The email.
	 *
	 * @return string|null An error without personal data, or null when sent.
	 */
	private function send( Queued_Email $email ): ?string {
		$payment = $email->type->has_payment() ? $this->payments->instructions( $email->order, $email->event ) : null;
		$qr      = null === $payment ? null : Qr_Code::png( $payment->spd );
		$values  = $this->values( $email );
		$body    = $this->templates->body( $email->type );
		$subject = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( Email_Templates::fill( $this->templates->subject( $email->type ), $values ) ) ) );
		$text    = wp_strip_all_tags( Email_Templates::fill( $body, $values + array( '{payment_details}' => self::payment_text( $email, $payment ) ) ) );
		$pdf     = Email_Type::Paid === $email->type && null !== $this->pdfs ? $this->pdfs->pdf( $email->order->id ) : null;
		$html    = self::html( $body, $values, self::payment_html( $email, $payment, null !== $qr ) );

		if ( null !== $pdf ) {
			$note  = __( 'Your tickets are attached as a PDF. Show its QR code at the entrance; it admits the whole order.', 'skaut-dance-events' );
			$html  = str_replace( '</body>', '<p>' . esc_html( $note ) . '</p></body>', $html );
			$text .= "\n\n" . $note;
		}

		$error = null;

		$prepare = static function ( $mailer ) use ( $text, $qr, $pdf ): void {
			$mailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer API.

			if ( null !== $qr ) {
				$mailer->addStringEmbeddedImage( $qr, self::QR_CID, 'qr-platba.png', 'base64', 'image/png' );
			}

			if ( null !== $pdf ) {
				$mailer->addStringAttachment( $pdf['bytes'], $pdf['name'], 'base64', 'application/pdf' );
			}
		};
		$failed  = static function ( WP_Error $wp_error ) use ( &$error ): void {
			// Keep the reason, never an address or the content.
			$error = (string) preg_replace( '/\S+@\S+/', '…', $wp_error->get_error_message() );
		};

		add_action( 'phpmailer_init', $prepare );
		add_action( 'wp_mail_failed', $failed );

		$sent = wp_mail(
			$email->email,
			$subject,
			$html,
			array(
				'Content-Type: text/html; charset=UTF-8',
				sprintf( 'From: %s <%s>', str_replace( array( '"', '<', '>', "\r", "\n" ), '', $this->templates->sender_name() ), $this->templates->sender_email() ),
			)
		);

		remove_action( 'phpmailer_init', $prepare );
		remove_action( 'wp_mail_failed', $failed );

		return $sent ? null : ( $error ?? 'wp_mail failed' );
	}

	/**
	 * The plain values of the placeholders.
	 *
	 * @param Queued_Email $email The email.
	 *
	 * @return array<string, string>
	 */
	private function values( Queued_Email $email ): array {
		return array(
			'{first_name}'      => $email->first_name,
			'{last_name}'       => $email->last_name,
			'{event}'           => $email->event,
			'{variable_symbol}' => (string) $email->order->variable_symbol,
			'{amount}'          => Money_Formatter::format( $email->order->total ),
			'{due_date}'        => self::date( $email ),
			'{site}'            => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'{order_link}'      => Order_Link::url( $email->order->id, (string) $email->order->variable_symbol ),
		);
	}

	/**
	 * The HTML body: the admin's text filtered as post content, paragraphs added and its own URLs linked; then the
	 * values, escaped. Only the order link becomes a link: customer text never does (ADR-0038).
	 *
	 * @param string                $body    The body with placeholders.
	 * @param array<string, string> $values  The plain values.
	 * @param string                $payment The payment details HTML.
	 */
	private static function html( string $body, array $values, string $payment ): string {
		$link = $values['{order_link}'] ?? '';
		$text = str_replace( '"{order_link}"', '"' . esc_url( $link ) . '"', make_clickable( wpautop( wp_kses_post( $body ) ) ) );
		$html = Email_Templates::fill( $text, array( '{order_link}' => sprintf( '<a href="%1$s">%2$s</a>', esc_url( $link ), esc_html( $link ) ) ) + array_map( 'esc_html', $values ) );

		return '<!DOCTYPE html><html><body>' . str_replace( array( '<p>{payment_details}</p>', '{payment_details}' ), $payment, $html ) . '</body></html>';
	}

	/**
	 * The payment details as HTML, with the embedded QR when there is one.
	 *
	 * @param Queued_Email              $email   The email.
	 * @param Payment_Instructions|null $payment The instructions.
	 * @param bool                      $qr      Whether the QR is attached.
	 */
	private static function payment_html( Queued_Email $email, ?Payment_Instructions $payment, bool $qr ): string {
		$rows = '';

		foreach ( self::payment_rows( $email, $payment ) as $label => $value ) {
			$rows .= '<tr><th align="left" style="padding:2px 12px 2px 0">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}

		return '<table role="presentation">' . $rows . '</table>'
			. ( $qr ? '<p><img src="cid:' . self::QR_CID . '" width="200" height="200" alt="' . esc_attr__( 'QR Platba code with the payment details', 'skaut-dance-events' ) . '"></p>' : '' );
	}

	/**
	 * The payment details as plain text.
	 *
	 * @param Queued_Email              $email   The email.
	 * @param Payment_Instructions|null $payment The instructions.
	 */
	private static function payment_text( Queued_Email $email, ?Payment_Instructions $payment ): string {
		$lines = array();

		foreach ( self::payment_rows( $email, $payment ) as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}

		return implode( "\n", $lines );
	}

	/**
	 * The payment details by label; without an account only amount, variable symbol and due date.
	 *
	 * @param Queued_Email              $email   The email.
	 * @param Payment_Instructions|null $payment The instructions.
	 *
	 * @return array<string, string>
	 */
	private static function payment_rows( Queued_Email $email, ?Payment_Instructions $payment ): array {
		$rows = array();

		if ( null !== $payment ) {
			$rows[ __( 'Account', 'skaut-dance-events' ) ] = $payment->account;
			$rows[ __( 'IBAN', 'skaut-dance-events' ) ]    = $payment->iban;

			if ( '' !== $payment->holder ) {
				$rows[ __( 'Account holder', 'skaut-dance-events' ) ] = $payment->holder;
			}
		}

		$rows[ __( 'Amount', 'skaut-dance-events' ) ]          = Money_Formatter::format( $email->order->total );
		$rows[ __( 'Variable symbol', 'skaut-dance-events' ) ] = (string) $email->order->variable_symbol;
		$rows[ __( 'Due date', 'skaut-dance-events' ) ]        = self::date( $email );

		if ( null !== $payment ) {
			$rows[ __( 'Message', 'skaut-dance-events' ) ] = $payment->message;
		}

		return $rows;
	}

	/**
	 * The due date in the site's date format and timezone.
	 *
	 * @param Queued_Email $email The email.
	 */
	private static function date( Queued_Email $email ): string {
		return (string) wp_date( (string) get_option( 'date_format' ), $email->order->due_at->getTimestamp() );
	}
}
