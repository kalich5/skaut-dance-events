<?php
/**
 * Contains the Hall_Template_Service class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Hall;

use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Hall\Hall_Template;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;
use SkautDance\Events\Domain\Hall\Invalid_Hall_Layout;
use SkautDance\Events\Domain\Hall\Invalid_Hall_Template;

/**
 * Hall template use cases. Callers check capabilities; this class enforces the business rules.
 */
final class Hall_Template_Service {

	/**
	 * The `format` value of exported files.
	 */
	public const EXPORT_FORMAT = 'skaut-dance-events/hall-template';

	/**
	 * Constructs the service.
	 *
	 * @param Hall_Template_Repository $templates The templates of the current site.
	 * @param Clock                    $clock     The clock.
	 */
	public function __construct( private readonly Hall_Template_Repository $templates, private readonly Clock $clock ) {}

	/**
	 * Creates a template with an empty layout.
	 *
	 * @param string $name        The name.
	 * @param string $description The description.
	 * @param int    $width       The canvas width.
	 * @param int    $height      The canvas height.
	 *
	 * @throws Invalid_Hall_Template If the name or description is invalid.
	 * @throws Invalid_Hall_Layout If the size is out of range.
	 */
	public function create( string $name, string $description, int $width, int $height ): Hall_Template_Id {
		return $this->templates->insert( Hall_Template::create( $name, $description, Hall_Layout::empty( $width, $height ), $this->clock->now() ) );
	}

	/**
	 * Changes the name, description and canvas size.
	 *
	 * @param Hall_Template_Id $id          The template.
	 * @param int              $version     The version the editor loaded.
	 * @param string           $name        The name.
	 * @param string           $description The description.
	 * @param int              $width       The canvas width.
	 * @param int              $height      The canvas height.
	 *
	 * @throws Not_Found If the template does not exist.
	 * @throws Concurrent_Modification If the template changed in the meantime.
	 * @throws Invalid_Hall_Template If the name or description is invalid.
	 * @throws Invalid_Hall_Layout If the size is out of range or an object no longer fits.
	 */
	public function update( Hall_Template_Id $id, int $version, string $name, string $description, int $width, int $height ): void {
		$template = $this->load( $id, $version );
		$layout   = $template->layout->with_size( $width, $height );

		$this->templates->update( $template->with_details( $name, $description, $layout, $this->clock->now() ) );
	}

	/**
	 * Replaces the layout (the visual editor, phase 07).
	 *
	 * @param Hall_Template_Id $id      The template.
	 * @param int              $version The version the editor loaded.
	 * @param Hall_Layout      $layout  The validated layout.
	 *
	 * @throws Not_Found If the template does not exist.
	 * @throws Concurrent_Modification If the template changed in the meantime.
	 */
	public function replace_layout( Hall_Template_Id $id, int $version, Hall_Layout $layout ): void {
		$template = $this->load( $id, $version );

		$this->templates->update( $template->with_details( $template->name, $template->description, $layout, $this->clock->now() ) );
	}

	/**
	 * Copies a template under a new name.
	 *
	 * @param Hall_Template_Id $id   The template.
	 * @param string           $name The name of the copy.
	 *
	 * @throws Not_Found If the template does not exist.
	 * @throws Invalid_Hall_Template If the name is invalid.
	 */
	public function duplicate( Hall_Template_Id $id, string $name ): Hall_Template_Id {
		return $this->templates->insert( $this->get( $id )->duplicate( $name, $this->clock->now() ) );
	}

	/**
	 * Deletes a template; events keep their own snapshot.
	 *
	 * @param Hall_Template_Id $id      The template.
	 * @param int              $version The version the editor loaded.
	 *
	 * @throws Not_Found If the template does not exist.
	 * @throws Concurrent_Modification If the template changed in the meantime.
	 */
	public function delete( Hall_Template_Id $id, int $version ): void {
		$this->templates->delete( $this->load( $id, $version ) );
	}

	/**
	 * Creates a template from an exported file or a bare layout document.
	 *
	 * @param string $json          The file content.
	 * @param string $fallback_name The name when the file has none, e.g. the file name.
	 *
	 * @throws Invalid_Hall_Layout If the file or its layout is invalid (also Invalid_Hall_Template for an invalid name or description).
	 */
	public function import( string $json, string $fallback_name ): Hall_Template_Id {
		$data        = Hall_Layout::decode( $json );
		$name        = $fallback_name;
		$description = '';

		if ( is_array( $data ) && array_key_exists( 'format', $data ) ) {
			if ( self::EXPORT_FORMAT !== $data['format'] || 1 !== ( $data['version'] ?? null ) ) {
				throw new Invalid_Hall_Layout( 'format', 'unsupported_format' );
			}

			$name        = is_string( $data['name'] ?? null ) && '' !== trim( $data['name'] ) ? $data['name'] : $fallback_name;
			$description = is_string( $data['description'] ?? null ) ? $data['description'] : '';
			$data        = $data['layout'] ?? null;
		}

		return $this->templates->insert( Hall_Template::create( $name, $description, Hall_Layout::from_array( $data ), $this->clock->now() ) );
	}

	/**
	 * A template as an export file.
	 *
	 * @param Hall_Template_Id $id The template.
	 *
	 * @throws Not_Found If the template does not exist.
	 */
	public function export( Hall_Template_Id $id ): string {
		$template = $this->get( $id );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Application code without WordPress; validated data.
		return (string) json_encode(
			array(
				'format'      => self::EXPORT_FORMAT,
				'version'     => 1,
				'name'        => $template->name,
				'description' => $template->description,
				'layout'      => $template->layout->to_array(),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
	}

	/**
	 * Loads a template.
	 *
	 * @param Hall_Template_Id $id The template.
	 *
	 * @throws Not_Found If the template does not exist.
	 */
	public function get( Hall_Template_Id $id ): Hall_Template {
		$template = $this->templates->find( $id );

		if ( null === $template ) {
			throw new Not_Found( 'Hall template not found.' );
		}

		return $template;
	}

	/**
	 * Loads a template and checks that it is the version the editor saw.
	 *
	 * @param Hall_Template_Id $id      The template.
	 * @param int              $version The expected version.
	 *
	 * @throws Not_Found If the template does not exist.
	 * @throws Concurrent_Modification If the version differs.
	 */
	private function load( Hall_Template_Id $id, int $version ): Hall_Template {
		$template = $this->templates->find( $id );

		if ( null === $template ) {
			throw new Not_Found( 'Hall template not found.' );
		}

		if ( $template->version !== $version ) {
			throw new Concurrent_Modification( 'The hall template was changed in the meantime.' );
		}

		return $template;
	}
}
