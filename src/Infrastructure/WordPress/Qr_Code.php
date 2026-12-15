<?php
/**
 * Contains the Qr_Code class.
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
 * Renders QR codes locally: SVG for pages (ADR-0026), PNG for emails (ADR-0027).
 */
final class Qr_Code {

	/**
	 * The SVG of a text.
	 *
	 * @param string $text The encoded text, e.g. an SPD string.
	 */
	public static function svg( string $text ): string {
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

	/**
	 * The PNG bytes of a text, or null when the server has no GD extension.
	 *
	 * @param string $text The encoded text.
	 */
	public static function png( string $text ): ?string {
		if ( ! extension_loaded( 'gd' ) ) {
			return null;
		}

		$options = new QROptions(
			array(
				'outputType'   => QROutputInterface::GDIMAGE_PNG,
				'outputBase64' => false,
				'eccLevel'     => EccLevel::M,
				'scale'        => 5,
			)
		);

		return (string) ( new QRCode( $options ) )->render( $text );
	}
}
