<?php
/**
 * Contains the Qr_Code_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Payment;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Infrastructure\WordPress\Qr_Code;
use SkautDance\Events\Vendor\chillerlan\QRCode\QRCode;

/**
 * Tests that the payment QR code carries the exact SPD string a banking app reads (requirement 08, phase 33).
 *
 * @covers \SkautDance\Events\Infrastructure\WordPress\Qr_Code
 */
final class Qr_Code_Test extends TestCase {

	/**
	 * A QR Platba string.
	 */
	private const SPD = 'SPD*1.0*ACC:CZ6508000000192000145399*AM:3200.50*CC:CZK*X-VS:2026000001*DT:20261219*MSG:Skautsky ples 2026';

	/**
	 * Tests that the PNG decodes back to the same string.
	 */
	public function test_png_decodes_to_the_payment(): void {
		if ( ! extension_loaded( 'gd' ) ) {
			$this->assertNull( Qr_Code::png( self::SPD ), 'Without GD there is no PNG.' );

			return;
		}

		$png = Qr_Code::png( self::SPD );
		$this->assertIsString( $png );
		$this->assertSame( self::SPD, (string) ( new QRCode() )->readFromBlob( $png ) );
	}

	/**
	 * Tests the inline SVG: no XML header, the styling class, different payments give different codes.
	 */
	public function test_svg(): void {
		$svg = Qr_Code::svg( self::SPD );

		$this->assertStringStartsWith( '<svg', $svg );
		$this->assertStringContainsString( 'sde-qr', $svg );
		$this->assertNotSame( $svg, Qr_Code::svg( str_replace( '3200.50', '3200.51', self::SPD ) ) );
	}
}
