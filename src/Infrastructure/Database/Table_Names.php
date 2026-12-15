<?php
/**
 * Contains the Table_Names class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use InvalidArgumentException;

/**
 * Builds the full names of the plugin's tables for one site: `{$wpdb->prefix}sd_<name>`.
 */
final class Table_Names {

	/**
	 * Constructs the table names for a site.
	 *
	 * @param string $site_prefix The site's table prefix, e.g. `$wpdb->prefix` or `$wpdb->get_blog_prefix( $id )`.
	 */
	public function __construct( private readonly string $site_prefix ) {}

	/**
	 * Returns the full name of a plugin table.
	 *
	 * @param string $name The short name, e.g. `events`.
	 *
	 * @throws InvalidArgumentException If the short name is not lowercase letters, digits and underscores.
	 */
	public function get( string $name ): string {
		if ( 1 !== preg_match( '/^[a-z0-9_]+$/', $name ) ) {
			throw new InvalidArgumentException( 'Invalid table name.' );
		}

		return $this->site_prefix . 'sd_' . $name;
	}
}
