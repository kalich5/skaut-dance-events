<?php
/**
 * Contains the Transaction interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use Throwable;

/**
 * Runs database work all or nothing.
 */
interface Transaction {

	/**
	 * Runs the work and commits it, or rolls it back and rethrows when the work throws.
	 *
	 * @param callable(): void $work The work.
	 *
	 * @throws Throwable Whatever the work throws, after the rollback.
	 */
	public function run( callable $work ): void;
}
