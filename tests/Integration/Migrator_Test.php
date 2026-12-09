<?php
/**
 * Contains the Migrator_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Tests\Integration\Fixtures\Create_Table_Migration;
use SkautDance\Events\Tests\Integration\Fixtures\Failing_Migration;

/**
 * Tests migrating the current site.
 *
 * @covers \SkautDance\Events\Infrastructure\Database\Migrator
 * @covers \SkautDance\Events\Infrastructure\Database\Migrations
 * @covers \SkautDance\Events\Infrastructure\Database\Table_Names
 */
final class Migrator_Test extends Database_Test_Case {

	/**
	 * Silences the expected failure messages of the migrator.
	 */
	public function set_up(): void {
		parent::set_up();
		// phpcs:ignore WordPress.PHP.IniSet.Risky -- Test output only.
		ini_set( 'error_log', '/dev/null' );
	}

	/**
	 * Tests that a fresh site gets all tables and the newest version, and the lock is released.
	 */
	public function test_fresh_site_is_migrated(): void {
		global $wpdb;

		$migrator = $this->migrator(
			array(
				new Create_Table_Migration( 1, 'fixture_a' ),
				new Create_Table_Migration( 2, 'fixture_b' ),
			)
		);

		$this->assertTrue( $migrator->migrate() );
		$this->assertSame( 2, $migrator->current_version() );
		$this->assertTrue( $this->table_exists( $wpdb->prefix . 'sd_fixture_a' ) );
		$this->assertTrue( $this->table_exists( $wpdb->prefix . 'sd_fixture_b' ) );
		$this->assertFalse( get_option( Migrator::LOCK_OPTION ) );
		$this->assertFalse( get_option( Migrator::ERROR_OPTION ) );
	}

	/**
	 * Tests that migrating again changes nothing.
	 */
	public function test_is_idempotent(): void {
		$migrator = $this->migrator( array( new Create_Table_Migration( 1, 'fixture_a' ) ) );

		$this->assertTrue( $migrator->migrate() );
		$this->assertTrue( $migrator->migrate() );
		$this->assertSame( 1, $migrator->current_version() );
	}

	/**
	 * Tests that an up-to-date site runs nothing (the lazy check on every request).
	 */
	public function test_up_to_date_site_runs_nothing(): void {
		global $wpdb;

		update_option( Migrator::VERSION_OPTION, 1 );

		$this->assertTrue( $this->migrator( array( new Create_Table_Migration( 1, 'fixture_a' ) ) )->migrate() );
		$this->assertFalse( $this->table_exists( $wpdb->prefix . 'sd_fixture_a' ) );
	}

	/**
	 * Tests that a failing migration keeps the last good version and the next run resumes after it.
	 */
	public function test_failure_keeps_last_good_version_and_resumes(): void {
		global $wpdb;

		$failing = $this->migrator(
			array(
				new Create_Table_Migration( 1, 'fixture_a' ),
				new Failing_Migration( 2 ),
				new Create_Table_Migration( 3, 'fixture_c' ),
			)
		);

		$this->assertFalse( $failing->migrate() );
		$this->assertSame( 1, $failing->current_version() );
		$this->assertFalse( $this->table_exists( $wpdb->prefix . 'sd_fixture_c' ) );
		$this->assertSame( 2, get_option( Migrator::ERROR_OPTION )['version'] );
		$this->assertFalse( get_option( Migrator::LOCK_OPTION ) );

		$fixed = $this->migrator(
			array(
				new Create_Table_Migration( 1, 'fixture_a' ),
				new Create_Table_Migration( 2, 'fixture_b' ),
				new Create_Table_Migration( 3, 'fixture_c' ),
			)
		);

		$this->assertTrue( $fixed->migrate() );
		$this->assertSame( 3, $fixed->current_version() );
		$this->assertTrue( $this->table_exists( $wpdb->prefix . 'sd_fixture_c' ) );
		$this->assertFalse( get_option( Migrator::ERROR_OPTION ) );
	}

	/**
	 * Tests that a database error counts as a failure.
	 */
	public function test_database_error_is_a_failure(): void {
		$migrator = $this->migrator( array( new Failing_Migration( 1, true ) ) );

		$this->assertFalse( $migrator->migrate() );
		$this->assertSame( 0, $migrator->current_version() );
		$this->assertSame( 1, get_option( Migrator::ERROR_OPTION )['version'] );
	}

	/**
	 * Tests that a lock held by another request prevents a second run.
	 */
	public function test_held_lock_prevents_run(): void {
		add_option( Migrator::LOCK_OPTION, (string) time(), '', false );

		$migrator = $this->migrator( array( new Create_Table_Migration( 1, 'fixture_a' ) ) );

		$this->assertFalse( $migrator->migrate() );
		$this->assertSame( 0, $migrator->current_version() );
		$this->assertNotFalse( get_option( Migrator::LOCK_OPTION ) );
	}

	/**
	 * Tests that a stale lock is taken over.
	 */
	public function test_stale_lock_is_taken_over(): void {
		add_option( Migrator::LOCK_OPTION, (string) ( time() - Migrator::LOCK_SECONDS - 1 ), '', false );

		$migrator = $this->migrator( array( new Create_Table_Migration( 1, 'fixture_a' ) ) );

		$this->assertTrue( $migrator->migrate() );
		$this->assertSame( 1, $migrator->current_version() );
		$this->assertFalse( get_option( Migrator::LOCK_OPTION ) );
	}
}
