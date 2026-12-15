<?php
/**
 * Contains the Order_Expiry class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\WordPress;

use SkautDance\Events\Application\Order\Order_Service;
use SkautDance\Events\Hooks;

/**
 * Moves unpaid orders to Overdue and cancels them after the grace period, every five minutes on each
 * site (ADR-0025). Uses the five-minute interval added by Reservation_Cleanup.
 */
final class Order_Expiry {

	public const HOOK = 'skaut_dance_events_order_expiry';

	/**
	 * Constructs the job.
	 *
	 * @param Order_Service $orders The order lifecycle.
	 */
	public function __construct( private readonly Order_Service $orders ) {}

	/**
	 * Hooks the schedule and the job.
	 *
	 * @param Hooks $hooks The hook registrar.
	 */
	public function register( Hooks $hooks ): void {
		$hooks->add_action( 'init', array( $this, 'schedule' ) );
		$hooks->add_action( self::HOOK, array( $this, 'run' ) );
	}

	/**
	 * Schedules the job on the current site unless it is (`init`).
	 */
	public function schedule(): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time(), Reservation_Cleanup::SCHEDULE, self::HOOK );
		}
	}

	/**
	 * Expires the unpaid orders of the current site.
	 */
	public function run(): void {
		$this->orders->expire();
	}

	/**
	 * Removes the job from the current site (deactivation, uninstall).
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}
}
