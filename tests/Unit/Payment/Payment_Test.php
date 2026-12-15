<?php
/**
 * Contains the Payment_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Payment;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use SkautDance\Events\Application\Order\Placed_Order;
use SkautDance\Events\Application\Payment\Bank_Transfer_Provider;
use SkautDance\Events\Application\Payment\Payee_Settings;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Domain\Payment\Bank_Account;
use SkautDance\Events\Domain\Payment\Invalid_Bank_Account;
use SkautDance\Events\Domain\Payment\Spd_Payment;
use SkautDance\Events\Domain\Payment\Variable_Symbol;

/**
 * Tests bank accounts, IBAN, the QR Platba string and the bank transfer provider.
 *
 * @covers \SkautDance\Events\Domain\Payment\Bank_Account
 * @covers \SkautDance\Events\Domain\Payment\Spd_Payment
 * @covers \SkautDance\Events\Application\Payment\Bank_Transfer_Provider
 * @covers \SkautDance\Events\Application\Payment\Payment_Instructions
 */
final class Payment_Test extends TestCase {

	/**
	 * Tests valid accounts and their IBANs (examples of the Czech National Bank and banks).
	 */
	public function test_accounts(): void {
		$account = Bank_Account::parse( ' 19-2000145399/0800 ' );
		$this->assertSame( '19-2000145399/0800', (string) $account );
		$this->assertSame( 'CZ6508000000192000145399', $account->iban() );

		$this->assertSame( 'CZ6907101781240000004159', Bank_Account::parse( '178124-4159/0710' )->iban() );
		$this->assertSame( '2000145399/0800', (string) Bank_Account::parse( '000000-2000145399/0800' ) );
	}

	/**
	 * Tests rejected accounts.
	 */
	public function test_invalid_accounts(): void {
		foreach ( array( '', '2000145398/0800', '19-2000145399/080', '1234567-2000145399/0800', '2000145399', 'CZ6508000000192000145399', '10/0100', '18-2000145399/0800' ) as $text ) {
			try {
				Bank_Account::parse( $text );
				$this->fail( $text . ' accepted.' );
			} catch ( Invalid_Bank_Account ) {
				$this->addToAssertionCount( 1 );
			}
		}
	}

	/**
	 * Tests the SPD string: amount in exact decimals, date, message without diacritics or asterisks.
	 */
	public function test_spd(): void {
		$this->assertSame(
			'SPD*1.0*ACC:CZ6508000000192000145399*AM:3200.50*CC:CZK*X-VS:2026000001*DT:20261219*MSG:Skautsky ples 2026 VS',
			Spd_Payment::build(
				Bank_Account::parse( '19-2000145399/0800' ),
				new Money( 320050, Currency::czk() ),
				Variable_Symbol::from_parts( 2026, 1 ),
				new DateTimeImmutable( '2026-12-19 23:00:00', new DateTimeZone( 'Europe/Prague' ) ),
				"Skautský  ples\n2026 **VS"
			)
		);
		$long = Spd_Payment::build( Bank_Account::parse( '19-2000145399/0800' ), new Money( 100, Currency::czk() ), Variable_Symbol::from_parts( 2026, 2 ), new DateTimeImmutable( '2026-12-19' ), str_repeat( 'ž', 100 ) );
		$this->assertStringEndsWith( '*MSG:' . str_repeat( 'z', 60 ), $long );
	}

	/**
	 * Tests the provider: due date in the site timezone; nothing without an account.
	 */
	public function test_provider(): void {
		$order    = new Placed_Order( 7, Variable_Symbol::from_parts( 2026, 7 ), Order_Status::Pending_Payment, new Money( 35000, Currency::czk() ), new DateTimeImmutable( '2026-12-19 23:30:00 UTC' ) );
		$settings = new class() implements Payee_Settings {
			/**
			 * The account.
			 *
			 * @var Bank_Account|null
			 */
			public ?Bank_Account $account = null;

			/**
			 * The account.
			 */
			public function account(): ?Bank_Account {
				return $this->account;
			}

			/**
			 * The holder.
			 */
			public function holder(): string {
				return 'Skaut Praha';
			}

			/**
			 * The timezone.
			 */
			public function timezone(): DateTimeZone {
				return new DateTimeZone( 'Europe/Prague' );
			}
		};
		$provider = new Bank_Transfer_Provider( $settings );

		$this->assertNull( $provider->instructions( $order, 'Ples' ) );

		$settings->account = Bank_Account::parse( '19-2000145399/0800' );
		$payment           = ( new Bank_Transfer_Provider( $settings ) )->instructions( $order, 'Ples' );
		$this->assertNotNull( $payment );
		$this->assertSame( array( '19-2000145399/0800', 'CZ6508000000192000145399', 'Skaut Praha', 'Ples 2026000007', '2026-12-20' ), array( $payment->account, $payment->iban, $payment->holder, $payment->message, $payment->due_at->format( 'Y-m-d' ) ) );
		$this->assertStringContainsString( '*AM:350.00*CC:CZK*X-VS:2026000007*DT:20261220*', $payment->spd );
	}
}
