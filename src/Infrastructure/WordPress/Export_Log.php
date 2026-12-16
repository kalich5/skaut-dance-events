<?php
/**
 * Contains the Export_Log class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\WordPress;

use DateTimeImmutable;

/**
 * Who exported what and when (ADR-0034): the last exports of the site, in an option that is not autoloaded.
 */
final class Export_Log {

	public const OPTION = 'skaut_dance_events_export_log';

	public const KEEP = 50;

	/**
	 * Records an export.
	 *
	 * @param int               $user     The user.
	 * @param string            $type     The export type.
	 * @param int               $event_id The event, 0 for payments.
	 * @param int               $rows     The exported rows.
	 * @param DateTimeImmutable $now      The time.
	 */
	public static function add( int $user, string $type, int $event_id, int $rows, DateTimeImmutable $now ): void {
		$entries = self::entries();
		array_unshift(
			$entries,
			array(
				'user'  => $user,
				'type'  => $type,
				'event' => $event_id,
				'rows'  => $rows,
				'at'    => $now->getTimestamp(),
			)
		);
		update_option( self::OPTION, array_slice( $entries, 0, self::KEEP ), false );
	}

	/**
	 * The recorded exports, newest first.
	 *
	 * @return list<array{user: int, type: string, event: int, rows: int, at: int}>
	 */
	public static function entries(): array {
		$stored  = get_option( self::OPTION, array() );
		$entries = array();

		foreach ( is_array( $stored ) ? $stored : array() as $entry ) {
			if ( is_array( $entry ) && is_int( $entry['user'] ?? null ) && is_string( $entry['type'] ?? null ) && is_int( $entry['event'] ?? null ) && is_int( $entry['rows'] ?? null ) && is_int( $entry['at'] ?? null ) ) {
				$entries[] = array(
					'user'  => $entry['user'],
					'type'  => $entry['type'],
					'event' => $entry['event'],
					'rows'  => $entry['rows'],
					'at'    => $entry['at'],
				);
			}
		}

		return $entries;
	}
}
