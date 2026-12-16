<?php
/**
 * Contains the Rate_Limiter class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Rest;

/**
 * A fixed-window limit per client and site in transients (ADR-0022): 10 attempts per 10 minutes.
 * shortcut: the window check and the increment are not atomic, so a burst can slip a few attempts past the limit;
 * use an atomic counter (object cache incr) if abuse shows up.
 */
final class Rate_Limiter {

	public const LIMIT = 10;

	public const WINDOW = 600;

	/**
	 * Whether a client has used up its attempts, without counting one.
	 *
	 * @param string $action The limited action.
	 * @param string $client The client.
	 */
	public function blocked( string $action, string $client ): bool {
		$state = get_transient( 'sde_rl_' . md5( $action . '|' . $client ) );

		return is_array( $state ) && is_int( $state['count'] ?? null ) && is_int( $state['until'] ?? null ) && $state['until'] > time() && $state['count'] >= self::LIMIT;
	}

	/**
	 * Counts an attempt.
	 *
	 * @param string $action The limited action.
	 * @param string $client The client, e.g. its IP address; stored only hashed.
	 *
	 * @return int 0 when allowed, otherwise the seconds until the next attempt is allowed.
	 */
	public function hit( string $action, string $client ): int {
		$key   = 'sde_rl_' . md5( $action . '|' . $client );
		$now   = time();
		$state = get_transient( $key );
		$count = is_array( $state ) && is_int( $state['count'] ?? null ) ? $state['count'] : 0;
		$until = is_array( $state ) && is_int( $state['until'] ?? null ) && $state['until'] > $now ? $state['until'] : 0;

		if ( 0 === $until ) {
			$count = 0;
			$until = $now + self::WINDOW;
		}

		if ( $count >= self::LIMIT ) {
			return $until - $now;
		}

		set_transient(
			$key,
			array(
				'count' => $count + 1,
				'until' => $until,
			),
			$until - $now
		);

		return 0;
	}
}
