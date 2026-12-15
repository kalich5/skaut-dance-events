<?php
/**
 * Contains the Site_Tables class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Lifecycle;

use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Table_Names;

/**
 * Makes WordPress drop the plugin's tables together with a deleted site (ADR-0008).
 */
final class Site_Tables {

	/**
	 * Constructs the handler.
	 *
	 * @param Migrations $migrations The migrations, which know the plugin's tables.
	 */
	public function __construct( private readonly Migrations $migrations ) {}

	/**
	 * Adds the plugin's tables of a site to the tables WordPress drops when deleting it (`wpmu_drop_tables`).
	 *
	 * @param array<array-key, string> $tables  The full table names WordPress will drop.
	 * @param int                      $site_id The ID of the deleted site.
	 *
	 * @return array<array-key, string>
	 */
	public function add_to_dropped_tables( array $tables, int $site_id ): array {
		global $wpdb;

		$names = new Table_Names( $wpdb->get_blog_prefix( $site_id ) );

		foreach ( $this->migrations->tables() as $table ) {
			$tables[] = $names->get( $table );
		}

		return $tables;
	}
}
