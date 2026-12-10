<?php
/**
 * Contains the Ticket_Type_Data class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Ticket;

use DateTimeImmutable;
use SkautDance\Events\Domain\Money\Money;

/**
 * The validated, editable fields of a ticket type (ADR-0019).
 */
final class Ticket_Type_Data {

	public const NAME_MAX_LENGTH        = 100;
	public const DESCRIPTION_MAX_LENGTH = 2000;

	/**
	 * The trimmed name.
	 *
	 * @var string
	 */
	public readonly string $name;

	/**
	 * The trimmed description.
	 *
	 * @var string
	 */
	public readonly string $description;

	/**
	 * Validates the fields.
	 *
	 * @param string                 $name        The name, 1–100 characters.
	 * @param string                 $description The description.
	 * @param Ticket_Kind            $kind        Seated or standing.
	 * @param Money                  $price       The price of one ticket.
	 * @param Money|null             $table_price The price of a whole table; seated types only.
	 * @param int|null               $capacity    The number of standing tickets; standing types only, required there.
	 * @param DateTimeImmutable|null $sales_start When this type goes on sale; null = with the event.
	 * @param DateTimeImmutable|null $sales_end   When this type stops selling; null = with the event.
	 * @param Ticket_Visibility      $visibility  Whether the public sees the type.
	 * @param bool                   $active      Whether the type can be sold at all.
	 *
	 * @throws Invalid_Ticket_Type If a field is invalid.
	 */
	public function __construct(
		string $name,
		string $description,
		public readonly Ticket_Kind $kind,
		public readonly Money $price,
		public readonly ?Money $table_price,
		public readonly ?int $capacity,
		public readonly ?DateTimeImmutable $sales_start,
		public readonly ?DateTimeImmutable $sales_end,
		public readonly Ticket_Visibility $visibility,
		public readonly bool $active
	) {
		$this->name        = self::text( 'name', $name, self::NAME_MAX_LENGTH, true );
		$this->description = self::text( 'description', $description, self::DESCRIPTION_MAX_LENGTH, false );

		if ( null !== $table_price && ( Ticket_Kind::Standing === $kind || ! $table_price->currency()->equals( $price->currency() ) ) ) {
			throw new Invalid_Ticket_Type( 'table_price', 'not_allowed' );
		}

		if ( Ticket_Kind::Standing === $kind && ( null === $capacity || $capacity < 1 ) ) {
			throw new Invalid_Ticket_Type( 'capacity', 'required' );
		}

		if ( Ticket_Kind::Seated === $kind && null !== $capacity ) {
			throw new Invalid_Ticket_Type( 'capacity', 'not_allowed' );
		}

		if ( null !== $sales_start && null !== $sales_end && $sales_end <= $sales_start ) {
			throw new Invalid_Ticket_Type( 'sales_end', 'before_start' );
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
	 * @throws Invalid_Ticket_Type If the value is empty but required, or too long.
	 */
	private static function text( string $field, string $value, int $max_length, bool $required ): string {
		$value = trim( $value );

		if ( $required && '' === $value ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Field name, not output.
			throw new Invalid_Ticket_Type( $field, 'required' );
		}

		if ( mb_strlen( $value ) > $max_length ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Field name, not output.
			throw new Invalid_Ticket_Type( $field, 'too_long' );
		}

		return $value;
	}
}
