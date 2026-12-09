<?php
/**
 * Contains the Hall_Template_Actions class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Domain\Hall\Hall_Template;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;
use SkautDance\Events\Domain\Hall\Invalid_Hall_Layout;
use SkautDance\Events\Domain\Hall\Invalid_Hall_Template;

/**
 * Handles the hall template requests to `admin-post.php`: capability, nonce, validation, then redirect (PRG).
 */
final class Hall_Template_Actions {

	public const SAVE      = 'skaut_dance_events_save_hall';
	public const DUPLICATE = 'skaut_dance_events_duplicate_hall';
	public const DELETE    = 'skaut_dance_events_delete_hall';
	public const IMPORT    = 'skaut_dance_events_import_hall';
	public const EXPORT    = 'skaut_dance_events_export_hall';

	/**
	 * The largest accepted import file.
	 */
	public const MAX_IMPORT_BYTES = 1048576;

	/**
	 * Prefix of the per-user transient that keeps rejected form values for the next screen.
	 */
	public const FORM_TRANSIENT = 'skaut_dance_events_hall_form_';

	/**
	 * The form fields kept after a validation error.
	 */
	public const FIELDS = array( 'name', 'description', 'width', 'height' );

	/**
	 * Constructs the handlers.
	 *
	 * @param Hall_Template_Service $service The hall template use cases.
	 */
	public function __construct( private readonly Hall_Template_Service $service ) {}

	/**
	 * The nonce action for a request and template.
	 *
	 * @param string $action The request action, e.g. `self::SAVE`.
	 * @param int    $id     The template ID, 0 for a new template.
	 */
	public static function nonce_action( string $action, int $id ): string {
		return $action . '_' . $id;
	}

