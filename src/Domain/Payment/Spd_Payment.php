<?php
/**
 * Contains the Spd_Payment class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Payment;

use DateTimeImmutable;
use SkautDance\Events\Domain\Money\Money;

/**
 * The Short Payment Descriptor 1.0 string behind a "QR Platba" code (ADR-0026).
 */
final class Spd_Payment {

	public const MESSAGE_MAX_LENGTH = 60;

	private const ASCII = array(
		'á' => 'a',
		'č' => 'c',
		'ď' => 'd',
		'é' => 'e',
		'ě' => 'e',
		'í' => 'i',
		'ň' => 'n',
		'ó' => 'o',
		'ř' => 'r',
		'š' => 's',
		'ť' => 't',
		'ú' => 'u',
		'ů' => 'u',
		'ý' => 'y',
		'ž' => 'z',
		'ä' => 'a',
		'ö' => 'o',
		'ü' => 'u',
		'Á' => 'A',
		'Č' => 'C',
		'Ď' => 'D',
		'É' => 'E',
		'Ě' => 'E',
		'Í' => 'I',
		'Ň' => 'N',
		'Ó' => 'O',
		'Ř' => 'R',
		'Š' => 'S',
		'Ť' => 'T',
		'Ú' => 'U',
		'Ů' => 'U',
		'Ý' => 'Y',
		'Ž' => 'Z',
	);

	/**
	 * The SPD string, e.g. `SPD*1.0*ACC:CZ65…*AM:350.00*CC:CZK*X-VS:2026000001*DT:20261219*MSG:PLES 2026`.
	 *
	 * @param Bank_Account      $account The payee.
	 * @param Money             $amount  The amount.
	 * @param Variable_Symbol   $symbol  The variable symbol.
	 * @param DateTimeImmutable $due_at  The due date (taken in its own timezone).
	 * @param string            $message The message for the payee; diacritics removed, `*` dropped, trimmed to 60.
	 */
	public static function build( Bank_Account $account, Money $amount, Variable_Symbol $symbol, DateTimeImmutable $due_at, string $message ): string {
		$fields = array(
			'ACC'  => $account->iban(),
			'AM'   => $amount->to_decimal(),
			'CC'   => $amount->currency()->code(),
			'X-VS' => (string) $symbol,
			'DT'   => $due_at->format( 'Ymd' ),
			'MSG'  => self::message( $message ),
		);

		$text = 'SPD*1.0';

		foreach ( $fields as $key => $value ) {
			if ( '' !== $value ) {
				$text .= '*' . $key . ':' . $value;
			}
		}

		return $text;
	}

	/**
	 * A message the SPD format and every bank app accepts: printable ASCII without `*`.
	 *
	 * @param string $message The message.
	 */
	private static function message( string $message ): string {
		$spaced = (string) preg_replace( '/\s+/u', ' ', strtr( $message, self::ASCII ) );
		$ascii  = (string) preg_replace( '/[^\x20-\x29\x2B-\x7E]/', '', $spaced );

		return trim( substr( $ascii, 0, self::MESSAGE_MAX_LENGTH ) );
	}
}
