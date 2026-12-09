<?php
/**
 * Contains the Entity_Id_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Domain\Shared\Domain_Exception;
use SkautDance\Events\Domain\Shared\Entity_Id;

/**
 * Tests entity IDs.
 *
 * @covers \SkautDance\Events\Domain\Shared\Entity_Id
 */
final class Entity_Id_Test extends TestCase {

	/**
	 * Tests the value and equality by type and value.
	 */
	public function test_equality(): void {
		$first  = new class( 7 ) extends Entity_Id {};
		$second = new class( 7 ) extends Entity_Id {};

		$this->assertSame( 7, $first->value() );
		$this->assertTrue( $first->equals( new $first( 7 ) ) );
		$this->assertFalse( $first->equals( new $first( 8 ) ) );
		$this->assertFalse( $first->equals( $second ), 'IDs of different entity types never match.' );
	}

	/**
	 * Tests that non-positive IDs are rejected.
	 */
	public function test_rejects_non_positive(): void {
		$this->expectException( Domain_Exception::class );

		new class( 0 ) extends Entity_Id {};
	}
}
