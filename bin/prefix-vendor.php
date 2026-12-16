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

// tFPDF (PDF tickets, ADR-0047): no namespace upstream, so one is added. It never writes or includes its font
// cache in the plugin folder (writable plugin folders would run that PHP); metrics are read from the font instead.
$source = $root . '/vendor/setasign/tfpdf';
$out    = $target . '/setasign/tfpdf';
mkdir( $out . '/font/unifont', 0777, true );
$patches = array(
	'tfpdf.php'                  => array(
		"<?php\n"                                             => "<?php\nnamespace SkautDance\\Events\\Vendor\\tFPDF;\n",
		'new Exception('                                      => 'new \\Exception(',
		"defined('FPDF_FONTPATH')"                            => 'false',
		'defined("_SYSTEM_TTFONTS")'                          => 'false',
		"file_exists(\$unifilename.'.mtx.php')"                => 'false',
		"is_writable(dirname(\$this->fontpath.'unifont/'.'x'))" => 'false',
		"file_exists(\$font['unifilename'].'.cw127.php')"      => 'false',
		"is_writable(dirname(\$this->fontpath.'unifont/x'))"   => 'false',
	),
	'font/unifont/ttfonts.php' => array(
		"<?php\n" => "<?php\nnamespace SkautDance\\Events\\Vendor\\tFPDF;\n",
	),
);

foreach ( $patches as $file => $replacements ) {
	$code = (string) file_get_contents( $source . '/' . $file );

	foreach ( $replacements as $from => $to ) {
		if ( ! str_contains( $code, $from ) ) {
			fwrite( STDERR, "tFPDF changed: {$from} not found in {$file}.\n" );
			exit( 1 );
		}

		$code = str_replace( $from, $to, $code );
	}

	file_put_contents( $out . '/' . $file, $code );
}

foreach ( array( 'DejaVuSans.ttf', 'DejaVuSans-Bold.ttf', 'DejaVu_LICENSE.txt' ) as $font ) {
	copy( $source . '/font/unifont/' . $font, $out . '/font/unifont/' . $font );
}

copy( $source . '/composer.json', $out . '/composer.json' );

echo "Prefixed into vendor-prefixed/.\n";
