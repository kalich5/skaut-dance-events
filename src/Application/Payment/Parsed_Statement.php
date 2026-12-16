<?php
/**
 * Contains the Parsed_Statement class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Payment;

use SkautDance\Events\Domain\Payment\Bank_Payment;

/**
 * The result of parsing a bank statement: incoming payments, skipped rows and invalid rows.
 */
final class Parsed_Statement {

	/**
	 * Constructs the result.
	 *
	 * @param int                                  $rows     The data rows read.
	 * @param list<Bank_Payment>                   $payments The incoming payments.
	 * @param int                                  $skipped  Outgoing or zero rows.
	 * @param list<array{row: int, field: string}> $errors   Invalid rows (1-based data row and the field).
	 */
	public function __construct(
		public readonly int $rows,
		public readonly array $payments,
		public readonly int $skipped,
		public readonly array $errors
	) {}
}
