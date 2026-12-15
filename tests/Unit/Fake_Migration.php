<?php
/**
 * Contains the Fake_Migration class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit;

use SkautDance\Events\Infrastructure\Database\Migration;
use SkautDance\Events\Infrastructure\Database\Table_Names;
use wpdb;

/**
 * A migration that only declares its version and tables.
 */
final class Fake_Migration implements Migration {

	/**
	 * Constructs the migration.
	 *
	 * @param int          $version The version.
	 * @param list<string> $tables  The short table names.
	 */
	public function __construct( private readonly int $version, private readonly array $tables = array() ) {}

	/**
	 * The version.
	 */
	public function version(): int {
		return $this->version;
	}

	/**
	 * The short table names.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return $this->tables;
	}

	/**
	 * Does nothing.
	 *
	 * @param wpdb        $wpdb   The database connection.
	 * @param Table_Names $tables The table names.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {}
}
