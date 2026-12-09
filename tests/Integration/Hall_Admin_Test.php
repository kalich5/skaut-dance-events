<?php
/**
 * Contains the Hall_Admin_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Admin\Hall_Template_Actions;
use SkautDance\Events\Admin\Halls_Screen;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Clock;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Tests\Unit\Hall\Hall_Layout_Test;
use WP_UnitTestCase;
use WPDieException;

/**
 * Tests the hall template handlers, the Halls screen and the preview.
 *
 * @covers \SkautDance\Events\Admin\Hall_Template_Actions
 * @covers \SkautDance\Events\Admin\Halls_Screen
 * @covers \SkautDance\Events\Admin\Hall_Template_List_Table
 * @covers \SkautDance\Events\Admin\Hall_Layout_Preview
 */
final class Hall_Admin_Test extends WP_UnitTestCase {

	/**
	 * The repository.
	 *
	 * @var Wpdb_Hall_Template_Repository
	 */
	private Wpdb_Hall_Template_Repository $templates;

	/**
	 * The service.
	 *
	 * @var Hall_Template_Service
	 */
	private Hall_Template_Service $service;

	/**
	 * The handlers.
	 *
	 * @var Hall_Template_Actions
	 */
	private Hall_Template_Actions $actions;

	/**
	 * Temporary files to remove.
	 *
	 * @var list<string>
	 */
	private array $files = array();

	/**
	 * Sets up an event manager.
	 */
	public function set_up(): void {
		global $wpdb;

		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

		( new Role_Installer() )->provision();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_event_manager' ) ) );

		$this->templates = new Wpdb_Hall_Template_Repository( $wpdb );
		$this->service   = new Hall_Template_Service( $this->templates, new WordPress_Clock() );
		$this->actions   = new Hall_Template_Actions( $this->service );
	}

	/**
	 * Removes temporary files.
	 */
	public function tear_down(): void {
		foreach ( $this->files as $file ) {
			wp_delete_file( $file );
		}

		parent::tear_down();
	}

	/**
	 * Tests creating and updating a template through the form.
	 */
	public function test_create_and_update(): void {
		$id = $this->create();

		$template = $this->templates->find( new Hall_Template_Id( $id ) );
		$this->assertSame( array( 'Sokolovna', 2000, 1500 ), array( $template?->name, $template?->layout->width(), $template?->layout->height() ) );

		$input = array_merge( $this->form( Hall_Template_Actions::SAVE, $id ), array( 'name' => 'Renamed' ) );
		$this->assertSame( 'updated', $this->arg( $this->actions->save( $input ), 'message' ) );
		$this->assertSame( 'conflict', $this->arg( $this->actions->save( $input ), 'error' ), 'The same version again is stale.' );
		$this->assertSame( 'Renamed', $this->templates->find( new Hall_Template_Id( $id ) )?->name );
	}

	/**
	 * Tests that invalid input is refused, reported by field and kept for the form.
	 */
	public function test_invalid_input(): void {
		foreach ( array(
			array( array( 'name' => '' ), 'name', 'required' ),
			array( array( 'width' => '50' ), 'width', 'out_of_range' ),
			array( array( 'height' => 'abc' ), 'height', 'out_of_range' ),
		) as list( $change, $field, $error ) ) {
			$url = $this->actions->save( array_merge( $this->form( Hall_Template_Actions::SAVE, 0 ), $change ) );

			$this->assertSame( array( $error, $field ), array( $this->arg( $url, 'error' ), $this->arg( $url, 'field' ) ) );
		}

		$this->assertSame( 0, $this->templates->count() );
		$kept = get_transient( Hall_Template_Actions::FORM_TRANSIENT . get_current_user_id() );
		$this->assertIsArray( $kept );
		$this->assertSame( 'Velký sál', $kept['description'] );
	}

	/**
	 * Tests that shrinking the canvas below the objects is refused with the object path.
	 */
	public function test_shrinking_below_objects(): void {
		$id = $this->create();
		$this->service->replace_layout( new Hall_Template_Id( $id ), 1, Hall_Layout::from_array( Hall_Layout_Test::document() ) );

		$url = $this->actions->save( array_merge( $this->form( Hall_Template_Actions::SAVE, $id, 2 ), array( 'width' => '500' ) ) );

		$this->assertSame( array( 'out_of_range', 'objects.1.width' ), array( $this->arg( $url, 'error' ), $this->arg( $url, 'field' ) ) );
	}

