<?php
/**
 * Contains the In_Memory_Hall_Template_Repository class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Hall;

use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Hall\Hall_Template_Repository;
use SkautDance\Events\Domain\Hall\Hall_Template;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;

/**
 * A hall template repository in memory with the same versioning contract as the database one.
 */
final class In_Memory_Hall_Template_Repository implements Hall_Template_Repository {

	/**
	 * The stored templates by ID.
	 *
	 * @var array<int, Hall_Template>
	 */
	public array $templates = array();

	/**
	 * The last assigned ID.
	 *
	 * @var int
	 */
	private int $last_id = 0;

	/**
	 * Finds a template.
	 *
	 * @param Hall_Template_Id $id The ID.
	 */
	public function find( Hall_Template_Id $id ): ?Hall_Template {
		return $this->templates[ $id->value() ] ?? null;
	}

	/**
	 * Lists templates.
	 *
	 * @param int $page     The page.
	 * @param int $per_page The page size.
	 *
	 * @return list<Hall_Template>
	 */
	public function list( int $page, int $per_page ): array {
		return array_slice( array_values( $this->templates ), ( $page - 1 ) * $per_page, $per_page );
	}

	/**
	 * Counts templates.
	 */
	public function count(): int {
		return count( $this->templates );
	}

	/**
	 * Stores a new template.
	 *
	 * @param Hall_Template $template The template.
	 */
	public function insert( Hall_Template $template ): Hall_Template_Id {
		$id                              = new Hall_Template_Id( ++$this->last_id );
		$this->templates[ $id->value() ] = $this->copy( $id, $template, $template->version );

		return $id;
	}

	/**
	 * Stores a changed template.
	 *
	 * @param Hall_Template $template The template.
	 *
	 * @throws Concurrent_Modification If the version differs.
	 */
	public function update( Hall_Template $template ): void {
		$id                     = $this->stored( $template );
		$this->templates[ $id ] = $this->copy( new Hall_Template_Id( $id ), $template, $template->version + 1 );
	}

	/**
	 * Deletes a template.
	 *
	 * @param Hall_Template $template The template.
	 *
	 * @throws Concurrent_Modification If the version differs.
	 */
	public function delete( Hall_Template $template ): void {
		unset( $this->templates[ $this->stored( $template ) ] );
	}

	/**
	 * A template with another ID and version.
	 *
	 * @param Hall_Template_Id $id       The ID.
	 * @param Hall_Template    $template The template.
	 * @param int              $version  The version.
	 */
	private function copy( Hall_Template_Id $id, Hall_Template $template, int $version ): Hall_Template {
		return new Hall_Template( $id, $template->name, $template->description, $template->layout, $version, $template->created_at, $template->updated_at );
	}

	/**
	 * The ID of the stored template with the same version.
	 *
	 * @param Hall_Template $template The template.
	 *
	 * @throws Concurrent_Modification If there is none.
	 */
	private function stored( Hall_Template $template ): int {
		$stored = null === $template->id ? null : $this->find( $template->id );

		if ( null === $stored || $stored->version !== $template->version ) {
			throw new Concurrent_Modification( 'Changed.' );
		}

		return $template->id->value();
	}
}
