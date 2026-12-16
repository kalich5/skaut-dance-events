<?php
/**
 * Contains the Payment_Actions class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use DateTimeImmutable;
use DateTimeZone;
use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Application\Payment\Invalid_Payment_Action;
use SkautDance\Events\Application\Payment\Invalid_Statement;
use SkautDance\Events\Application\Payment\Parsed_Statement;
use SkautDance\Events\Application\Payment\Payment_Matcher;
use SkautDance\Events\Application\Payment\Statement_Mapping;
use SkautDance\Events\Application\Payment\Statement_Parser;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Payment\Bank_Payment;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Payment_Repository;

/**
 * Handles the bank statement import on `admin-post.php` (ADR-0028): upload → preview kept per user → confirm, and
 * the saved column mapping. Capability and nonce first, then redirect (PRG).
 */
final class Payment_Actions {

	public const UPLOAD  = 'skaut_dance_events_upload_statement';
	public const CONFIRM = 'skaut_dance_events_import_statement';
	public const MAPPING = 'skaut_dance_events_save_import_mapping';
	public const MATCH   = 'skaut_dance_events_match_payments';
	public const REVIEW  = 'skaut_dance_events_review_payment';

	/**
	 * The saved column mapping of the generic import.
	 */
	public const MAPPING_OPTION = 'skaut_dance_events_import_mapping';

	/**
	 * Prefix of the per-user transient with the parsed statement waiting for confirmation.
	 */
	public const PREVIEW_TRANSIENT = 'skaut_dance_events_statement_';

	/**
	 * The largest accepted statement file.
	 */
	public const MAX_BYTES = 2097152;

	/**
	 * Constructs the handlers.
	 *
	 * @param Statement_Parser        $parser   The CSV parser.
	 * @param Wpdb_Payment_Repository $payments The payments of the current site.
	 * @param Clock                   $clock    The clock.
	 * @param Payment_Matcher         $matcher  Applies payments to orders.
	 */
	public function __construct(
		private readonly Statement_Parser $parser,
		private readonly Wpdb_Payment_Repository $payments,
		private readonly Clock $clock,
		private readonly Payment_Matcher $matcher
	) {}

