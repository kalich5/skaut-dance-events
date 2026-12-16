<?php
/**
 * Contains the Demo_Command class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Cli;

use SkautDance\Events\Infrastructure\Demo\Demo_Data;
use Throwable;
use WP_CLI;

/**
 * Creates and deletes demo data of the current site (phase 36, ADR-0043).
 *
 * ## EXAMPLES
 *
 *     wp skaut-dance-events demo create --user=admin
 *     wp skaut-dance-events demo delete
 *     wp skaut-dance-events demo create --url=example.org/second-site
 */
final class Demo_Command {

	/**
	 * Constructs the command.
	 *
	 * @param Demo_Data $demo The demo.
	 */
	public function __construct( private readonly Demo_Data $demo ) {}

	/**
	 * Creates a demo event with a hall, ticket types, orders in every state, payments and check-ins. Sends no email.
	 *
	 * @param list<string>          $args       Positional arguments (none).
	 * @param array<string, string> $assoc_args Named arguments (none).
	 */
	public function create( array $args, array $assoc_args ): void {
		unset( $args, $assoc_args );

		try {
			$result = $this->demo->create( get_current_user_id() );
		} catch ( Throwable $exception ) {
			WP_CLI::error( 'Demo data were not created: ' . $exception->getMessage() . ( $this->demo->exists() ? ' Run `wp skaut-dance-events demo delete` to remove the part created.' : '' ) );
		}

		WP_CLI::success( sprintf( 'Demo event %d with %d orders created. Remove it with `wp skaut-dance-events demo delete`.', $result['event'], $result['orders'] ) );
	}

	/**
	 * Deletes the demo data of this site, and nothing else.
	 *
	 * @param list<string>          $args       Positional arguments (none).
	 * @param array<string, string> $assoc_args Named arguments (none).
	 */
	public function delete( array $args, array $assoc_args ): void {
		unset( $args, $assoc_args );

		if ( ! $this->demo->delete() ) {
			WP_CLI::warning( 'This site has no demo data.' );

			return;
		}

		WP_CLI::success( 'Demo data deleted.' );
	}
}