	/**
	 * A nonce-protected admin-post link (duplicate, export).
	 *
	 * @param string $action The request action.
	 * @param int    $id     The template ID.
	 */
	public static function link( string $action, int $id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'   => $action,
					'template' => $id,
				),
				admin_url( 'admin-post.php' )
			),
			self::nonce_action( $action, $id )
		);
	}

	/**
	 * Handles the save form (`admin_post_*`).
	 */
	public function handle_save(): void {
		$this->redirect( $this->save( $this->request() ) );
	}

	/**
	 * Handles the duplicate link (`admin_post_*`).
	 */
	public function handle_duplicate(): void {
		$this->redirect( $this->duplicate( $this->request() ) );
	}

	/**
	 * Handles the delete confirmation (`admin_post_*`).
	 */
	public function handle_delete(): void {
		$this->redirect( $this->delete( $this->request() ) );
	}

	/**
	 * Handles the import form (`admin_post_*`).
	 */
	public function handle_import(): void {
		$input = $this->request();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in import(); each field is validated below.
		$file = isset( $_FILES['layout'] ) && is_array( $_FILES['layout'] ) ? $_FILES['layout'] : array();
		$path = is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';

		$this->redirect(
			$this->import(
				$input,
				array(
					'name'  => is_string( $file['name'] ?? null ) ? sanitize_file_name( $file['name'] ) : '',
					'path'  => '' !== $path && is_uploaded_file( $path ) ? $path : '',
					'size'  => is_int( $file['size'] ?? null ) ? $file['size'] : 0,
					'error' => is_int( $file['error'] ?? null ) ? $file['error'] : UPLOAD_ERR_NO_FILE,
				)
			)
		);
	}

	/**
	 * Handles the export link (`admin_post_*`): sends the file and stops.
	 */
	public function handle_export(): void {
		$file = $this->export( $this->request() );

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $file['filename'] . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $file['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download, not HTML.
		exit;
	}

	/**
	 * Creates or updates a template.
	 *
	 * @param array<array-key, mixed> $input The unslashed form input.
	 *
	 * @return string The URL to redirect to.
	 */
	public function save( array $input ): string {
		$id = $this->int( $input, 'template' );
		$this->authorize( self::SAVE, $id, $input );

		$name        = sanitize_text_field( $this->string( $input, 'name' ) );
		$description = sanitize_textarea_field( $this->string( $input, 'description' ) );
		$width       = $this->int( $input, 'width' );
		$height      = $this->int( $input, 'height' );

		try {
			if ( 0 === $id ) {
				return $this->edit_url( $this->service->create( $name, $description, $width, $height )->value(), array( 'message' => 'created' ) );
			}

			$this->service->update( new Hall_Template_Id( $id ), $this->int( $input, 'version' ), $name, $description, $width, $height );

			return $this->edit_url( $id, array( 'message' => 'updated' ) );
		} catch ( Invalid_Hall_Template | Invalid_Hall_Layout $exception ) {
			set_transient(
				self::FORM_TRANSIENT . get_current_user_id(),
				array(
					'name'        => $name,
					'description' => $description,
					'width'       => (string) $width,
					'height'      => (string) $height,
				),
				5 * MINUTE_IN_SECONDS
			);

			return Halls_Screen::url(
				array_merge(
					array(
						'action'   => 0 === $id ? 'new' : 'edit',
						'template' => $id,
					),
					$this->error_args( $exception )
				)
			);
		} catch ( Concurrent_Modification ) {
			return $this->edit_url( $id, array( 'error' => 'conflict' ) );
		} catch ( Not_Found ) {
			return Halls_Screen::url( array( 'error' => 'not_found' ) );
		}
	}

	/**
	 * Copies a template.
	 *
	 * @param array<array-key, mixed> $input The unslashed request input.
	 *
	 * @return string The URL to redirect to.
	 */
	public function duplicate( array $input ): string {
		$id = $this->int( $input, 'template' );
		$this->authorize( self::DUPLICATE, $id, $input );

		try {
			$template = $this->service->get( $this->template_id( $id ) );
			/* translators: %s: hall template name */
			$name = mb_substr( sprintf( __( 'Copy of %s', 'skaut-dance-events' ), $template->name ), 0, Hall_Template::NAME_MAX_LENGTH );

			return $this->edit_url( $this->service->duplicate( $this->template_id( $id ), $name )->value(), array( 'message' => 'duplicated' ) );
		} catch ( Not_Found ) {
			return Halls_Screen::url( array( 'error' => 'not_found' ) );
		}
	}

	/**
	 * Deletes a template.
	 *
	 * @param array<array-key, mixed> $input The unslashed form input.
	 *
	 * @return string The URL to redirect to.
	 */
	public function delete( array $input ): string {
		$id = $this->int( $input, 'template' );
		$this->authorize( self::DELETE, $id, $input );

		try {
			$this->service->delete( $this->template_id( $id ), $this->int( $input, 'version' ) );
		} catch ( Concurrent_Modification ) {
			return $this->edit_url( $id, array( 'error' => 'conflict' ) );
		} catch ( Not_Found ) {
			return Halls_Screen::url( array( 'error' => 'not_found' ) );
		}

		return Halls_Screen::url( array( 'message' => 'deleted' ) );
	}

	/**
	 * Creates a template from an uploaded JSON file. The file is read once and never stored.
	 *
	 * @param array<array-key, mixed>                                  $input The unslashed form input.
	 * @param array{name: string, path: string, size: int, error: int} $file  The upload; `path` is empty unless it is a genuine upload.
	 *
	 * @return string The URL to redirect to.
	 */
	public function import( array $input, array $file ): string {
		$this->authorize( self::IMPORT, 0, $input );

		if ( UPLOAD_ERR_OK !== $file['error'] || '' === $file['path'] ) {
			return Halls_Screen::url( array( 'error' => UPLOAD_ERR_INI_SIZE === $file['error'] || UPLOAD_ERR_FORM_SIZE === $file['error'] ? 'too_large' : 'upload' ) );
		}

		if ( $file['size'] > self::MAX_IMPORT_BYTES || filesize( $file['path'] ) > self::MAX_IMPORT_BYTES ) {
			return Halls_Screen::url( array( 'error' => 'too_large' ) );
		}

		if ( 'json' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
			return Halls_Screen::url( array( 'error' => 'invalid_file' ) );
		}

		$json = file_get_contents( $file['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local uploaded file.

		if ( false === $json ) {
			return Halls_Screen::url( array( 'error' => 'upload' ) );
		}

		$name = sanitize_text_field( $this->string( $input, 'name' ) );
		$name = '' === $name ? sanitize_text_field( pathinfo( $file['name'], PATHINFO_FILENAME ) ) : $name;

		try {
			return $this->edit_url( $this->service->import( $json, $name )->value(), array( 'message' => 'imported' ) );
		} catch ( Invalid_Hall_Template | Invalid_Hall_Layout $exception ) {
			return Halls_Screen::url( $this->error_args( $exception ) );
		}
	}

	/**
	 * The export file of a template.
	 *
	 * @param array<array-key, mixed> $input The unslashed request input.
	 *
	 * @return array{filename: string, content: string}
	 */
	public function export( array $input ): array {
		$id = $this->int( $input, 'template' );
		$this->authorize( self::EXPORT, $id, $input );

		try {
			$template = $this->service->get( $this->template_id( $id ) );
			$content  = $this->service->export( $this->template_id( $id ) );
		} catch ( Not_Found ) {
			wp_die( esc_html__( 'The hall template does not exist.', 'skaut-dance-events' ), 404 );
		}

		$filename = sanitize_file_name( $template->name );

		return array(
			'filename' => ( '' === $filename ? 'hall-template' : $filename ) . '.json',
			'content'  => $content,
		);
	}

	/**
	 * Stops unless the user may manage halls and the nonce is valid for this action and template.
	 *
	 * @param string                  $action The request action.
	 * @param int                     $id     The template ID, 0 for a new template.
	 * @param array<array-key, mixed> $input  The request input.
	 */
	private function authorize( string $action, int $id, array $input ): void {
		if ( ! current_user_can( Capability::Manage_Halls->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage halls.', 'skaut-dance-events' ), 403 );
		}

		if ( false === wp_verify_nonce( $this->string( $input, '_wpnonce' ), self::nonce_action( $action, $id ) ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please go back and try again.', 'skaut-dance-events' ), 403 );
		}
	}

	/**
	 * The URL arguments describing a validation error.
	 *
	 * @param Invalid_Hall_Template|Invalid_Hall_Layout $exception The error.
	 *
	 * @return array<string, string>
	 */
	private function error_args( Invalid_Hall_Template|Invalid_Hall_Layout $exception ): array {
		return array(
			'error' => $exception->error_code,
			'field' => $exception instanceof Invalid_Hall_Template ? $exception->field : $exception->path,
		);
	}

	/**
	 * The edit screen URL.
	 *
	 * @param int                   $id   The template ID.
	 * @param array<string, string> $args More query arguments.
	 */
	private function edit_url( int $id, array $args ): string {
		return Halls_Screen::url(
			array_merge(
				array(
					'action'   => 'edit',
					'template' => $id,
				),
				$args
			)
		);
	}

	/**
	 * A template ID from the request.
	 *
	 * @param int $id The requested ID.
	 *
	 * @throws Not_Found If the ID is not positive.
	 */
	private function template_id( int $id ): Hall_Template_Id {
		if ( $id < 1 ) {
			throw new Not_Found( 'Hall template not found.' );
		}

		return new Hall_Template_Id( $id );
	}

	/**
	 * A request field as a string.
	 *
	 * @param array<array-key, mixed> $input The request input.
	 * @param string                  $field The field.
	 */
	private function string( array $input, string $field ): string {
		return is_string( $input[ $field ] ?? null ) ? $input[ $field ] : '';
	}

	/**
	 * A request field as a non-negative integer.
	 *
	 * @param array<array-key, mixed> $input The request input.
	 * @param string                  $field The field.
	 */
	private function int( array $input, string $field ): int {
		return absint( $this->string( $input, $field ) );
	}

	/**
	 * The unslashed request data (POST forms and GET links); the nonce is verified by each action.
	 *
	 * @return array<array-key, mixed>
	 */
	private function request(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in authorize() before any change.
		return wp_unslash( $_REQUEST );
	}

	/**
	 * Redirects and stops.
	 *
	 * @param string $url The URL.
	 */
	private function redirect( string $url ): never {
		wp_safe_redirect( $url );
		exit;
	}
}
