<?php
/**
 * Contains the Event_Data class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Event;

use DateTimeImmutable;

/**
 * The editable fields of an event, validated on construction.
 */
final class Event_Data {

	public const NAME_MAX_LENGTH  = 200;
	public const VENUE_MAX_LENGTH = 200;
	public const NOTES_MAX_LENGTH = 5000;

	public const MAX_TICKETS_LIMIT = 100;

	public const MAX_TICKETS_DEFAULT = 20;

	/**
	 * The name, trimmed, 1–200 characters.
	 *
	 * @var string
	 */
	public readonly string $name;

	/**
	 * The venue, trimmed, up to 200 characters.
	 *
	 * @var string
	 */
	public readonly string $venue;

	/**
	 * Internal notes, trimmed, up to 5000 characters.
	 *
	 * @var string
	 */
	public readonly string $notes;

	/**
	 * Constructs the data.
	 *
	 * @param string                 $name               The name.
	 * @param string                 $venue              The venue.
	 * @param string                 $notes              Internal notes.
	 * @param DateTimeImmutable      $starts_at          When the event starts.
	 * @param DateTimeImmutable      $ends_at            When the event ends; after the start.
	 * @param DateTimeImmutable|null $sales_start        When sales start; null = no limit.
	 * @param DateTimeImmutable|null $sales_end          When sales end; null = no limit; after the sales start.
	 * @param bool                   $auto_cancel_unpaid Whether unpaid orders are cancelled automatically (ADR-0006).
	 * @param int                    $max_tickets        The most tickets one reservation may hold, 1 to MAX_TICKETS_LIMIT (ADR-0022).
	 *
	 * @throws Invalid_Event If a field is invalid.
	 */
	public function __construct(
		string $name,
		string $venue,
		string $notes,
		public readonly DateTimeImmutable $starts_at,
		public readonly DateTimeImmutable $ends_at,
		public readonly ?DateTimeImmutable $sales_start,
		public readonly ?DateTimeImmutable $sales_end,
		public readonly bool $auto_cancel_unpaid,
		public readonly int $max_tickets = self::MAX_TICKETS_DEFAULT
	) {
		$this->name  = self::text( 'name', $name, self::NAME_MAX_LENGTH, true );
		$this->venue = self::text( 'venue', $venue, self::VENUE_MAX_LENGTH, false );
		$this->notes = self::text( 'notes', $notes, self::NOTES_MAX_LENGTH, false );

		if ( $max_tickets < 1 || $max_tickets > self::MAX_TICKETS_LIMIT ) {
			throw new Invalid_Event( 'max_tickets', 'out_of_range' );
		}

		if ( $ends_at <= $starts_at ) {
			throw new Invalid_Event( 'ends_at', 'before_start' );
		}

		if ( null !== $sales_start && null !== $sales_end && $sales_end <= $sales_start ) {
			throw new Invalid_Event( 'sales_end', 'before_start' );
		}
	}

	/**
	 * Trims and validates a text field.
	 *
	 * @param string $field      The field name.
	 * @param string $value      The value.
	 * @param int    $max_length The maximum number of characters.
	 * @param bool   $required   Whether the field may not be empty.
	 *
	 * @throws Invalid_Event If the value is empty but required, or too long.
	 */
	private static function text( string $field, string $value, int $max_length, bool $required ): string {
		$value = trim( $value );

		if ( $required && '' === $value ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Field name, not output.
			throw new Invalid_Event( $field, 'required' );
		}

		if ( mb_strlen( $value ) > $max_length ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Field name, not output.
			throw new Invalid_Event( $field, 'too_long' );
		}

		return $value;
	}
}
