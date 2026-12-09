<?php
/**
 * Contains the Migrator class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use Throwable;

/**
 * Brings the current site's tables to the newest schema version.
 */
final class Migrator {

	public const VERSION_OPTION = 'skaut_dance_events_db_version';

	public const LOCK_OPTION = 'skaut_dance_events_db_lock';

	public const ERROR_OPTION = 'skaut_dance_events_db_error';

	public const LOCK_SECONDS = 300;

	/**
	 * Constructs the migrator.
	 *
	 * @param Migrations $migrations The migrations to apply.
	 */
	public function __construct( private readonly Migrations $migrations ) {}

	/**
	 * The schema version of the current site.
	 */
	public function current_version(): int {
		return (int) get_option( self::VERSION_OPTION, 0 );
	}

	/**
	 * Applies the pending migrations to the current site. Cheap when the site is up to date.
	 *
	 * @return bool Whether the site is at the newest version afterwards.
	 */
	public function migrate(): bool {
		if ( $this->current_version() >= $this->migrations->latest_version() ) {
			return true;
		}

		if ( ! $this->acquire_lock() ) {
			return false;
		}

		try {
			return $this->apply_pending();
		} finally {
			delete_option( self::LOCK_OPTION );
		}
	}

	/**
	 * Applies the pending migrations one by one, storing the version after each.
	 */
	private function apply_pending(): bool {
		global $wpdb;

		$tables = new Table_Names( $wpdb->prefix );

		foreach ( $this->migrations->pending( $this->current_version() ) as $migration ) {
			$wpdb->flush();

			try {
				$migration->up( $wpdb, $tables );
			} catch ( Throwable $exception ) {
				return $this->fail( $migration->version(), $exception::class );
			}

			if ( '' !== $wpdb->last_error ) {
				return $this->fail( $migration->version(), 'database error' );
			}

			update_option( self::VERSION_OPTION, $migration->version(), true );
		}

		delete_option( self::ERROR_OPTION );

		return true;
	}

	/**
	 * Records a failed migration; the site stays at the last successful version.
	 *
	 * @param int    $version The version of the failed migration.
	 * @param string $reason  A short reason without sensitive data.
	 */
	private function fail( int $version, string $reason ): bool {
		update_option(
			self::ERROR_OPTION,
			array(
				'version' => $version,
				'time'    => time(),
			),
			false
		);
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Migration failures must reach the server log.
		error_log( sprintf( 'Skaut Dance Events: database migration %d failed on site %d (%s).', $version, get_current_blog_id(), $reason ) );

		return false;
	}

	/**
	 * Takes the per-site migration lock, or a stale one.
	 */
	private function acquire_lock(): bool {
		global $wpdb;

		$now = time();

		// INSERT IGNORE is atomic, unlike add_option(), which upserts.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock.
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::LOCK_OPTION, (string) $now ) );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( self::LOCK_OPTION, 'options' );

		if ( 1 === $inserted ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The lock must be read from the database.
		$held_since = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );

		if ( $held_since > $now - self::LOCK_SECONDS ) {
			return false;
		}

		// Take over a stale lock only if nobody else did in the meantime.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-swap on the lock.
		$taken = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => (string) $now ),
			array(
				'option_name'  => self::LOCK_OPTION,
				'option_value' => (string) $held_since,
			)
		);
		wp_cache_delete( self::LOCK_OPTION, 'options' );

		return 1 === $taken;
	}
}
