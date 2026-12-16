<?php
/**
 * PSR-4 autoloader for the plugin's classes. The plugin has no runtime Composer dependencies.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'SkautDance\\Events\\';

		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		// Bundled libraries, prefixed by bin/prefix-vendor.php.
		$vendors = array(
			'SkautDance\\Events\\Vendor\\chillerlan\\QRCode\\'   => '/vendor-prefixed/chillerlan/php-qrcode/src/',
			'SkautDance\\Events\\Vendor\\chillerlan\\Settings\\' => '/vendor-prefixed/chillerlan/php-settings-container/src/',
		);
		$base    = '/src/';
		// tFPDF has no PSR-4 layout.
		$classes = array(
			'SkautDance\\Events\\Vendor\\tFPDF\\tFPDF' => '/vendor-prefixed/setasign/tfpdf/tfpdf.php',
			'SkautDance\\Events\\Vendor\\tFPDF\\TTFontFile' => '/vendor-prefixed/setasign/tfpdf/font/unifont/ttfonts.php',
		);

		if ( isset( $classes[ $class_name ] ) ) {
			require __DIR__ . $classes[ $class_name ];

			return;
		}

		foreach ( $vendors as $vendor => $directory ) {
			if ( str_starts_with( $class_name, $vendor ) ) {
				$prefix = $vendor;
				$base   = $directory;
			}
		}

		$path = __DIR__ . $base . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';

		if ( is_readable( $path ) ) {
			require $path;
		}
	}
);
