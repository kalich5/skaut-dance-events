<?php
/**
 * Contains the Seat_Taken class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Reservation;

use RuntimeException;

/**
 * Another reservation holds a requested seat; nothing was held.
 */
final class Seat_Taken extends RuntimeException {}
