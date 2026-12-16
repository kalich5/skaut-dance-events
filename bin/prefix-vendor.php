<?php
/**
 * Copies the runtime libraries from vendor/ into vendor-prefixed/ under the
 * SkautDance\Events\Vendor\ namespace, so they cannot clash with other plugins.
 * Run after `composer update` of these packages: `php bin/prefix-vendor.php`.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

$root     = dirname( __DIR__ );
$packages = array( 'chillerlan/php-qrcode', 'chillerlan/php-settings-container' );
$target   = $root . '/vendor-prefixed';

$remove = static function ( string $path ) use ( &$remove ): void {
	if ( is_dir( $path ) ) {
		foreach ( array_diff( scandir( $path ), array( '.', '..' ) ) as $entry ) {
			$remove( $path . '/' . $entry );
		}
		rmdir( $path );
	} elseif ( file_exists( $path ) ) {
		unlink( $path );
	}
};
$remove( $target );

foreach ( $packages as $package ) {
	$source = $root . '/vendor/' . $package;
	$files  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $source . '/src', FilesystemIterator::SKIP_DOTS ) );

	foreach ( $files as $file ) {
		$relative = substr( $file->getPathname(), strlen( $source ) + 1 );
		$out      = $target . '/' . $package . '/' . str_replace( '\\', '/', $relative );

		if ( ! is_dir( dirname( $out ) ) ) {
			mkdir( dirname( $out ), 0777, true );
		}

		$code = file_get_contents( $file->getPathname() );

		if ( str_ends_with( $out, '.php' ) ) {
			// Also `\chillerlan\…` (fully qualified); `smiley@chillerlan.net` is not followed by a backslash.
			$code = preg_replace( '/(?<![\w\\\\])(\\\\?)chillerlan\\\\/', '$1SkautDance\\\\Events\\\\Vendor\\\\chillerlan\\\\', $code );
		}

		file_put_contents( $out, $code );
	}

	foreach ( array_merge( glob( $source . '/LICENSE*' ), glob( $source . '/NOTICE' ), array( $source . '/composer.json' ) ) as $legal ) {
		copy( $legal, $target . '/' . $package . '/' . basename( $legal ) );
	}
}

echo "Prefixed into vendor-prefixed/.\n";
