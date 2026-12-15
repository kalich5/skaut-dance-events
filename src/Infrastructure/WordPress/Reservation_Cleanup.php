<?php
/**
 * Contains the Reservation_Cleanup class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\WordPress;

use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Reservation\Reservation_Repository;
use SkautDance\Events\Hooks;

/**
 * Deletes expired reservations every five minutes on each site (ADR-0022). Only housekeeping: expired
 * reservations never block anything, even when WP-Cron does not run.
 */
final class Reservation_Cleanup {

	public const HOOK = 'skaut_dance_events_reservation_cleanup';

	public const SCHEDULE = 'skaut_dance_events_five_minutes';

	/**
	 * Constructs the cleanup.
	 *
	 * @param Reservation_Repository $reservations The reservations.
	 * @param Clock                  $clock        The clock.
	 */
	public function __construct( private readonly Reservation_Repository $reservations, private readonly Clock $clock ) {}

	/**
	 * Hooks the schedule and the job.
	 *
	 * @param Hooks $hooks The hook registrar.
	 */
	public function register( Hooks $hooks ): void {
		$hooks->add_filter( 'cron_schedules', array( $this, 'add_schedule' ) );
		// Scheduled lazily per site, so activation, new sites and restored databases all get it.
		$hooks->add_action( 'init', array( $this, 'schedule' ) );
		$hooks->add_action( self::HOOK, array( $this, 'run' ) );
	}

	/**
	 * Adds the five-minute interval (`cron_schedules`).
	 *
	 * @param mixed $schedules The schedules.
	 *
	 * @return mixed
	 */
	public function add_schedule( mixed $schedules ): mixed {
		if ( is_array( $schedules ) ) {
			$schedules[ self::SCHEDULE ] = array(
				'interval' => 5 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every five minutes', 'skaut-dance-events' ),
			);
		}

		return $schedules;
	}

	/**
	 * Schedules the job on the current site unless it is (`init`).
	 */
	public function schedule(): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time(), self::SCHEDULE, self::HOOK );
		}
	}

	/**
	 * Deletes the expired reservations of the current site.
	 */
	public function run(): void {
		$this->reservations->delete_expired( $this->clock->now() );
	}

	/**
	 * Removes the job from the current site (deactivation, uninstall).
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}
}
