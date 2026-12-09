<?php
/**
 * Contains the Event_Status_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Event;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Event\Invalid_Event_Transition;

/**
 * Tests the event lifecycle (requirement 03, ADR-0014).
 *
 * @covers \SkautDance\Events\Domain\Event\Event_Status
 * @covers \SkautDance\Events\Domain\Event\Invalid_Event_Transition
 */
final class Event_Status_Test extends TestCase {

	/**
	 * The allowed transitions; every other pair is forbidden.
	 */
	private const ALLOWED = array(
		'draft'        => array( 'preparing' ),
		'preparing'    => array( 'draft', 'sales_open' ),
		'sales_open'   => array( 'sales_paused', 'closed' ),
		'sales_paused' => array( 'sales_open', 'closed' ),
		'closed'       => array( 'archived', 'sales_paused' ),
		'archived'     => array( 'closed' ),
	);

	/**
	 * Tests the stored values.
	 */
	public function test_values(): void {
		$this->assertSame( array_keys( self::ALLOWED ), array_map( static fn ( Event_Status $status ): string => $status->value, Event_Status::cases() ) );
	}

	/**
	 * Tests every pair of statuses against the transition table.
	 */
	public function test_transition_matrix(): void {
		foreach ( Event_Status::cases() as $from ) {
			foreach ( Event_Status::cases() as $to ) {
				$allowed = in_array( $to->value, self::ALLOWED[ $from->value ], true );
				$this->assertSame( $allowed, $from->can_transition_to( $to ), "{$from->value} -> {$to->value}" );

				if ( $allowed ) {
					$this->assertSame( $to, $from->transition_to( $to ) );
				}
			}
		}
	}

	/**
	 * Tests that a forbidden transition throws with both statuses.
	 */
	public function test_forbidden_transition_throws(): void {
		try {
			Event_Status::Draft->transition_to( Event_Status::Sales_Open );
			$this->fail( 'Expected an exception.' );
		} catch ( Invalid_Event_Transition $exception ) {
			$this->assertSame( Event_Status::Draft, $exception->from );
			$this->assertSame( Event_Status::Sales_Open, $exception->to );
		}
	}

	/**
	 * Tests that only events before sales can be deleted.
	 */
	public function test_deletable(): void {
		$deletable = array_filter( Event_Status::cases(), static fn ( Event_Status $status ): bool => $status->is_deletable() );

		$this->assertSame( array( Event_Status::Draft, Event_Status::Preparing ), array_values( $deletable ) );
	}
}
