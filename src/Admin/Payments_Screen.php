<?php
/**
 * Contains the Payments_Screen class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use DateTimeImmutable;
use DateTimeZone;
use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Payment\Payment_Matcher;
use SkautDance\Events\Application\Payment\Statement_Mapping;
use SkautDance\Events\Application\Payment\Statement_Parser;
use SkautDance\Events\Application\Payment\Stored_Payment;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Payment_Repository;
use SkautDance\Events\Infrastructure\WordPress\Money_Formatter;

/**
 * The Payments screen: statement upload with preview and confirmation, imported payments, column mapping (ADR-0028).
 */
final class Payments_Screen implements Screen {

	public const SLUG = 'skaut-dance-events-payments';

	private const PER_PAGE = 50;

	/**
	 * Constructs the screen.
	 *
	 * @param Wpdb_Payment_Repository $payments The payments of the current site.
	 */
	public function __construct( private readonly Wpdb_Payment_Repository $payments ) {}

	/**
	 * The page slug.
	 *
	 * @return non-falsy-string
	 */
	public function slug(): string {
		return self::SLUG;
	}

	/**
	 * The translated title.
	 */
	public function title(): string {
		return __( 'Payments', 'skaut-dance-events' );
	}

	/**
	 * The capability required to open the screen.
	 */
	public function capability(): Capability {
		return Capability::Manage_Payments;
	}

	/**
	 * A URL of this screen.
	 *
	 * @param array<string, string|int> $args Query arguments.
	 */
	public static function url( array $args ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Renders the screen.
	 */
	public function render(): void {
		if ( ! current_user_can( $this->capability()->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'skaut-dance-events' ), 403 );
		}

		echo '<div class="wrap">';
		printf( '<h1>%s</h1>', esc_html( $this->title() ) );
		$preview = 'preview' === $this->query( 'action' ) ? Payment_Actions::preview() : null;

		if ( null !== $preview ) {
			$this->render_preview( $preview );
		} elseif ( 'review' === $this->query( 'action' ) && null !== $this->payments->find( absint( $this->query( 'payment' ) ) ) ) {
			$this->render_review( absint( $this->query( 'payment' ) ) );
		} else {
			$this->render_notice( in_array( $this->query( 'action' ), array( 'preview', 'review' ), true ) ? ( 'preview' === $this->query( 'action' ) ? 'expired' : 'not_found' ) : $this->query( 'error' ) );
			$this->render_upload();
			$this->render_list();
			$this->render_batches();
			$this->render_mapping();
		}

		echo '</div>';
	}

