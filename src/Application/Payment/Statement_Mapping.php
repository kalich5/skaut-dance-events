<?php
/**
 * Contains the Statement_Mapping class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Payment;

/**
 * Which CSV column (by its header) holds which payment field: the Fio banka preset or a mapping the admin saves.
 */
final class Statement_Mapping {

	/**
	 * The fields; `date` and `amount` are required.
	 */
	public const FIELDS = array( 'transaction_id', 'date', 'amount', 'currency', 'variable_symbol', 'account', 'bank_code', 'message' );

	/**
	 * Constructs the mapping.
	 *
	 * @param array<string, string> $columns Field => column header; missing or empty = not in the file.
	 */
	private function __construct( public readonly array $columns ) {}

	/**
	 * The Fio banka CSV export.
	 */
	public static function fio(): self {
		return new self(
			array(
				'transaction_id'  => 'ID pohybu',
				'date'            => 'Datum',
				'amount'          => 'Objem',
				'currency'        => 'Měna',
				'variable_symbol' => 'VS',
				'account'         => 'Protiúčet',
				'bank_code'       => 'Kód banky',
				'message'         => 'Zpráva pro příjemce',
			)
		);
	}

	/**
	 * A mapping from saved or submitted values; unknown keys and non-strings are dropped.
	 *
	 * @param array<mixed> $values Field => column header.
	 */
	public static function from_array( array $values ): self {
		$columns = array();

		foreach ( self::FIELDS as $field ) {
			$value = $values[ $field ] ?? '';

			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$columns[ $field ] = mb_substr( trim( $value ), 0, 100 );
			}
		}

		return new self( $columns );
	}

	/**
	 * Whether the required fields are mapped.
	 */
	public function is_complete(): bool {
		return isset( $this->columns['date'], $this->columns['amount'] );
	}
}
