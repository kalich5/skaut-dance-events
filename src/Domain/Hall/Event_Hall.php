<?php
/**
 * Contains the Event_Hall class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Hall;

use DateTimeImmutable;
use SkautDance\Events\Domain\Event\Event_Id;

/**
 * The hall of one event: an independent copy of a template layout (ADR-0018). Later template changes never reach it.
 */
final class Event_Hall {

	/**
	 * Constructs the snapshot.
	 *
	 * @param Event_Id              $event_id         The event.
	 * @param Hall_Template_Id|null $template_id      The source template; it may have been deleted since.
	 * @param string                $template_name    The template name at the time of the snapshot.
	 * @param int                   $template_version The template version at the time of the snapshot.
	 * @param Hall_Layout           $layout           The copied layout.
	 * @param DateTimeImmutable     $created_at       When the snapshot was taken.
	 */
	public function __construct(
		public readonly Event_Id $event_id,
		public readonly ?Hall_Template_Id $template_id,
		public readonly string $template_name,
		public readonly int $template_version,
		public readonly Hall_Layout $layout,
		public readonly DateTimeImmutable $created_at
	) {}

	/**
	 * A snapshot of a stored template for an event.
	 *
	 * @param Event_Id          $event_id The event.
	 * @param Hall_Template     $template The template.
	 * @param DateTimeImmutable $now      The current time.
	 */
	public static function from_template( Event_Id $event_id, Hall_Template $template, DateTimeImmutable $now ): self {
		return new self( $event_id, $template->id, $template->name, $template->version, $template->layout, $now );
	}

	/**
	 * The sellable seats in layout order: enabled table seats and standalone seats. Disabled table seats are left out.
	 *
	 * @return list<Event_Seat>
	 */
	public function seats(): array {
		$seats = array();

		foreach ( $this->layout->objects() as $object ) {
			if ( 'table' === $object['type'] ) {
				$seats = array_merge( $seats, self::table_seats( $object ) );
			} elseif ( 'seat' === $object['type'] ) {
				$seats[] = new Event_Seat( $object['id'], $object['id'], null, null, isset( $object['row'] ) ? (string) $object['row'] : null, (string) $object['label'] );
			}
		}

		return $seats;
	}

	/**
	 * The enabled seats of a table, keyed `<table id>:<seat number>`.
	 *
	 * @param array<string, mixed> $table The canonical table object.
	 *
	 * @return list<Event_Seat>
	 */
	private static function table_seats( array $table ): array {
		$id     = (string) $table['id'];
		$number = (string) $table['number'];
		$seats  = array();

		foreach ( Table_Seats::of( $table ) as $seat ) {
			if ( $seat['enabled'] ) {
				$seats[] = new Event_Seat( $id . ':' . $seat['number'], $id, $number, $seat['number'], null, $seat['label'] );
			}
		}

		return $seats;
	}
}
