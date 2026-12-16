<?php
/**
 * Contains the Migrations_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SkautDance\Events\Infrastructure\Database\Migration;
use SkautDance\Events\Infrastructure\Database\Migrations;

/**
 * Tests the ordering and lookups of the migration list.
 *
 * @covers \SkautDance\Events\Infrastructure\Database\Migrations
 */
final class Migrations_Test extends TestCase {

	/**
	 * Tests an empty list, e.g. before the first feature table.
	 */
	public function test_empty(): void {
		$migrations = new Migrations( array() );

		$this->assertSame( 0, $migrations->latest_version() );
		$this->assertSame( array(), $migrations->pending( 0 ) );
		$this->assertSame( array(), $migrations->tables() );
	}

	/**
	 * Tests the migrations the plugin ships.
	 */
	public function test_shipped(): void {
		$this->assertSame( 13, Migrations::shipped()->latest_version() );
		$this->assertSame( array( 'events', 'hall_templates', 'event_halls', 'event_seats', 'ticket_types', 'reservations', 'reservation_items', 'seat_holds', 'orders', 'order_items', 'sold_seats', 'variable_symbols', 'order_history', 'email_queue', 'payment_batches', 'payments', 'checkins', 'checkin_log' ), Migrations::shipped()->tables() );
	}

	/**
	 * Tests the latest version, the pending migrations and the table names.
	 */
	public function test_lookups(): void {
		$first      = new Fake_Migration( 1, array( 'events' ) );
		$second     = new Fake_Migration( 2, array( 'halls', 'events' ) );
		$third      = new Fake_Migration( 5, array( 'seats' ) );
		$migrations = new Migrations( array( $first, $second, $third ) );

		$this->assertSame( 5, $migrations->latest_version() );
		$this->assertSame( array( $first, $second, $third ), $migrations->pending( 0 ) );
		$this->assertSame( array( $third ), $migrations->pending( 2 ) );
		$this->assertSame( array(), $migrations->pending( 5 ) );
		$this->assertSame( array( 'events', 'halls', 'seats' ), $migrations->tables() );
	}

	/**
	 * Tests that invalid version sequences are rejected.
	 *
	 * @dataProvider invalid_sequences
	 *
	 * @param list<Migration> $sequence The migrations.
	 */
	public function test_rejects_invalid_versions( array $sequence ): void {
		$this->expectException( InvalidArgumentException::class );

		new Migrations( $sequence );
	}

	/**
	 * Invalid version sequences.
	 *
	 * @return array<string, array{list<Migration>}>
	 */
	public static function invalid_sequences(): array {
		return array(
			'zero'       => array( array( new Fake_Migration( 0 ) ) ),
			'negative'   => array( array( new Fake_Migration( -1 ) ) ),
			'duplicate'  => array( array( new Fake_Migration( 1 ), new Fake_Migration( 1 ) ) ),
			'decreasing' => array( array( new Fake_Migration( 2 ), new Fake_Migration( 1 ) ) ),
		);
	}
}
