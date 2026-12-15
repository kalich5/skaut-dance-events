<?php
/**
 * Contains the Hall_Template class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Hall;

use DateTimeImmutable;
use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * A reusable hall template (requirement 04). Immutable; changes return a new instance.
 *
 * Templates can always be deleted: events keep their own snapshot (phase 08).
 */
final class Hall_Template {

	public const NAME_MAX_LENGTH        = 200;
	public const DESCRIPTION_MAX_LENGTH = 2000;

	/**
	 * The name, trimmed, 1–200 characters.
	 *
	 * @var string
	 */
	public readonly string $name;

	/**
	 * The description, trimmed, up to 2000 characters.
	 *
	 * @var string
	 */
	public readonly string $description;

	/**
	 * Constructs the template.
	 *
	 * @param Hall_Template_Id|null $id          The ID, or null before the template is stored.
	 * @param string                $name        The name.
	 * @param string                $description The description.
	 * @param Hall_Layout           $layout      The layout.
	 * @param int                   $version     The version for optimistic locking, starting at 1.
	 * @param DateTimeImmutable     $created_at  When the template was created.
	 * @param DateTimeImmutable     $updated_at  When the template was last changed.
	 *
	 * @throws Domain_Exception If the version is not positive, or Invalid_Hall_Template if the name or description is invalid.
	 */
	public function __construct(
		public readonly ?Hall_Template_Id $id,
		string $name,
		string $description,
		public readonly Hall_Layout $layout,
		public readonly int $version,
		public readonly DateTimeImmutable $created_at,
		public readonly DateTimeImmutable $updated_at
	) {
		$this->name        = self::text( 'name', $name, self::NAME_MAX_LENGTH, true );
		$this->description = self::text( 'description', $description, self::DESCRIPTION_MAX_LENGTH, false );

		if ( $version < 1 ) {
			throw new Domain_Exception( 'A hall template version must be positive.' );
		}
	}

	/**
	 * A new template.
	 *
	 * @param string            $name        The name.
	 * @param string            $description The description.
	 * @param Hall_Layout       $layout      The layout.
	 * @param DateTimeImmutable $now         The current time.
	 *
	 * @throws Invalid_Hall_Template If the name or description is invalid.
	 */
	public static function create( string $name, string $description, Hall_Layout $layout, DateTimeImmutable $now ): self {
		return new self( null, $name, $description, $layout, 1, $now, $now );
	}

	/**
	 * The template with changed fields.
	 *
	 * @param string            $name        The name.
	 * @param string            $description The description.
	 * @param Hall_Layout       $layout      The layout.
	 * @param DateTimeImmutable $now         The current time.
	 *
	 * @throws Invalid_Hall_Template If the name or description is invalid.
	 */
	public function with_details( string $name, string $description, Hall_Layout $layout, DateTimeImmutable $now ): self {
		return new self( $this->id, $name, $description, $layout, $this->version, $this->created_at, $now );
	}

	/**
	 * A new, unsaved copy with another name.
	 *
	 * @param string            $name The name of the copy.
	 * @param DateTimeImmutable $now  The current time.
	 *
	 * @throws Invalid_Hall_Template If the name is invalid.
	 */
	public function duplicate( string $name, DateTimeImmutable $now ): self {
		return self::create( $name, $this->description, $this->layout, $now );
	}

	/**
	 * Trims and validates a text field.
	 *
	 * @param string $field      The field name.
	 * @param string $value      The value.
	 * @param int    $max_length The maximum number of characters.
	 * @param bool   $required   Whether the field may not be empty.
	 *
	 * @throws Invalid_Hall_Template If the value is empty but required, or too long.
	 */
	private static function text( string $field, string $value, int $max_length, bool $required ): string {
		$value = trim( $value );

		if ( $required && '' === $value ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Field name, not output.
			throw new Invalid_Hall_Template( $field, 'required' );
		}

		if ( mb_strlen( $value ) > $max_length ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Field name, not output.
			throw new Invalid_Hall_Template( $field, 'too_long' );
		}

		return $value;
	}
}
