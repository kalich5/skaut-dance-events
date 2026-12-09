<?php
/**
 * Contains the Entity_Id class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Shared;

/**
 * A positive integer ID of one entity type. Each entity gets its own subclass, so IDs of different types never mix.
 */
abstract class Entity_Id {

	/**
	 * Constructs the ID.
	 *
	 * @param int $value The database ID.
	 *
	 * @throws Domain_Exception If the value is not positive.
	 */
	final public function __construct( private readonly int $value ) {
		if ( $value <= 0 ) {
			throw new Domain_Exception( 'An entity ID must be a positive integer.' );
		}
	}

	/**
	 * The database ID.
	 */
	final public function value(): int {
		return $this->value;
	}

	/**
	 * Whether another ID is of the same type and value.
	 *
	 * @param Entity_Id $other The other ID.
	 */
	final public function equals( Entity_Id $other ): bool {
		return static::class === $other::class && $this->value === $other->value;
	}
}