	/**
	 * Renders the summary of the uploaded statement and the confirmation.
	 *
	 * @param array{file: string, format: string, rows: int, skipped: int, errors: list<array{row: int, field: string}>, new: int, duplicate: int, payments: list<mixed>} $preview The preview.
	 */
	private function render_preview( array $preview ): void {
		printf( '<h2>%s</h2>', esc_html( sprintf( /* translators: %s: file name */ __( 'Import of %s', 'skaut-dance-events' ), $preview['file'] ) ) );
		echo '<table class="widefat striped" style="max-width:30em"><tbody>';

		foreach (
			array(
				__( 'Rows', 'skaut-dance-events' )         => $preview['rows'],
				__( 'New payments', 'skaut-dance-events' ) => $preview['new'],
				__( 'Already imported', 'skaut-dance-events' ) => $preview['duplicate'],
				__( 'Outgoing or zero (skipped)', 'skaut-dance-events' ) => $preview['skipped'],
				__( 'Invalid rows (not imported)', 'skaut-dance-events' ) => count( $preview['errors'] ),
			) as $label => $value
		) {
			printf( '<tr><th scope="row">%s</th><td>%d</td></tr>', esc_html( $label ), absint( $value ) );
		}

		echo '</tbody></table>';

		if ( array() !== $preview['errors'] ) {
			echo '<ul>';

			foreach ( array_slice( $preview['errors'], 0, 50 ) as $error ) {
				/* translators: 1: data row number, 2: field name */
				printf( '<li>%s</li>', esc_html( sprintf( __( 'Row %1$d: invalid %2$s', 'skaut-dance-events' ), $error['row'], self::field_label( $error['field'] ) ) ) );
			}

			echo '</ul>';
		}

		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( Payment_Actions::CONFIRM ) );
		wp_nonce_field( Payment_Actions::CONFIRM );
		echo '<p class="submit">';
		printf( '<button type="submit" class="button button-primary"%s>%s</button> ', 0 === $preview['new'] ? ' disabled' : '', esc_html__( 'Import payments', 'skaut-dance-events' ) );
		printf( '<a class="button" href="%s">%s</a>', esc_url( self::url( array() ) ), esc_html__( 'Cancel', 'skaut-dance-events' ) );
		echo '</p></form>';
	}

	/**
	 * Renders the upload form.
	 */
	private function render_upload(): void {
		printf( '<h2>%s</h2>', esc_html__( 'Import bank statement', 'skaut-dance-events' ) );
		printf( '<form method="post" action="%s" enctype="multipart/form-data">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( Payment_Actions::UPLOAD ) );
		wp_nonce_field( Payment_Actions::UPLOAD );
		echo '<table class="form-table" role="presentation"><tbody>';
		printf(
			'<tr><th scope="row"><label for="sde-statement">%1$s</label></th><td><input type="file" id="sde-statement" name="statement" accept=".csv,.txt,text/csv" required><p class="description">%2$s</p></td></tr>',
			esc_html__( 'CSV file', 'skaut-dance-events' ),
			esc_html(
				sprintf(
					/* translators: 1: maximum file size, 2: maximum number of rows */
					__( 'At most %1$s and %2$d rows. Only incoming payments are imported.', 'skaut-dance-events' ),
					size_format( Payment_Actions::MAX_BYTES ),
					Statement_Parser::MAX_ROWS
				)
			)
		);
		printf(
			'<tr><th scope="row">%1$s</th><td><fieldset><label><input type="radio" name="format" value="fio" checked> %2$s</label><br><label><input type="radio" name="format" value="mapped"> %3$s</label></fieldset></td></tr>',
			esc_html__( 'Format', 'skaut-dance-events' ),
			esc_html__( 'Fio banka', 'skaut-dance-events' ),
			esc_html__( 'Other bank (column mapping below)', 'skaut-dance-events' )
		);
		echo '</tbody></table>';
		submit_button( __( 'Upload and preview', 'skaut-dance-events' ), 'secondary' );
		echo '</form>';
	}

	/**
	 * Renders the imported payments with the review filter and the match button.
	 */
	private function render_list(): void {
		$review = 'needs_review' === $this->query( 'status' );
		$search = $this->search();
		$from   = $this->date( 'from' );
		$to     = $this->date( 'to' );
		$total  = $this->payments->count( $review, $search, $from, $to );
		$page   = max( 1, absint( $this->query( 'paged' ) ) );

		$this->render_filter( $review );
		$this->render_search( $review, $search, $from, $to );

		if ( 0 === $total ) {
			printf( '<p>%s</p>', esc_html__( 'No payments.', 'skaut-dance-events' ) );

			return;
		}

		echo '<table class="widefat striped"><thead><tr>';

		foreach ( array( __( 'Date', 'skaut-dance-events' ), __( 'Amount', 'skaut-dance-events' ), __( 'Variable symbol', 'skaut-dance-events' ), __( 'Counter-account', 'skaut-dance-events' ), __( 'Message', 'skaut-dance-events' ), __( 'Status', 'skaut-dance-events' ), __( 'Order', 'skaut-dance-events' ), '' ) as $heading ) {
			printf( '<th scope="col">%s</th>', esc_html( $heading ) );
		}

		echo '</tr></thead><tbody>';

		foreach ( $this->payments->page( $page, self::PER_PAGE, $review, $search, $from, $to ) as $row ) {
			$open = in_array( $row['status'], array( Stored_Payment::UNMATCHED, Stored_Payment::NEEDS_REVIEW, Stored_Payment::RESOLVED ), true );

			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td><td>%6$s</td><td>%7$s</td><td>%8$s</td></tr>',
				esc_html( (string) wp_date( (string) get_option( 'date_format' ), ( new DateTimeImmutable( $row['booked_on'] . ' 12:00', new DateTimeZone( 'UTC' ) ) )->getTimestamp() ) ),
				esc_html( Money_Formatter::format( new Money( (int) $row['amount_minor'], Currency::from_code( $row['currency'] ) ) ) ),
				esc_html( $row['variable_symbol'] ),
				esc_html( $row['counter_account'] ),
				esc_html( $row['message'] ),
				esc_html( self::status_label( $row['status'], $row['review_reason'] ) . ( null === $row['note'] ? '' : ' – ' . $row['note'] ) ),
				esc_html( null === $row['order_symbol'] ? '' : $row['order_symbol'] . ' (' . self::order_status_label( (string) $row['order_status'] ) . ')' ),
				$open ? sprintf(
					'<a href="%s">%s</a>',
					esc_url(
						self::url(
							array(
								'action'  => 'review',
								'payment' => $row['id'],
							)
						)
					),
					esc_html__( 'Review', 'skaut-dance-events' )
				) : ''
			);
		}

		echo '</tbody></table>';
		$this->render_pages(
			$page,
			$total,
			array_filter(
				array(
					'status' => $review ? 'needs_review' : '',
					's'      => $search,
					'from'   => $from,
					'to'     => $to,
				)
			)
		);
	}

	/**
	 * Renders the search and date filter.
	 *
	 * @param bool   $review Whether only payments that need review are shown.
	 * @param string $search The search text.
	 * @param string $from   The first date.
	 * @param string $to     The last date.
	 */
	private function render_search( bool $review, string $search, string $from, string $to ): void {
		printf( '<form method="get" class="search-form"><input type="hidden" name="page" value="%s">', esc_attr( self::SLUG ) );

		if ( $review ) {
			echo '<input type="hidden" name="status" value="needs_review">';
		}

		printf(
			'<p><label for="sde-payment-search">%1$s</label> <input type="search" id="sde-payment-search" name="s" value="%2$s"> <label for="sde-payment-from">%3$s</label> <input type="date" id="sde-payment-from" name="from" value="%4$s"> <label for="sde-payment-to">%5$s</label> <input type="date" id="sde-payment-to" name="to" value="%6$s"> ',
			esc_html__( 'VS, account or message', 'skaut-dance-events' ),
			esc_attr( $search ),
			esc_html__( 'From', 'skaut-dance-events' ),
			esc_attr( $from ),
			esc_html__( 'To', 'skaut-dance-events' ),
			esc_attr( $to )
		);
		submit_button( __( 'Filter', 'skaut-dance-events' ), 'secondary', '', false );

		if ( current_user_can( Capability::Export_Data->value ) ) {
			printf(
				' <a class="button" href="%s">%s</a>',
				esc_url(
					Export_Actions::url(
						'payments',
						0,
						array_filter(
							array(
								'status' => $review ? 'needs_review' : '',
								's'      => $search,
								'from'   => $from,
								'to'     => $to,
							)
						)
					)
				),
				esc_html__( 'Export CSV', 'skaut-dance-events' )
			);
		}

		echo '</p></form>';
	}

	/**
	 * Renders the latest imports.
	 */
	private function render_batches(): void {
		$batches = $this->payments->batches( 20 );

		if ( array() === $batches ) {
			return;
		}

		printf( '<h2>%s</h2><table class="widefat striped"><thead><tr>', esc_html__( 'Import history', 'skaut-dance-events' ) );

		foreach ( array( __( 'Imported', 'skaut-dance-events' ), __( 'File', 'skaut-dance-events' ), __( 'Format', 'skaut-dance-events' ), __( 'By', 'skaut-dance-events' ), __( 'Rows', 'skaut-dance-events' ), __( 'New', 'skaut-dance-events' ), __( 'Already imported', 'skaut-dance-events' ), __( 'Skipped', 'skaut-dance-events' ), __( 'Invalid', 'skaut-dance-events' ) ) as $heading ) {
			printf( '<th scope="col">%s</th>', esc_html( $heading ) );
		}

		echo '</tr></thead><tbody>';

		foreach ( $batches as $batch ) {
			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$d</td><td>%6$d</td><td>%7$d</td><td>%8$d</td><td>%9$d</td></tr>',
				esc_html( (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), ( new DateTimeImmutable( $batch['created_at'], new DateTimeZone( 'UTC' ) ) )->getTimestamp() ) ),
				esc_html( $batch['file_name'] ),
				esc_html( 'fio' === $batch['format'] ? __( 'Fio banka', 'skaut-dance-events' ) : __( 'Column mapping', 'skaut-dance-events' ) ),
				esc_html( $batch['user'] ?? '–' ),
				absint( $batch['rows_total'] ),
				absint( $batch['rows_imported'] ),
				absint( $batch['rows_duplicate'] ),
				absint( $batch['rows_skipped'] ),
				absint( $batch['rows_invalid'] )
			);
		}

		echo '</tbody></table>';
	}

	/**
	 * Renders the heading, the status filter and the match button.
	 *
	 * @param bool $review Whether only payments that need review are shown.
	 */
	private function render_filter( bool $review ): void {
		printf( '<h2>%s</h2>', esc_html__( 'Imported payments', 'skaut-dance-events' ) );
		printf(
			'<ul class="subsubsub"><li><a href="%1$s"%2$s>%3$s</a> |</li> <li><a href="%4$s"%5$s>%6$s <span class="count">(%7$d)</span></a></li></ul>',
			esc_url( self::url( array() ) ),
			$review ? '' : ' class="current" aria-current="page"',
			esc_html__( 'All', 'skaut-dance-events' ),
			esc_url( self::url( array( 'status' => 'needs_review' ) ) ),
			$review ? ' class="current" aria-current="page"' : '',
			esc_html__( 'Needs review', 'skaut-dance-events' ),
			absint( $this->payments->count( true ) )
		);
		printf( '<form method="post" action="%s" style="clear:both">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( Payment_Actions::MATCH ) );
		wp_nonce_field( Payment_Actions::MATCH );
		submit_button( __( 'Match again', 'skaut-dance-events' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Renders the page links.
	 *
	 * @param int                   $page   The current page.
	 * @param int                   $total  The number of payments.
	 * @param array<string, string> $filter The active filter.
	 */
	private function render_pages( int $page, int $total, array $filter ): void {
		$links = paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%', self::url( $filter ) ),
				'format'  => '',
				'current' => $page,
				'total'   => (int) ceil( $total / self::PER_PAGE ),
			)
		);

		if ( is_string( $links ) ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>';
		}
	}

	/**
	 * Renders the actions for one payment.
	 *
	 * @param int $id The payment.
	 */
	private function render_review( int $id ): void {
		$payment = $this->payments->find( $id );

		if ( null === $payment ) {
			return;
		}

		$this->render_review_error( $this->query( 'error' ) );
		printf(
			'<h2>%s</h2><p>%s</p>',
			esc_html__( 'Review payment', 'skaut-dance-events' ),
			esc_html( Money_Formatter::format( $payment->amount ) . ', VS ' . ( '' === $payment->variable_symbol ? '–' : $payment->variable_symbol ) . ', ' . self::status_label( $payment->status, $payment->reason ) )
		);

		if ( Stored_Payment::RESOLVED === $payment->status ) {
			$this->render_reopen( $payment->id );

			return;
		}

		if ( ! $payment->is_open() ) {
			return;
		}

		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s"><input type="hidden" name="payment" value="%d">', esc_attr( Payment_Actions::REVIEW ), absint( $payment->id ) );
		wp_nonce_field( Payment_Actions::REVIEW );
		echo '<table class="form-table" role="presentation"><tbody>';
		printf(
			'<tr><th scope="row"><label for="sde-review-vs">%1$s</label></th><td><input type="text" id="sde-review-vs" name="variable_symbol" value="%2$s" inputmode="numeric" maxlength="10"><p class="description">%3$s</p></td></tr>',
			esc_html__( 'Order variable symbol', 'skaut-dance-events' ),
			esc_attr( $payment->variable_symbol ),
			esc_html__( 'Needed to pay or link an order.', 'skaut-dance-events' )
		);
		printf(
			'<tr><th scope="row"><label for="sde-review-note">%1$s</label></th><td><textarea id="sde-review-note" name="note" class="large-text" rows="3" maxlength="500"></textarea><p class="description">%2$s</p></td></tr>',
			esc_html__( 'Note', 'skaut-dance-events' ),
			esc_html__( 'Required to resolve, and to pay an order when the amounts differ.', 'skaut-dance-events' )
		);
		echo '</tbody></table><p class="submit">';

		foreach (
			array(
				'pay'     => __( 'Link and mark order paid', 'skaut-dance-events' ),
				'link'    => __( 'Link without changing the order', 'skaut-dance-events' ),
				'resolve' => __( 'Resolve with note', 'skaut-dance-events' ),
			) as $decision => $label
		) {
			printf( '<button type="submit" class="button%1$s" name="decision" value="%2$s">%3$s</button> ', 'pay' === $decision ? ' button-primary' : '', esc_attr( $decision ), esc_html( $label ) );
		}

		printf( '<a class="button-link" href="%s">%s</a></p></form>', esc_url( self::url( array( 'status' => 'needs_review' ) ) ), esc_html__( 'Back', 'skaut-dance-events' ) );
	}

	/**
	 * Renders the form that returns a resolved payment to review.
	 *
	 * @param int $id The payment.
	 */
	private function render_reopen( int $id ): void {
		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s"><input type="hidden" name="payment" value="%d"><input type="hidden" name="decision" value="reopen">', esc_attr( Payment_Actions::REVIEW ), absint( $id ) );
		wp_nonce_field( Payment_Actions::REVIEW );
		printf(
			'<p><label for="sde-reopen-note">%1$s</label><br><textarea id="sde-reopen-note" name="note" class="large-text" rows="3" maxlength="500" required></textarea></p><p class="description">%2$s</p>',
			esc_html__( 'Why does it need review again?', 'skaut-dance-events' ),
			esc_html__( 'The payment goes back to review. Changes already made to orders stay.', 'skaut-dance-events' )
		);
		submit_button( __( 'Return to review', 'skaut-dance-events' ), 'secondary' );
		echo '</form>';
	}

	/**
	 * Renders a review error.
	 *
	 * @param string $error The error code, or empty.
	 */
	private function render_review_error( string $error ): void {
		$text = match ( $error ) {
			''            => '',
			'closed'      => __( 'The payment is already matched or resolved.', 'skaut-dance-events' ),
			'symbol'      => __( 'No order has this variable symbol.', 'skaut-dance-events' ),
			'currency'    => __( 'The payment is in another currency than the order.', 'skaut-dance-events' ),
			'order_state' => __( 'The order cannot be marked paid in its current state.', 'skaut-dance-events' ),
			'note'        => __( 'Enter a note.', 'skaut-dance-events' ),
			'not_resolved' => __( 'Only a resolved payment can be returned to review.', 'skaut-dance-events' ),
			default       => __( 'Choose an action.', 'skaut-dance-events' ),
		};

		if ( '' !== $text ) {
			printf( '<div class="notice notice-error" role="alert"><p>%s</p></div>', esc_html( $text ) );
		}
	}

	/**
	 * The translated status of a payment.
	 *
	 * @param string      $status The status.
	 * @param string|null $reason The review reason.
	 */
	private static function status_label( string $status, ?string $reason ): string {
		if ( Stored_Payment::NEEDS_REVIEW === $status ) {
			return match ( $reason ) {
				Payment_Matcher::UNKNOWN_SYMBOL => __( 'Needs review: unknown variable symbol', 'skaut-dance-events' ),
				Payment_Matcher::WRONG_CURRENCY => __( 'Needs review: wrong currency', 'skaut-dance-events' ),
				Payment_Matcher::LATE           => __( 'Needs review: order cancelled', 'skaut-dance-events' ),
				Payment_Matcher::DUPLICATE      => __( 'Needs review: order already paid', 'skaut-dance-events' ),
				Payment_Matcher::PARTIAL        => __( 'Needs review: partial payment', 'skaut-dance-events' ),
				Payment_Matcher::OVERPAID       => __( 'Needs review: overpayment', 'skaut-dance-events' ),
				Payment_Matcher::REOPENED       => __( 'Needs review: returned by an administrator', 'skaut-dance-events' ),
				default                         => __( 'Needs review', 'skaut-dance-events' ),
			};
		}

		return match ( $status ) {
			Stored_Payment::MATCHED  => __( 'Matched', 'skaut-dance-events' ),
			Stored_Payment::RESOLVED => __( 'Resolved', 'skaut-dance-events' ),
			default                  => __( 'Unmatched', 'skaut-dance-events' ),
		};
	}

	/**
	 * The translated status of an order.
	 *
	 * @param string $status The status.
	 */
	private static function order_status_label( string $status ): string {
		return match ( Order_Status::tryFrom( $status ) ) {
			Order_Status::Pending_Payment => __( 'pending payment', 'skaut-dance-events' ),
			Order_Status::Overdue         => __( 'overdue', 'skaut-dance-events' ),
			Order_Status::Paid            => __( 'paid', 'skaut-dance-events' ),
			Order_Status::Cancelled       => __( 'cancelled', 'skaut-dance-events' ),
			default                       => $status,
		};
	}

	/**
	 * Renders the column mapping of the generic import.
	 */
	private function render_mapping(): void {
		$mapping = Payment_Actions::saved_mapping();

		printf( '<h2>%s</h2>', esc_html__( 'Column mapping for other banks', 'skaut-dance-events' ) );
		printf( '<p>%s</p>', esc_html__( 'Enter the column headers exactly as they appear in your bank\'s CSV. Date and amount are required.', 'skaut-dance-events' ) );
		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( Payment_Actions::MAPPING ) );
		wp_nonce_field( Payment_Actions::MAPPING );
		echo '<table class="form-table" role="presentation"><tbody>';

		foreach ( Statement_Mapping::FIELDS as $field ) {
			printf(
				'<tr><th scope="row"><label for="sde-map-%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="sde-map-%1$s" name="mapping[%1$s]" value="%3$s" placeholder="%4$s"%5$s></td></tr>',
				esc_attr( $field ),
				esc_html( self::field_label( $field ) ),
				esc_attr( $mapping->columns[ $field ] ?? '' ),
				esc_attr( Statement_Mapping::fio()->columns[ $field ] ?? '' ),
				in_array( $field, array( 'date', 'amount' ), true ) ? ' required' : ''
			);
		}

		echo '</tbody></table>';
		submit_button( __( 'Save mapping', 'skaut-dance-events' ), 'secondary' );
		echo '</form>';
	}

	/**
	 * Renders the message or error from the URL.
	 *
	 * @param string $error The error code, or empty.
	 */
	private function render_notice( string $error ): void {
		if ( '' !== $error ) {
			$text = match ( $error ) {
				'too_large'     => __( 'The file is too large.', 'skaut-dance-events' ),
				'invalid_file'  => __( 'Upload a CSV file.', 'skaut-dance-events' ),
				'header'        => __( 'The columns of the statement were not found. Check the format or the column mapping.', 'skaut-dance-events' ),
				'too_many_rows' => __( 'The statement has too many rows. Export a shorter period.', 'skaut-dance-events' ),
				'mapping'       => __( 'Set the column mapping first.', 'skaut-dance-events' ),
				'expired'       => __( 'The preview has expired. Upload the file again.', 'skaut-dance-events' ),
				'conflict'      => __( 'The payment or order was changed meanwhile. Try again.', 'skaut-dance-events' ),
				'not_found'     => __( 'The payment does not exist.', 'skaut-dance-events' ),
				default         => __( 'The file could not be uploaded.', 'skaut-dance-events' ),
			};
			printf( '<div class="notice notice-error" role="alert"><p>%s</p></div>', esc_html( $text ) );

			return;
		}

		$message = $this->query( 'message' );

		if ( 'imported' === $message ) {
			$text = sprintf(
				/* translators: 1: number of imported payments, 2: number of payments that were already imported, 3: number of orders paid */
				__( 'Imported %1$d payments, %2$d were already imported. %3$d orders paid.', 'skaut-dance-events' ),
				absint( $this->query( 'imported' ) ),
				absint( $this->query( 'duplicate' ) ),
				absint( $this->query( 'paid' ) )
			);
		} elseif ( 'matched' === $message ) {
			/* translators: %d: number of orders paid */
			$text = sprintf( __( 'Matching done. %d orders paid.', 'skaut-dance-events' ), absint( $this->query( 'paid' ) ) );
		} elseif ( 'reviewed' === $message ) {
			$text = __( 'Payment updated.', 'skaut-dance-events' );
		} elseif ( 'mapping_saved' === $message ) {
			$text = __( 'Column mapping saved.', 'skaut-dance-events' );
		} else {
			return;
		}

		printf( '<div class="notice notice-success" role="status"><p>%s</p></div>', esc_html( $text ) );
	}

	/**
	 * The translated name of a payment field.
	 *
	 * @param string $field The field.
	 */
	private static function field_label( string $field ): string {
		return match ( $field ) {
			'transaction_id'  => __( 'Transaction ID', 'skaut-dance-events' ),
			'date'            => __( 'Date', 'skaut-dance-events' ),
			'amount'          => __( 'Amount', 'skaut-dance-events' ),
			'currency'        => __( 'Currency', 'skaut-dance-events' ),
			'variable_symbol' => __( 'Variable symbol', 'skaut-dance-events' ),
			'account'         => __( 'Counter-account', 'skaut-dance-events' ),
			'bank_code'       => __( 'Bank code', 'skaut-dance-events' ),
			'message'         => __( 'Message', 'skaut-dance-events' ),
			default           => $field,
		};
	}

	/**
	 * The search text.
	 */
	private function search(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state.
		return isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? mb_substr( trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ), 0, 140 ) : '';
	}

	/**
	 * A date filter value `Y-m-d`, or empty.
	 *
	 * @param string $name The parameter.
	 */
	private function date( string $name ): string {
		$value = $this->query( $name );

		return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
	}

	/**
	 * A sanitized query parameter.
	 *
	 * @param string $name The parameter.
	 */
	private function query( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state; changes go through Payment_Actions with nonces.
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_key( wp_unslash( $_GET[ $name ] ) ) : '';
	}
}
