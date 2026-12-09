<?php
/**
 * Contains the Plugin_Header_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Plugin;

/**
 * Tests that the plugin header, readme.txt and the code agree on versions and identity.
 *
 * @coversNothing
 */
final class Plugin_Header_Test extends TestCase {

	/**
	 * Tests the plugin version.
	 */
	public function test_version_is_consistent(): void {
		$this->assertSame( Plugin::VERSION, $this->header( 'Version' ) );
		$this->assertSame( Plugin::VERSION, $this->readme( 'Stable tag' ) );
	}

	/**
	 * Tests the minimum supported versions (WordPress 7.0, PHP 8.3).
	 */
	public function test_minimum_versions(): void {
		$this->assertSame( '7.0', $this->header( 'Requires at least' ) );
		$this->assertSame( '8.3', $this->header( 'Requires PHP' ) );
		$this->assertSame( '7.0', $this->readme( 'Requires at least' ) );
		$this->assertSame( '8.3', $this->readme( 'Requires PHP' ) );
	}

	/**
	 * Tests the text domain and license.
	 */
	public function test_identity(): void {
		$this->assertSame( Plugin::TEXT_DOMAIN, $this->header( 'Text Domain' ) );
		$this->assertSame( 'MIT', $this->header( 'License' ) );
		$this->assertSame( 'MIT', $this->readme( 'License' ) );
	}

	/**
	 * Returns a field of the main plugin file header.
	 *
	 * @param string $field The field name.
	 */
	private function header( string $field ): string {
		return $this->field( 'skaut-dance-events.php', '/^ \* ' . preg_quote( $field, '/' ) . ':\s*(.+)$/m' );
	}

	/**
	 * Returns a field of readme.txt.
	 *
	 * @param string $field The field name.
	 */
	private function readme( string $field ): string {
		return $this->field( 'readme.txt', '/^' . preg_quote( $field, '/' ) . ':\s*(.+)$/m' );
	}

	/**
	 * Returns the first match of a pattern in a file of the plugin.
	 *
	 * @param string $file    The file, relative to the plugin root.
	 * @param string $pattern The pattern with one capturing group.
	 */
	private function field( string $file, string $pattern ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local plugin file in a test.
		$content = file_get_contents( dirname( __DIR__, 2 ) . '/' . $file );
		$this->assertIsString( $content );
		$this->assertSame( 1, preg_match( $pattern, $content, $matches ), "Field not found in $file." );

		return trim( $matches[1] );
	}
}
