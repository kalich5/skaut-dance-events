<?php
/**
 * Contains the Demo_Actions class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Application\Capability;
use SkautDance\Events\Infrastructure\Demo\Demo_Data;
use Throwable;

/**
 * Creates and deletes the demo data from Settings (phase 38, ADR-0048), for sites without WP-CLI such as shared
 * hosting. The same demo as `wp skaut-dance-events demo` (ADR-0043): a `[DEMO]` event, no emails.
 */
final class Demo_Actions {

	public const ACTION = 'skaut_dance_events_demo';

	/**
	 * The query parameter of the result on the Settings screen.
	 */
	public const RESULT = 'demo';

	/**
	 * Constructs the actions.
	 *
	 * @param Demo_Data $demo The demo.
	 */
	public function __construct( private readonly Demo_Data $demo ) {}

	/**
	 * Renders the section: Create while the site has no demo, Delete afterwards.
	 *
	 * @param bool $exists Whether the site has demo data.
	 */
	public static function form( bool $exists ): void {
		$operation = $exists ? 'delete' : 'create';

		printf( '<h2>%s</h2><p>%s</p>', esc_html__( 'Demo data', 'skaut-dance-events' ), esc_html__( 'For testing only, not on a live site: a [DEMO] event with a hall, ticket types, orders in every state, payments and check-ins. Demo customers use example.org addresses and get no emails. Delete removes the demo and nothing else.', 'skaut-dance-events' ) );
		printf( '<form method="post" action="%s"><input type="hidden" name="action" value="%s"><input type="hidden" name="operation" value="%s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr( self::ACTION ), esc_attr( $operation ) );
		wp_nonce_field( self::ACTION . '_' . $operation );
		submit_button( $exists ? __( 'Delete demo data', 'skaut-dance-events' ) : __( 'Create demo data', 'skaut-dance-events' ), $exists ? 'delete' : 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * The notice of a result.
	 *
	 * @param string $result The result from the URL.
	 *
	 * @return array{0: string, 1: string}|null The notice type and text.
	 */
	public static function notice( string $result ): ?array {
		return match ( $result ) {
			'created' => array( 'success', __( 'Demo data created. Find the [DEMO] event under Events.', 'skaut-dance-events' ) ),
			'deleted' => array( 'success', __( 'Demo data deleted.', 'skaut-dance-events' ) ),
			'exists'  => array( 'error', __( 'This site already has demo data.', 'skaut-dance-events' ) ),
			'missing' => array( 'warning', __( 'This site has no demo data.', 'skaut-dance-events' ) ),
			'failed'  => array( 'error', __( 'Demo data were not created. Delete the part created and try again.', 'skaut-dance-events' ) ),
			default   => null,
		};
	}

	/**
	 * Handles a request (`admin_post_*`).
	 */
	public function handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in run().
		wp_safe_redirect( $this->run( wp_unslash( $_POST ) ) );
		exit;
	}

	/**
	 * Creates or deletes the demo.
	 *
	 * @param array<mixed> $input The request.
	 *
	 * @return string The URL to redirect to.
	 */
	public function run( array $input ): string {
		$operation = 'delete' === ( $input['operation'] ?? '' ) ? 'delete' : 'create';

		if ( ! current_user_can( Capability::Manage_Settings->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'skaut-dance-events' ), 403 );
		}

		if ( false === wp_verify_nonce( is_string( $input['_wpnonce'] ?? null ) ? $input['_wpnonce'] : '', self::ACTION . '_' . $operation ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please go back and try again.', 'skaut-dance-events' ), 403 );
		}

		return add_query_arg(
			array(
				'page'       => 'skaut-dance-events-settings',
				self::RESULT => 'delete' === $operation ? $this->delete() : $this->create(),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Creates the demo unless there is one.
	 */
	private function create(): string {
		if ( $this->demo->exists() ) {
			return 'exists';
		}

		try {
			$this->demo->create( get_current_user_id() );
		} catch ( Throwable ) {
			return 'failed';
		}

		return 'created';
	}

	/**
	 * Deletes the demo.
	 */
	private function delete(): string {
		return $this->demo->delete() ? 'deleted' : 'missing';
	}
}
