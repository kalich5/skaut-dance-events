<?php
/**
 * Contains the Order_Pdf class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Pdf;

use SkautDance\Events\Vendor\chillerlan\QRCode\Common\EccLevel;
use SkautDance\Events\Vendor\chillerlan\QRCode\QRCode;
use SkautDance\Events\Vendor\chillerlan\QRCode\QROptions;
use SkautDance\Events\Vendor\tFPDF\tFPDF;

/**
 * The tickets of an order as one PDF (ADR-0047): the event, the order, its tickets and one QR code for the door.
 * Everything arrives as text, already translated and formatted, so this class knows nothing of WordPress.
 */
final class Order_Pdf {

	private const FONT = 'DejaVu';

	/**
	 * The side of the QR code in millimetres.
	 */
	private const QR_SIZE = 60;

	/**
	 * The column widths of the ticket table in millimetres (170 in all).
	 */
	private const COLUMNS = array( 55, 35, 80 );

	/**
	 * The PDF bytes.
	 *
	 * @param array{title: string, lines: list<string>, code: string, note: string, headers: array{0: string, 1: string, 2: string}, tickets: list<array{0: string, 1: string, 2: string}>, total: string} $data The texts.
	 */
	public static function render( array $data ): string {
		$pdf = new tFPDF( 'P', 'mm', 'A4' );
		$pdf->SetTitle( $data['title'], true );
		$pdf->SetCreator( 'Skaut Dance Events' );
		$pdf->SetMargins( 20, 20, 20 );
		$pdf->SetAutoPageBreak( true, 20 );
		$pdf->AddFont( self::FONT, '', 'DejaVuSans.ttf', true );
		$pdf->AddFont( self::FONT, 'B', 'DejaVuSans-Bold.ttf', true );
		$pdf->AddPage();

		$pdf->SetFont( self::FONT, 'B', 18 );
		$pdf->MultiCell( 0, 9, $data['title'], 0, 'L' );
		$pdf->Ln( 2 );
		$pdf->SetFont( self::FONT, '', 11 );

		foreach ( $data['lines'] as $line ) {
			$pdf->MultiCell( 0, 6, $line, 0, 'L' );
		}

		$pdf->Ln( 4 );
		self::qr( $pdf, $data['code'], ( 210 - self::QR_SIZE ) / 2, $pdf->GetY() );
		$pdf->SetY( $pdf->GetY() + self::QR_SIZE + 2 );
		$pdf->MultiCell( 0, 6, $data['note'], 0, 'C' );
		$pdf->Ln( 4 );

		$pdf->SetFont( self::FONT, 'B', 10 );

		foreach ( $data['headers'] as $index => $header ) {
			$pdf->Cell( self::COLUMNS[ $index ], 7, $header, 'B' );
		}

		$pdf->Ln();
		$pdf->SetFont( self::FONT, '', 10 );

		foreach ( $data['tickets'] as $ticket ) {
			foreach ( $ticket as $index => $text ) {
				$pdf->Cell( self::COLUMNS[ $index ], 7, $text, 'B' );
			}

			$pdf->Ln();
		}

		$pdf->Ln( 3 );
		$pdf->SetFont( self::FONT, 'B', 11 );
		$pdf->Cell( 0, 7, $data['total'], 0, 1, 'R' );

		return $pdf->Output( 'S' );
	}

	/**
	 * Draws a QR code as filled squares, so no image library is needed.
	 *
	 * @param tFPDF  $pdf  The document.
	 * @param string $text The encoded text.
	 * @param float  $left The left edge.
	 * @param float  $top  The top edge.
	 */
	private static function qr( tFPDF $pdf, string $text, float $left, float $top ): void {
		$code = new QRCode( new QROptions( array( 'eccLevel' => EccLevel::M ) ) );
		$code->addByteSegment( $text );
		$matrix = $code->getQRMatrix();
		$size   = $matrix->getSize();
		$module = self::QR_SIZE / $size;
		$pdf->SetFillColor( 0 );

		for ( $y = 0; $y < $size; $y++ ) {
			for ( $x = 0; $x < $size; $x++ ) {
				if ( $matrix->check( $x, $y ) ) {
					$pdf->Rect( $left + $x * $module, $top + $y * $module, $module, $module, 'F' );
				}
			}
		}
	}
}
