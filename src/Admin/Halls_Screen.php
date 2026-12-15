<?php
/**
 * Contains the Halls_Screen class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Hall\Hall_Template_Repository;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Hall\Hall_Template;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;

/**
 * The Halls screen: template list with import, add/edit form with preview, delete confirmation.
 */
final class Halls_Screen implements Screen {

	public const SLUG = 'skaut-dance-events-halls';

	/**
	 * The default canvas size of a new template.
	 */
	private const DEFAULT_SIZE = array(
		'width'  => '2000',
		'height' => '1500',
	);

	/**
	 * Constructs the screen.
	 *
	 * @param Hall_Template_Repository $templates The templates of the current site.
	 */
	public function __construct( private readonly Hall_Template_Repository $templates ) {}

	/**
	 * The page slug.
	 *
	 * @return non-falsy-string
	 */
	public function slug(): string {
		return self::SLUG;
	}

	/**
	 * The translated title.
	 */
	public function title(): string {
		return __( 'Halls', 'skaut-dance-events' );
	}

	/**
	 * The capability required to open the screen.
	 */
	public function capability(): Capability {
		return Capability::Manage_Halls;
	}

	/**
	 * A URL of this screen.
	 *
	 * @param array<string, string|int> $args Query arguments.
	 */
	public static function url( array $args ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Renders the screen.
	 */
	public function render(): void {
		if ( ! current_user_can( $this->capability()->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'skaut-dance-events' ), 403 );
		}

		echo '<div class="wrap">';
		$action = $this->query( 'action' );

		if ( 'new' === $action ) {
			$this->render_form( null );
		} elseif ( 'edit' === $action || 'delete' === $action ) {
			$template = $this->requested_template();

			if ( null === $template ) {
				$this->render_list( 'not_found' );
			} elseif ( 'delete' === $action ) {
				$this->render_delete( $template );
			} else {
				$this->render_form( $template );
			}
		} else {
			$this->render_list( null );
		}

		echo '</div>';
	}

	/**
	 * Renders the list and the import form.
	 *
	 * @param string|null $error An error code to show instead of the one in the URL.
	 */
	private function render_list( ?string $error ): void {
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}

		printf(
			'<h1 class="wp-heading-inline">%s</h1> <a href="%s" class="page-title-action">%s</a><hr class="wp-header-end">',
			esc_html( $this->title() ),
			esc_url( self::url( array( 'action' => 'new' ) ) ),
			esc_html__( 'Add New Hall', 'skaut-dance-events' )
		);
		$this->render_notice( $error );

		$table = new Hall_Template_List_Table( $this->templates );
		$table->prepare_items();
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		$table->display();
		echo '</form>';

		printf( '<h2>%s</h2>', esc_html__( 'Import Hall', 'skaut-dance-events' ) );
		printf( '<form method="post" action="%s" enctype="multipart/form-data">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( Hall_Template_Actions::IMPORT ) );
		wp_nonce_field( Hall_Template_Actions::nonce_action( Hall_Template_Actions::IMPORT, 0 ) );
		echo '<table class="form-table" role="presentation"><tbody>';
		printf(
			'<tr><th scope="row"><label for="sde-hall-file">%1$s</label></th><td><input type="file" id="sde-hall-file" name="layout" accept=".json,application/json" required><p class="description">%2$s</p></td></tr>',
			esc_html__( 'JSON file', 'skaut-dance-events' ),
			esc_html(
				sprintf(
					/* translators: %s: maximum file size */
					__( 'A hall exported from this plugin or a layout document, at most %s.', 'skaut-dance-events' ),
					size_format( Hall_Template_Actions::MAX_IMPORT_BYTES )
				)
			)
		);
		printf(
			'<tr><th scope="row"><label for="sde-hall-import-name">%1$s</label></th><td><input type="text" class="regular-text" id="sde-hall-import-name" name="name" maxlength="%2$d"><p class="description">%3$s</p></td></tr>',
			esc_html__( 'Name', 'skaut-dance-events' ),
			absint( Hall_Template::NAME_MAX_LENGTH ),
			esc_html__( 'Optional; otherwise the name from the file is used.', 'skaut-dance-events' )
		);
		echo '</tbody></table>';
		submit_button( __( 'Import', 'skaut-dance-events' ), 'secondary' );
		echo '</form>';
	}