	/**
	 * The saved mapping of the generic import.
	 */
	public static function saved_mapping(): Statement_Mapping {
		$saved = get_option( self::MAPPING_OPTION, array() );

		return Statement_Mapping::from_array( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * The statement waiting for confirmation by the current user, if any.
	 *
	 * @return array{file: string, format: string, rows: int, skipped: int, errors: list<array{row: int, field: string}>, new: int, duplicate: int, payments: list<array{0: string|null, 1: string, 2: int, 3: string, 4: string, 5: string, 6: string}>}|null
	 */
	public static function preview(): ?array {
		$preview = get_transient( self::PREVIEW_TRANSIENT . get_current_user_id() );

		/**
		 * The stored preview, written by upload().
		 *
		 * @var array{file: string, format: string, rows: int, skipped: int, errors: list<array{row: int, field: string}>, new: int, duplicate: int, payments: list<array{0: string|null, 1: string, 2: int, 3: string, 4: string, 5: string, 6: string}>}|null
		 */
		return is_array( $preview ) ? $preview : null;
	}

	/**
	 * Handles the upload form (`admin_post_*`).
	 */
	public function handle_upload(): void {
		$input = $this->request();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in upload(); each field is validated below.
		$file = isset( $_FILES['statement'] ) && is_array( $_FILES['statement'] ) ? $_FILES['statement'] : array();
		$path = is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';

		$this->redirect(
			$this->upload(
				$input,
				array(
					'name'  => is_string( $file['name'] ?? null ) ? sanitize_file_name( $file['name'] ) : '',
					'path'  => '' !== $path && is_uploaded_file( $path ) ? $path : '',
					'size'  => is_int( $file['size'] ?? null ) ? $file['size'] : 0,
					'error' => is_int( $file['error'] ?? null ) ? $file['error'] : UPLOAD_ERR_NO_FILE,
				)
			)
		);
	}

	/**
	 * Handles the confirmation (`admin_post_*`).
	 */
	public function handle_confirm(): void {
		$this->redirect( $this->confirm( $this->request() ) );
	}

	/**
	 * Handles the mapping form (`admin_post_*`).
	 */
	public function handle_mapping(): void {
		$this->redirect( $this->save_mapping( $this->request() ) );
	}

	/**
	 * Handles the match button (`admin_post_*`).
	 */
	public function handle_match(): void {
		$this->redirect( $this->match( $this->request() ) );
	}

	/**
	 * Handles the review form (`admin_post_*`).
	 */
	public function handle_review(): void {
		$this->redirect( $this->review( $this->request() ) );
	}

	/**
	 * Parses an uploaded statement and keeps it for the preview.
	 *
	 * @param array<mixed>                                             $input The request.
	 * @param array{name: string, path: string, size: int, error: int} $file  The uploaded file.
	 *
	 * @return string The URL to redirect to.
	 */
	public function upload( array $input, array $file ): string {
		$this->authorize( self::UPLOAD, $input );
		$error = self::file_error( $file );

		if ( null !== $error ) {
			return Payments_Screen::url( array( 'error' => $error ) );
		}

		$format  = 'mapped' === $this->string( $input, 'format' ) ? 'mapped' : 'fio';
		$mapping = 'mapped' === $format ? self::saved_mapping() : Statement_Mapping::fio();

		if ( ! $mapping->is_complete() ) {
			return Payments_Screen::url( array( 'error' => 'mapping' ) );
		}

		$content = file_get_contents( $file['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local uploaded file.

		if ( false === $content ) {
			return Payments_Screen::url( array( 'error' => 'upload' ) );
		}

		try {
			$statement = $this->parser->parse( $content, $mapping );
		} catch ( Invalid_Statement $exception ) {
			return Payments_Screen::url( array( 'error' => $exception->error_code ) );
		}

		$fingerprints = array_map( static fn ( Bank_Payment $payment ): string => $payment->fingerprint(), $statement->payments );
		$new          = count( array_diff( array_unique( $fingerprints ), $this->payments->existing( $fingerprints ) ) );

		set_transient(
			self::PREVIEW_TRANSIENT . get_current_user_id(),
			array(
				'file'      => $file['name'],
				'format'    => $format,
				'rows'      => $statement->rows,
				'skipped'   => $statement->skipped,
				'errors'    => $statement->errors,
				'new'       => $new,
				'duplicate' => count( $fingerprints ) - $new,
				'payments'  => array_map(
					static fn ( Bank_Payment $payment ): array => array(
						$payment->transaction_id,
						$payment->booked_on->format( 'Y-m-d' ),
						$payment->amount->minor_amount(),
						$payment->amount->currency()->code(),
						$payment->variable_symbol,
						$payment->counter_account,
						$payment->message,
					),
					$statement->payments
				),
			),
			30 * MINUTE_IN_SECONDS
		);

		return Payments_Screen::url( array( 'action' => 'preview' ) );
	}

	/**
	 * Imports the previewed statement.
	 *
	 * @param array<mixed> $input The request.
	 *
	 * @return string The URL to redirect to.
	 */
	public function confirm( array $input ): string {
		$this->authorize( self::CONFIRM, $input );
		$preview = self::preview();

		if ( null === $preview ) {
			return Payments_Screen::url( array( 'error' => 'expired' ) );
		}

		delete_transient( self::PREVIEW_TRANSIENT . get_current_user_id() );
		$statement = new Parsed_Statement(
			$preview['rows'],
			array_map(
				static fn ( array $row ): Bank_Payment => new Bank_Payment( $row[0], new DateTimeImmutable( $row[1], new DateTimeZone( 'UTC' ) ), new Money( $row[2], Currency::from_code( $row[3] ) ), $row[4], $row[5], $row[6] ),
				$preview['payments']
			),
			$preview['skipped'],
			$preview['errors']
		);
		$result    = $this->payments->import( $preview['file'], $preview['format'], get_current_user_id(), $statement, $this->clock->now() );

		return Payments_Screen::url(
			array(
				'message'   => 'imported',
				'imported'  => $result['imported'],
				'duplicate' => $result['duplicate'],
				'paid'      => $this->matcher->match_pending(),
			)
		);
	}

	/**
	 * Tries the payments without an order again.
	 *
	 * @param array<mixed> $input The request.
	 *
	 * @return string The URL to redirect to.
	 */
	public function match( array $input ): string {
		$this->authorize( self::MATCH, $input );

		return Payments_Screen::url(
			array(
				'message' => 'matched',
				'paid'    => $this->matcher->match_pending(),
			)
		);
	}

	/**
	 * Pays, links or resolves a flagged payment.
	 *
	 * @param array<mixed> $input The request.
	 *
	 * @return string The URL to redirect to.
	 */
	public function review( array $input ): string {
		$this->authorize( self::REVIEW, $input );
		$id     = absint( $this->string( $input, 'payment' ) );
		$symbol = sanitize_text_field( $this->string( $input, 'variable_symbol' ) );
		$note   = mb_substr( sanitize_textarea_field( $this->string( $input, 'note' ) ), 0, 500 );
		$user   = get_current_user_id();

		try {
			match ( $this->string( $input, 'decision' ) ) {
				'pay'     => $this->matcher->pay( $id, $symbol, $user, $note ),
				'link'    => $this->matcher->link( $id, $symbol, $user, $note ),
				'reopen'  => $this->matcher->reopen( $id, $user, $note ),
				default   => $this->matcher->resolve( $id, $user, $note ),
			};
		} catch ( Invalid_Payment_Action $exception ) {
			return Payments_Screen::url(
				array(
					'action'  => 'review',
					'payment' => $id,
					'error'   => $exception->error_code,
				)
			);
		} catch ( Concurrent_Modification ) {
			return Payments_Screen::url( array( 'error' => 'conflict' ) );
		} catch ( Not_Found ) {
			return Payments_Screen::url( array( 'error' => 'not_found' ) );
		}

		return Payments_Screen::url( array( 'message' => 'reviewed' ) );
	}

	/**
	 * Saves the column mapping of the generic import.
	 *
	 * @param array<mixed> $input The request.
	 *
	 * @return string The URL to redirect to.
	 */
	public function save_mapping( array $input ): string {
		$this->authorize( self::MAPPING, $input );
		$values = is_array( $input['mapping'] ?? null ) ? $input['mapping'] : array();

		update_option( self::MAPPING_OPTION, Statement_Mapping::from_array( array_map( static fn ( mixed $value ): string => is_string( $value ) ? sanitize_text_field( $value ) : '', $values ) )->columns, false );

		return Payments_Screen::url( array( 'message' => 'mapping_saved' ) );
	}

	/**
	 * Why an uploaded file cannot be read, or null.
	 *
	 * @param array{name: string, path: string, size: int, error: int} $file The uploaded file.
	 */
	private static function file_error( array $file ): ?string {
		if ( UPLOAD_ERR_OK !== $file['error'] || '' === $file['path'] ) {
			return UPLOAD_ERR_INI_SIZE === $file['error'] || UPLOAD_ERR_FORM_SIZE === $file['error'] ? 'too_large' : 'upload';
		}

		if ( $file['size'] > self::MAX_BYTES || filesize( $file['path'] ) > self::MAX_BYTES ) {
			return 'too_large';
		}

		return in_array( strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ), array( 'csv', 'txt' ), true ) ? null : 'invalid_file';
	}

	/**
	 * Stops unless the user may manage payments and the nonce is valid.
	 *
	 * @param string       $action The request action.
	 * @param array<mixed> $input  The request.
	 */
	private function authorize( string $action, array $input ): void {
		if ( ! current_user_can( Capability::Manage_Payments->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage payments.', 'skaut-dance-events' ), 403 );
		}

		if ( false === wp_verify_nonce( $this->string( $input, '_wpnonce' ), $action ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please go back and try again.', 'skaut-dance-events' ), 403 );
		}
	}

	/**
	 * A string field of the request.
	 *
	 * @param array<mixed> $input The request.
	 * @param string       $field The field.
	 */
	private function string( array $input, string $field ): string {
		return is_string( $input[ $field ] ?? null ) ? $input[ $field ] : '';
	}

	/**
	 * The posted form; changes never come from a GET link (ADR-0038).
	 *
	 * @return array<mixed>
	 */
	private function request(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize() before any change.
		return wp_unslash( $_POST );
	}

	/**
	 * Redirects and stops.
	 *
	 * @param string $url The URL.
	 */
	private function redirect( string $url ): never {
		wp_safe_redirect( $url );
		exit;
	}
}