	/**
	 * Tests duplicate and delete.
	 */
	public function test_duplicate_and_delete(): void {
		$id = $this->create();

		$url  = $this->actions->duplicate( $this->form( Hall_Template_Actions::DUPLICATE, $id ) );
		$copy = (int) $this->arg( $url, 'template' );
		$this->assertSame( 'duplicated', $this->arg( $url, 'message' ) );
		$this->assertSame( 'Copy of Sokolovna', $this->templates->find( new Hall_Template_Id( $copy ) )?->name );

		$this->assertSame( 'deleted', $this->arg( $this->actions->delete( $this->form( Hall_Template_Actions::DELETE, $id ) ), 'message' ) );
		$this->assertNull( $this->templates->find( new Hall_Template_Id( $id ) ) );
		$this->assertNotNull( $this->templates->find( new Hall_Template_Id( $copy ) ) );
	}

	/**
	 * Tests the export file and that importing it again gives an equal template.
	 */
	public function test_export_and_import(): void {
		$id = $this->create();
		$this->service->replace_layout( new Hall_Template_Id( $id ), 1, Hall_Layout::from_array( Hall_Layout_Test::document() ) );

		$file = $this->actions->export( $this->form( Hall_Template_Actions::EXPORT, $id ) );
		$this->assertSame( 'Sokolovna.json', $file['filename'] );

		$url      = $this->actions->import( $this->form( Hall_Template_Actions::IMPORT, 0, 1, array( 'name' => '' ) ), $this->upload( 'export.json', $file['content'] ) );
		$imported = $this->templates->find( new Hall_Template_Id( (int) $this->arg( $url, 'template' ) ) );
		$this->assertSame( 'imported', $this->arg( $url, 'message' ) );
		$this->assertSame( array( 'Sokolovna', 14 ), array( $imported?->name, $imported?->layout->seat_count() ) );
	}

	/**
	 * Tests that bad uploads are refused and nothing is stored.
	 */
	public function test_import_refuses_bad_files(): void {
		$input = $this->form( Hall_Template_Actions::IMPORT, 0 );
		$cases = array(
			'too_large'    => $this->upload( 'big.json', str_repeat( ' ', Hall_Template_Actions::MAX_IMPORT_BYTES + 1 ) ),
			'invalid_file' => $this->upload( 'layout.php', '{}' ),
			'invalid_json' => $this->upload( 'layout.json', '{' ),
			'upload'       => array_merge( $this->upload( 'layout.json', '{}' ), array( 'path' => '' ) ),
		);

		foreach ( $cases as $error => $file ) {
			$this->assertSame( $error, $this->arg( $this->actions->import( $input, $file ), 'error' ) );
		}

		$this->assertSame( 0, $this->templates->count() );
	}

	/**
	 * Tests that a nonce for another template or action is refused.
	 */
	public function test_nonce_is_bound_to_action_and_template(): void {
		$id                = $this->create();
		$input             = $this->form( Hall_Template_Actions::DELETE, $id );
		$input['_wpnonce'] = wp_create_nonce( Hall_Template_Actions::nonce_action( Hall_Template_Actions::EXPORT, $id ) );

		$this->expectException( WPDieException::class );
		$this->actions->delete( $input );
	}

	/**
	 * Tests that users without the capability are refused before anything changes or is sent.
	 */
	public function test_capability_is_required(): void {
		$id = $this->create();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_payment_manager' ) ) );

		foreach ( array(
			fn () => $this->actions->delete( $this->form( Hall_Template_Actions::DELETE, $id ) ),
			fn () => $this->actions->export( $this->form( Hall_Template_Actions::EXPORT, $id ) ),
		) as $call ) {
			try {
				$call();
				$this->fail( 'Expected wp_die.' );
			} catch ( WPDieException ) {
				$this->assertNotNull( $this->templates->find( new Hall_Template_Id( $id ) ) );
			}
		}
	}

