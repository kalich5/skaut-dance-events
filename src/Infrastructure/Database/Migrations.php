<?php
/**
 * Contains the Migrations class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use InvalidArgumentException;

/**
 * The ordered list of migrations.
 */
final class Migrations {

	/**
	 * The migrations, ordered by version.
	 *
	 * @var list<Migration>
	 */
	private readonly array $migrations;

	/**
	 * Constructs the list.
	 *
	 * @param list<Migration> $migrations The migrations in order.
	 *
	 * @throws InvalidArgumentException If a version is not positive or not greater than the previous one.
	 */
	public function __construct( array $migrations ) {
		$previous = 0;

		foreach ( $migrations as $migration ) {
			if ( $migration->version() <= $previous ) {
				throw new InvalidArgumentException( 'Migration versions must be positive and strictly increasing.' );
			}

			$previous = $migration->version();
		}

		$this->migrations = $migrations;
	}

	/**
	 * The migrations shipped with the plugin. Each phase that needs tables appends its migration here.
	 */
	public static function shipped(): self {
		return new self(
			array(
				new Migration_0001_Events(),
				new Migration_0002_Hall_Templates(),
				new Migration_0003_Event_Halls(),
				new Migration_0004_Ticket_Types(),
				new Migration_0005_Reservations(),
				new Migration_0006_Orders(),
				new Migration_0007_Order_History(),
				new Migration_0008_Emails(),
				new Migration_0009_Payments(),
				new Migration_0010_Payment_Review(),
				new Migration_0011_Checkins(),
				new Migration_0012_Anonymization(),
				new Migration_0013_Order_Due_Index(),
			)
		);
	}

	/**
	 * The version of the newest migration, or 0 when there is none.
	 */
	public function latest_version(): int {
		return array() === $this->migrations ? 0 : $this->migrations[ count( $this->migrations ) - 1 ]->version();
	}

	/**
	 * The migrations newer than a version, in order.
	 *
	 * @param int $current_version The version a site is at.
	 *
	 * @return list<Migration>
	 */
	public function pending( int $current_version ): array {
		return array_values(
			array_filter(
				$this->migrations,
				static fn ( Migration $migration ): bool => $migration->version() > $current_version
			)
		);
	}

	/**
	 * The short names of all tables created by the migrations.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		$tables = array();

		foreach ( $this->migrations as $migration ) {
			$tables = array_merge( $tables, $migration->tables() );
		}

		return array_values( array_unique( $tables ) );
	}
}
