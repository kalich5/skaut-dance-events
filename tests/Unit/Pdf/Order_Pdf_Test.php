<?php
/**
 * Contains the Order_Pdf_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Pdf;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Infrastructure\Pdf\Order_Pdf;

/**
 * Tests the order PDF (ADR-0047).
 *
 * @covers \SkautDance\Events\Infrastructure\Pdf\Order_Pdf
 */
final class Order_Pdf_Test extends TestCase {

	/**
	 * Tests a PDF with Czech text, and a second page for a long order.
	 */
	public function test_render(): void {
		$ticket = array( 'Vstupenka – dospělý', 'Stůl 12, místo 3', 'Jiří Šťastný' );
		$data   = array(
			'title'   => 'Skautský ples 2027',
			'lines'   => array( 'Sobota 6. února 2027, 19:00 · Žofín', 'Objednávka 2027000012 · Jana Nováková' ),
			'code'    => 'SDE1.5.12.AAAAAAAAAAAAAAAAAAAAAA',
			'note'    => 'Tento kód ukažte u vstupu.',
			'headers' => array( 'Vstupenka', 'Místo', 'Jméno' ),
			'tickets' => array( $ticket, $ticket ),
			'total'   => 'Celkem: 1 300 Kč',
		);

		$pdf = Order_Pdf::render( $data );
		$this->assertStringStartsWith( '%PDF-', $pdf );
		$this->assertStringEndsWith( "%%EOF\n", $pdf );
		$this->assertSame( 1, preg_match_all( '#/Type /Page\b#', $pdf ) );
		$this->assertStringContainsString( 'DejaVuSans', $pdf, 'The font is embedded for Czech letters.' );

		$data['tickets'] = array_fill( 0, 40, $ticket );
		$this->assertSame( 2, preg_match_all( '#/Type /Page\b#', Order_Pdf::render( $data ) ) );
	}
}
