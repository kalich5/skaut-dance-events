<?php
/**
 * Contains the Qr_Svg class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\WordPress;

use SkautDance\Events\Vendor\chillerlan\QRCode\Common\EccLevel;
use SkautDance\Events\Vendor\chillerlan\QRCode\Output\QROutputInterface;
use SkautDance\Events\Vendor\chillerlan\QRCode\QRCode;
use SkautDance\Events\Vendor\chillerlan\QRCode\QROptions;

/**
 * Renders a QR code as inline SVG markup, generated locally (ADR-0026).
 */
final class Qr_Svg {

	/**
	 * The SVG of a text.
	 *
	 * @param string $text The encoded text, e.g. an SPD string.
	 */
	public static function render( string $text ): string {
		$options = new QROptions(
			array(
				'outputType'       => QROutputInterface::MARKUP_SVG,
				'outputBase64'     => false,
				'eccLevel'         => EccLevel::M,
				'svgAddXmlHeader'  => false,
				'drawLightModules' => false,
				'connectPaths'     => true,
				'cssClass'         => 'sde-qr',
			)
		);

		return (string) ( new QRCode( $options ) )->render( $text );
	}
}
