<?php
/**
 * Contains the Payment_Import_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use DateTimeImmutable;
use SkautDance\Events\Admin\Payment_Actions;
use SkautDance\Events\Admin\Payments_Screen;
use SkautDance\Events\Application\Payment\Payment_Matcher;
use SkautDance\Events\Application\Payment\Statement_Mapping;
use SkautDance\Events\Application\Payment\Statement_Parser;
use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Payment_Repository;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Clock;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Tests\Unit\Payment\Statement_Parser_Test;
use WP_UnitTestCase;
use WPDieException;

/**
 * Tests the bank statement import: preview, confirmation, deduplication, mapping, permissions and site isolation.
 *
 * @covers \SkautDance\Events\Admin\Payment_Actions
 * @covers \SkautDance\Events\Admin\Payments_Screen
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Payment_Repository
 * @covers \SkautDance\Events\Infrastructure\Database\Migration_0009_Payments
 */
final class Payment_Import_Test extends WP_UnitTestCase {

	/**
	 * The payments.
	 *
	 * @var Wpdb_Payment_Repository
	 */
	private Wpdb_Payment_Repository $payments;

	/**
	 * The handlers.
	 *
	 * @var Payment_Actions
	 */
	private Payment_Actions $actions;

	/**
	 * Temporary upload files.
	 *
	 * @var list<string>
	 */
	private array $files = array();

	/**
	 * Sets up a payment manager.
	 */
	public function set_up(): void {
		global $wpdb;

		parent::set_up();
		( new Role_Installer() )->provision();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_payment_manager' ) ) );

		$this->payments = new Wpdb_Payment_Repository( $wpdb, new Savepoint_Transaction() );
		$this->actions  = new Payment_Actions( new Statement_Parser(), $this->payments, new WordPress_Clock(), new Payment_Matcher( $this->payments, new Wpdb_Order_Repository( $wpdb, new Savepoint_Transaction() ), new WordPress_Clock() ) );
	}

	/**
	 * Removes the upload files.
	 */
	public function tear_down(): void {
		foreach ( $this->files as $file ) {
			wp_delete_file( $file );
		}

		parent::tear_down();
	}

	/**
	 * Tests upload, preview, confirmation, a re-import and an overlapping statement.
	 */
	public function test_import_once(): void {
		$before = $this->payments->count();

		$this->assertSame( 'preview', $this->arg( $this->upload( 'fio.csv', Statement_Parser_Test::FIO ), 'action' ) );
		$this->assertSame( array( 4, 2, 0, 1, 1 ), $this->summary() );
		$this->assertStringContainsString( 'Import payments', $this->render( array( 'action' => 'preview' ) ) );

		$url = $this->confirm();
		$this->assertSame( array( 'imported', '2', '0' ), array( $this->arg( $url, 'message' ), $this->arg( $url, 'imported' ), $this->arg( $url, 'duplicate' ) ) );
		$this->assertSame( $before + 2, $this->payments->count() );
		$this->assertNull( Payment_Actions::preview(), 'The preview is used once.' );
		$this->assertSame( 'expired', $this->arg( $this->confirm(), 'error' ) );

		$this->upload( 'fio.csv', Statement_Parser_Test::FIO );
		$this->assertSame( array( 4, 0, 2, 1, 1 ), $this->summary() );

		$this->upload( 'fio.csv', Statement_Parser_Test::FIO . "\"26005\";\"18.12.2026\";\"<b>9</b>\";\"CZK\";\"\";\"\";\"\";\"1\";\"\"\n\"26006\";\"18.12.2026\";\"10\";\"CZK\";\"\";\"\";\"\";\"\";\"<script>x</script>\"\n" );
		$url = $this->confirm();
		$this->assertSame( array( '1', '2' ), array( $this->arg( $url, 'imported' ), $this->arg( $url, 'duplicate' ) ), 'An overlapping statement adds only the new payment.' );

		$html = $this->render( array() );
		$this->assertStringContainsString( '&lt;script&gt;x&lt;/script&gt;', $html );
		$this->assertStringNotContainsString( '<script>x', $html );
		$this->assertStringContainsString( '2026000001', $html );
	}

	/**
	 * Tests the generic import with a saved mapping.
	 */
	public function test_mapping(): void {
		$csv = "Booking date,Amount,Reference\n2026-12-16,250,2026000009\n";

		$this->assertSame( 'mapping', $this->arg( $this->upload( 'other.csv', $csv, 'mapped' ), 'error' ) );

		$this->actions->save_mapping(
			array(
				'_wpnonce' => wp_create_nonce( Payment_Actions::MAPPING ),
				'mapping'  => array(
					'date'            => 'Booking date',
					'amount'          => 'Amount',
					'variable_symbol' => 'Reference <b>',
				),
			)
		);
		$this->assertSame( 'Reference', get_option( Payment_Actions::MAPPING_OPTION )['variable_symbol'] ?? null );

		$this->upload( 'other.csv', $csv, 'mapped' );
		$this->assertSame( array( 1, 1, 0, 0, 0 ), $this->summary() );
		$this->confirm();
		$this->assertStringContainsString( '2026000009', $this->render( array() ) );
	}