	/**
	 * Tests the list with escaped names and the import form.
	 */
	public function test_render_list(): void {
		$this->create( 'Tom & Jerry "<b>Hall</b>"' );
		set_current_screen( 'dance-events_page_' . Halls_Screen::SLUG );

		$html = $this->render( array() );

		$this->assertStringContainsString( 'Tom &amp; Jerry &quot;Hall&quot;', $html );
		$this->assertStringNotContainsString( '<b>Hall', $html );
		$this->assertStringContainsString( 'enctype="multipart/form-data"', $html );
		$this->assertStringContainsString( 'action=' . Hall_Template_Actions::EXPORT, $html );
	}

	/**
	 * Tests the edit form with an accessible SVG preview that escapes layout texts.
	 */
	public function test_render_edit_form_with_preview(): void {
		$id       = $this->create();
		$document = Hall_Layout_Test::document();

		$document['objects'][3]['text'] = '<script>alert(1)</script>';
		$this->service->replace_layout( new Hall_Template_Id( $id ), 1, Hall_Layout::from_array( $document ) );

		$html = $this->render(
			array(
				'action'   => 'edit',
				'template' => (string) $id,
			)
		);

		$this->assertStringContainsString( 'name="_wpnonce"', $html );
		$this->assertStringContainsString( '<svg class="sde-hall-preview"', $html );
		$this->assertStringContainsString( 'role="img"', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
		$this->assertStringNotContainsString( '<script>alert', $html );
		$this->assertSame( 8 + 6, substr_count( $html, '<circle ' ), 'One circle per table seat, disabled ones included.' );

		$this->assertMatchesRegularExpression( '/<div id="sde-hall-editor" class="sde-hall-editor" data-template="' . $id . '" data-version="2"/', $html, 'The editor mounts on the preview.' );
		preg_match( '/data-layout="([^"]*)"/', $html, $match );
		$this->assertEquals( Hall_Layout::from_array( $document ), Hall_Layout::from_json( html_entity_decode( $match[1] ?? '', ENT_QUOTES ) ), 'The attribute carries the escaped layout JSON.' );
		$this->assertStringContainsString( 'id="sde-hall-version"', $html );
	}

	/**
	 * Tests that the screen refuses users without the capability.
	 */
	public function test_render_requires_capability(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_viewer' ) ) );

		$this->expectException( WPDieException::class );
		( new Halls_Screen( $this->templates ) )->render();
	}

	/**
	 * Creates a template through the form handler.
	 *
	 * @param string $name The name.
	 */
	private function create( string $name = 'Sokolovna' ): int {
		return (int) $this->arg( $this->actions->save( $this->form( Hall_Template_Actions::SAVE, 0, 1, array( 'name' => $name ) ) ), 'template' );
	}

	/**
	 * Valid form input with a nonce.
	 *
	 * @param string                $action  The request action.
	 * @param int                   $id      The template ID.
	 * @param int                   $version The loaded version.
	 * @param array<string, string> $changes Changed fields.
	 *
	 * @return array<string, string>
	 */
	private function form( string $action, int $id, int $version = 1, array $changes = array() ): array {
		return array_merge(
			array(
				'template'    => (string) $id,
				'version'     => (string) $version,
				'_wpnonce'    => wp_create_nonce( Hall_Template_Actions::nonce_action( $action, $id ) ),
				'name'        => 'Sokolovna',
				'description' => 'Velký sál',
				'width'       => '2000',
				'height'      => '1500',
			),
			$changes
		);
	}

	/**
	 * A fake upload in a temporary file.
	 *
	 * @param string $name    The client file name.
	 * @param string $content The content.
	 *
	 * @return array{name: string, path: string, size: int, error: int}
	 */
	private function upload( string $name, string $content ): array {
		$path          = (string) wp_tempnam( $name );
		$this->files[] = $path;
		file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.

		return array(
			'name'  => $name,
			'path'  => $path,
			'size'  => strlen( $content ),
			'error' => UPLOAD_ERR_OK,
		);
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
	 * Renders the screen with query arguments.
	 *
	 * @param array<string, string> $query The query arguments.
	 */
	private function render( array $query ): string {
		$_GET                   = $query; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request.
		$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=' . Halls_Screen::SLUG;
		ob_start();
		( new Halls_Screen( $this->templates ) )->render();
		$_GET = array();

		return (string) ob_get_clean();
	}
}