	/**
	 * Renders the add/edit form and, for a stored template, the preview and actions.
	 *
	 * @param Hall_Template|null $template The template, or null for a new one.
	 */
	private function render_form( ?Hall_Template $template ): void {
		$id     = null === $template || null === $template->id ? 0 : $template->id->value();
		$values = $this->form_values( $template );

		printf( '<h1>%s</h1>', esc_html( null === $template ? __( 'Add New Hall', 'skaut-dance-events' ) : __( 'Edit Hall', 'skaut-dance-events' ) ) );
		$this->render_notice( null );

		printf( '<form method="post" action="%s" novalidate>', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( Hall_Template_Actions::SAVE ) );
		printf( '<input type="hidden" name="template" value="%d">', absint( $id ) );
		printf( '<input type="hidden" id="sde-hall-version" name="version" value="%d">', null === $template ? 0 : absint( $template->version ) );
		wp_nonce_field( Hall_Template_Actions::nonce_action( Hall_Template_Actions::SAVE, $id ) );

		echo '<table class="form-table" role="presentation"><tbody>';
		printf(
			'<tr><th scope="row"><label for="name">%1$s</label></th><td><input type="text" class="regular-text" id="name" name="name" value="%2$s" maxlength="%3$d" required aria-required="true"></td></tr>',
			esc_html__( 'Name', 'skaut-dance-events' ),
			esc_attr( $values['name'] ),
			absint( Hall_Template::NAME_MAX_LENGTH )
		);
		printf(
			'<tr><th scope="row"><label for="description">%1$s</label></th><td><textarea id="description" name="description" rows="3" class="large-text" maxlength="%2$d">%3$s</textarea></td></tr>',
			esc_html__( 'Description', 'skaut-dance-events' ),
			absint( Hall_Template::DESCRIPTION_MAX_LENGTH ),
			esc_textarea( $values['description'] )
		);

		foreach ( array(
			'width'  => __( 'Width', 'skaut-dance-events' ),
			'height' => __( 'Height', 'skaut-dance-events' ),
		) as $field => $label ) {
			printf(
				'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="number" class="small-text" id="%1$s" name="%1$s" value="%3$s" min="%4$d" max="%5$d" step="1" required aria-required="true"> %6$s</td></tr>',
				esc_attr( $field ),
				esc_html( $label ),
				esc_attr( $values[ $field ] ),
				absint( Hall_Layout::MIN_SIZE ),
				absint( Hall_Layout::MAX_SIZE ),
				esc_html__( 'cm', 'skaut-dance-events' )
			);
		}

		echo '</tbody></table>';
		submit_button( null === $template ? __( 'Create Hall', 'skaut-dance-events' ) : __( 'Save Changes', 'skaut-dance-events' ) );
		echo '</form>';

		if ( null === $template ) {
			return;
		}

		printf( '<h2>%s</h2>', esc_html__( 'Layout', 'skaut-dance-events' ) );
		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: number of tables, 2: number of seats */
					__( 'Tables: %1$d, seats: %2$d.', 'skaut-dance-events' ),
					$template->layout->table_count(),
					$template->layout->seat_count()
				)
			)
		);
		// The editor script (ADR-0017) mounts here; the static preview is the fallback without JavaScript.
		printf(
			'<div id="sde-hall-editor" class="sde-hall-editor" data-template="%d" data-version="%d" data-name="%s" data-layout="%s">',
			absint( $id ),
			absint( $template->version ),
			esc_attr( $template->name ),
			esc_attr( $template->layout->to_json() )
		);
		echo Hall_Layout_Preview::render( $template->layout, $template->name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped inside the preview.
		echo '</div>';
		printf(
			'<p><a class="button" href="%s">%s</a> <a class="button" href="%s">%s</a> <a class="submitdelete" href="%s">%s</a></p>',
			esc_url( Hall_Template_Actions::link( Hall_Template_Actions::EXPORT, $id ) ),
			esc_html__( 'Export', 'skaut-dance-events' ),
			esc_url( Hall_Template_Actions::link( Hall_Template_Actions::DUPLICATE, $id ) ),
			esc_html__( 'Duplicate', 'skaut-dance-events' ),
			esc_url(
				self::url(
					array(
						'action'   => 'delete',
						'template' => $id,
					)
				)
			),
			esc_html__( 'Delete hall', 'skaut-dance-events' )
		);
	}

	/**
	 * Renders the delete confirmation.
	 *
	 * @param Hall_Template $template The template.
	 */
	private function render_delete( Hall_Template $template ): void {
		$id = null === $template->id ? 0 : $template->id->value();

		printf( '<h1>%s</h1>', esc_html__( 'Delete Hall', 'skaut-dance-events' ) );
		/* translators: %s: hall template name */
		printf( '<p>%s</p>', esc_html( sprintf( __( 'Do you really want to delete the hall "%s"? Events that already use it keep their own copy. This cannot be undone.', 'skaut-dance-events' ), $template->name ) ) );
		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( Hall_Template_Actions::DELETE ) );
		printf( '<input type="hidden" name="template" value="%d">', absint( $id ) );
		printf( '<input type="hidden" name="version" value="%d">', absint( $template->version ) );
		wp_nonce_field( Hall_Template_Actions::nonce_action( Hall_Template_Actions::DELETE, $id ) );
		submit_button( __( 'Delete', 'skaut-dance-events' ), 'delete', 'submit', false );
		printf(
			' <a class="button" href="%s">%s</a></form>',
			esc_url(
				self::url(
					array(
						'action'   => 'edit',
						'template' => $id,
					)
				)
			),
			esc_html__( 'Cancel', 'skaut-dance-events' )
		);
	}

	/**
	 * Renders the message or error from the URL, or the given error.
	 *
	 * @param string|null $error An error code overriding the URL.
	 */
	private function render_notice( ?string $error ): void {
		$error ??= $this->query( 'error' );
		$message = $this->query( 'message' );

		if ( '' !== $error ) {
			printf( '<div class="notice notice-error" role="alert"><p>%s</p></div>', esc_html( $this->error_message( $error ) ) );
		} elseif ( '' !== $message ) {
			$text = match ( $message ) {
				'created'    => __( 'Hall created.', 'skaut-dance-events' ),
				'updated'    => __( 'Hall updated.', 'skaut-dance-events' ),
				'duplicated' => __( 'Hall duplicated. You are editing the copy.', 'skaut-dance-events' ),
				'imported'   => __( 'Hall imported.', 'skaut-dance-events' ),
				'deleted'    => __( 'Hall deleted.', 'skaut-dance-events' ),
				default      => '',
			};

			if ( '' !== $text ) {
				printf( '<div class="notice notice-success" role="status"><p>%s</p></div>', esc_html( $text ) );
			}
		}
	}

	/**
	 * The translated message for an error code.
	 *
	 * @param string $error The error code.
	 */
	private function error_message( string $error ): string {
		$field = $this->field_label( $this->query( 'field', false ) );

		return match ( $error ) {
			/* translators: %s: field label or position in the layout */
			'required'           => sprintf( __( '%s is required.', 'skaut-dance-events' ), $field ),
			/* translators: %s: field label or position in the layout */
			'too_long'           => sprintf( __( '%s is too long.', 'skaut-dance-events' ), $field ),
			/* translators: %s: field label or position in the layout */
			'out_of_range'       => sprintf( __( '%s is out of the allowed range.', 'skaut-dance-events' ), $field ),
			/* translators: %s: position in the layout */
			'type'               => sprintf( __( '%s has a wrong type.', 'skaut-dance-events' ), $field ),
			/* translators: %s: position in the layout */
			'invalid_value'      => sprintf( __( '%s has an invalid value.', 'skaut-dance-events' ), $field ),
			/* translators: %s: position in the layout */
			'invalid_format'     => sprintf( __( '%s has an invalid format.', 'skaut-dance-events' ), $field ),
			/* translators: %s: position in the layout */
			'duplicate'          => sprintf( __( '%s is used more than once.', 'skaut-dance-events' ), $field ),
			/* translators: %s: position in the layout */
			'unknown_key'        => sprintf( __( '%s is not a known property.', 'skaut-dance-events' ), $field ),
			/* translators: %s: position in the layout */
			'unknown_type'       => sprintf( __( '%s is not a known object type.', 'skaut-dance-events' ), $field ),
			/* translators: %s: position in the layout */
			'all_disabled'       => sprintf( __( '%s disables every seat of the table.', 'skaut-dance-events' ), $field ),
			'too_many'           => sprintf(
				/* translators: %d: maximum number of objects */
				__( 'The layout has more than %d objects.', 'skaut-dance-events' ),
				Hall_Layout::MAX_OBJECTS
			),
			'unsupported_schema' => __( 'The layout was made for another version of the plugin.', 'skaut-dance-events' ),
			'unsupported_format' => __( 'The file is not a hall exported from this plugin.', 'skaut-dance-events' ),
			'invalid_json'       => __( 'The file is not valid JSON.', 'skaut-dance-events' ),
			'invalid_file'       => __( 'Only .json files can be imported.', 'skaut-dance-events' ),
			'too_large'          => __( 'The file is too large.', 'skaut-dance-events' ),
			'upload'             => __( 'The file could not be uploaded.', 'skaut-dance-events' ),
			'conflict'           => __( 'Someone else changed this hall in the meantime. Review the current values and try again.', 'skaut-dance-events' ),
			'not_found'          => __( 'The hall does not exist.', 'skaut-dance-events' ),
			default              => __( 'The request could not be processed.', 'skaut-dance-events' ),
		};
	}

	/**
	 * A readable label for a form field or a position in the layout document.
	 *
	 * @param string $field The field or document path, e.g. `objects.3.seats`.
	 */
	private function field_label( string $field ): string {
		return match ( $field ) {
			'name'        => __( 'Name', 'skaut-dance-events' ),
			'description' => __( 'Description', 'skaut-dance-events' ),
			'width'       => __( 'Width', 'skaut-dance-events' ),
			'height'      => __( 'Height', 'skaut-dance-events' ),
			''            => __( 'The layout', 'skaut-dance-events' ),
			/* translators: %s: position in the layout document, e.g. objects.3.seats */
			default       => sprintf( __( 'The layout item "%s"', 'skaut-dance-events' ), $field ),
		};
	}

	/**
	 * The form values: rejected input kept from the last attempt, the stored template, or defaults.
	 *
	 * @param Hall_Template|null $template The template, or null for a new one.
	 *
	 * @return array<string, string>
	 */
	private function form_values( ?Hall_Template $template ): array {
		$key  = Hall_Template_Actions::FORM_TRANSIENT . get_current_user_id();
		$kept = get_transient( $key );

		if ( is_array( $kept ) && '' !== $this->query( 'error' ) ) {
			delete_transient( $key );
			$values = array();

			foreach ( Hall_Template_Actions::FIELDS as $field ) {
				$values[ $field ] = is_string( $kept[ $field ] ?? null ) ? $kept[ $field ] : '';
			}

			return $values;
		}

		if ( null === $template ) {
			return array_merge( array_fill_keys( Hall_Template_Actions::FIELDS, '' ), self::DEFAULT_SIZE );
		}

		return array(
			'name'        => $template->name,
			'description' => $template->description,
			'width'       => (string) $template->layout->width(),
			'height'      => (string) $template->layout->height(),
		);
	}

	/**
	 * The template named in the URL, if it exists on the current site.
	 */
	private function requested_template(): ?Hall_Template {
		$id = absint( $this->query( 'template' ) );

		return 0 === $id ? null : $this->templates->find( new Hall_Template_Id( $id ) );
	}

	/**
	 * A sanitized query argument of this read-only view.
	 *
	 * @param string $name The argument.
	 * @param bool   $key  Whether to sanitize as a key; otherwise as text (document paths contain dots).
	 */
	private function query( string $name, bool $key = true ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state; changes go through Hall_Template_Actions with nonces.
		$value = isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';

		return $key ? sanitize_key( $value ) : $value;
	}
}
