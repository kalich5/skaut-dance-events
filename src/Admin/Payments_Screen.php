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
use SkautDance\Events\Application\Payment\Statement_Mapping;
use SkautDance\Events\Application\Payment\Statement_Parser;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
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
		} else {
			$this->render_notice( 'preview' === $this->query( 'action' ) ? 'expired' : $this->query( 'error' ) );
			$this->render_upload();
			$this->render_list();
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
	 * Renders the imported payments.
	 */
	private function render_list(): void {
		$total = $this->payments->count();
		$page  = max( 1, absint( $this->query( 'paged' ) ) );

		printf( '<h2>%s</h2>', esc_html__( 'Imported payments', 'skaut-dance-events' ) );

		if ( 0 === $total ) {
			printf( '<p>%s</p>', esc_html__( 'No payments imported yet.', 'skaut-dance-events' ) );

			return;
		}

		echo '<table class="widefat striped"><thead><tr>';

		foreach ( array( __( 'Date', 'skaut-dance-events' ), __( 'Amount', 'skaut-dance-events' ), __( 'Variable symbol', 'skaut-dance-events' ), __( 'Counter-account', 'skaut-dance-events' ), __( 'Message', 'skaut-dance-events' ), __( 'Status', 'skaut-dance-events' ) ) as $heading ) {
			printf( '<th scope="col">%s</th>', esc_html( $heading ) );
		}

		echo '</tr></thead><tbody>';

		foreach ( $this->payments->page( $page, self::PER_PAGE ) as $row ) {
			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td><td>%6$s</td></tr>',
				esc_html( (string) wp_date( (string) get_option( 'date_format' ), ( new DateTimeImmutable( $row['booked_on'] . ' 12:00', new DateTimeZone( 'UTC' ) ) )->getTimestamp() ) ),
				esc_html( Money_Formatter::format( new Money( (int) $row['amount_minor'], Currency::from_code( $row['currency'] ) ) ) ),
				esc_html( $row['variable_symbol'] ),
				esc_html( $row['counter_account'] ),
				esc_html( $row['message'] ),
				esc_html( 'unmatched' === $row['status'] ? __( 'Unmatched', 'skaut-dance-events' ) : $row['status'] )
			);
		}

		echo '</tbody></table>';
		$links = paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%', self::url( array() ) ),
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
				default         => __( 'The file could not be uploaded.', 'skaut-dance-events' ),
			};
			printf( '<div class="notice notice-error" role="alert"><p>%s</p></div>', esc_html( $text ) );

			return;
		}

		$message = $this->query( 'message' );

		if ( 'imported' === $message ) {
			$text = sprintf(
				/* translators: 1: number of imported payments, 2: number of payments that were already imported */
				__( 'Imported %1$d payments, %2$d were already imported.', 'skaut-dance-events' ),
				absint( $this->query( 'imported' ) ),
				absint( $this->query( 'duplicate' ) )
			);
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
	 * A query argument.
	 *
	 * @param string $name The argument.
	 */
	private function query( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state; changes go through Payment_Actions with nonces.
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_key( wp_unslash( $_GET[ $name ] ) ) : '';
	}
}
