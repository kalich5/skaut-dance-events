<?php
/**
 * Contains the Templates class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Frontend;

/**
 * Renders the public templates; a (child) theme overrides one by copying it to `skaut-dance-events/<name>.php` (ADR-0015, ADR-0020).
 */
final class Templates {

	/**
	 * The template folder inside a theme.
	 */
	public const THEME_FOLDER = 'skaut-dance-events';

	/**
	 * The output of a template; the variables are passed as `$args`.
	 *
	 * @param string               $name The template name without `.php`, e.g. `hall-map`.
	 * @param array<string, mixed> $args The template variables.
	 */
	public static function render( string $name, array $args ): string {
		$file = locate_template( self::THEME_FOLDER . '/' . $name . '.php' );

		if ( '' === $file ) {
			$file = dirname( __DIR__, 2 ) . '/templates/' . $name . '.php';
		}

		ob_start();
		load_template( $file, false, $args );

		return (string) ob_get_clean();
	}
}