	/**
	 * Tests that bad files are refused and nothing is kept.
	 */
	public function test_bad_files(): void {
		$cases = array(
			'too_large'    => array( 'big.csv', str_repeat( ' ', Payment_Actions::MAX_BYTES + 1 ) ),
			'invalid_file' => array( 'statement.php', Statement_Parser_Test::FIO ),
			'header'       => array( 'statement.csv', "a;b\n1;2\n" ),
		);

		foreach ( $cases as $error => $case ) {
			$this->assertSame( $error, $this->arg( $this->upload( $case[0], $case[1] ), 'error' ) );
		}

		$this->assertNull( Payment_Actions::preview() );
	}

	/**
	 * Tests that only payment managers with a valid nonce may import.
	 */
	public function test_permissions(): void {
		$denied = 0;

		try {
			$this->actions->confirm( array( '_wpnonce' => wp_create_nonce( Payment_Actions::UPLOAD ) ) );
		} catch ( WPDieException ) {
			++$denied;
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_viewer' ) ) );

		try {
			$this->actions->confirm( array( '_wpnonce' => wp_create_nonce( Payment_Actions::CONFIRM ) ) );
		} catch ( WPDieException ) {
			++$denied;
		}

		$this->assertSame( 2, $denied, 'A nonce of another action and a viewer are refused.' );
	}

	/**
	 * Tests that payments and the mapping stay on their site.
	 */
	public function test_sites_are_isolated(): void {
		global $wpdb;

		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite network.' );
		}

		$main    = $this->payments->count();
		$site_id = self::factory()->blog->create();

		switch_to_blog( $site_id );
		$this->assertTrue( ( new Migrator( Migrations::shipped() ) )->migrate() );
		update_option( Payment_Actions::MAPPING_OPTION, array( 'date' => 'D' ) );
		$site = new Wpdb_Payment_Repository( $wpdb, new Savepoint_Transaction() );
		// The repository directly: the user has no role on the new site.
		$site->import( 'fio.csv', 'fio', 1, ( new Statement_Parser() )->parse( Statement_Parser_Test::FIO, Statement_Mapping::fio() ), new DateTimeImmutable() );
		$this->assertSame( 2, $site->count() );
		restore_current_blog();

		$this->assertSame( $main, ( new Wpdb_Payment_Repository( $wpdb, new Savepoint_Transaction() ) )->count() );
		$this->assertFalse( get_option( Payment_Actions::MAPPING_OPTION ) );
	}

	/**
	 * Confirms the preview.
	 */
	private function confirm(): string {
		return $this->actions->confirm( array( '_wpnonce' => wp_create_nonce( Payment_Actions::CONFIRM ) ) );
	}

	/**
	 * Uploads a statement.
	 *
	 * @param string $name    The file name.
	 * @param string $content The content.
	 * @param string $format  `fio` or `mapped`.
	 */
	private function upload( string $name, string $content, string $format = 'fio' ): string {
		$path          = (string) wp_tempnam( $name );
		$this->files[] = $path;
		file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.

		return $this->actions->upload(
			array(
				'_wpnonce' => wp_create_nonce( Payment_Actions::UPLOAD ),
				'format'   => $format,
			),
			array(
				'name'  => $name,
				'path'  => $path,
				'size'  => strlen( $content ),
				'error' => UPLOAD_ERR_OK,
			)
		);
	}

	/**
	 * The preview counts: rows, new, duplicate, skipped, invalid.
	 *
	 * @return list<int>
	 */
	private function summary(): array {
		$preview = Payment_Actions::preview();
		$this->assertNotNull( $preview );

		return array( $preview['rows'], $preview['new'], $preview['duplicate'], $preview['skipped'], count( $preview['errors'] ) );
	}

	/**
	 * A query argument of a redirect URL.
	 *
	 * @param string $url  The URL.
	 * @param string $name The argument.
	 */
	private function arg( string $url, string $name ): string {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );

		return is_string( $args[ $name ] ?? null ) ? $args[ $name ] : '';
	}

	/**
	 * Renders the screen.
	 *
	 * @param array<string, string> $query The query arguments.
	 */
	private function render( array $query ): string {
		$_GET = $query; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request.
		ob_start();
		( new Payments_Screen( $this->payments ) )->render();
		$_GET = array();

		return (string) ob_get_clean();
	}
}
