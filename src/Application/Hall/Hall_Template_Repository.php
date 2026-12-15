<?php
/**
 * Contains the Hall_Template_Repository interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Hall;

use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Domain\Hall\Hall_Template;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;

/**
 * Stores the hall templates of the current site.
 */
interface Hall_Template_Repository {

	/**
	 * The template with an ID, or null when the current site has none.
	 *
	 * @param Hall_Template_Id $id The ID.
	 */
	public function find( Hall_Template_Id $id ): ?Hall_Template;

	/**
	 * A page of templates by name.
	 *
	 * @param int $page     The page, starting at 1.
	 * @param int $per_page The page size.
	 *
	 * @return list<Hall_Template>
	 */
	public function list( int $page, int $per_page ): array;

	/**
	 * The number of templates.
	 */
	public function count(): int;

	/**
	 * Stores a new template.
	 *
	 * @param Hall_Template $template The template without an ID.
	 */
	public function insert( Hall_Template $template ): Hall_Template_Id;

	/**
	 * Stores a changed template and increments its version.
	 *
	 * @param Hall_Template $template The template with the version it was loaded with.
	 *
	 * @throws Concurrent_Modification If the stored version differs.
	 */
	public function update( Hall_Template $template ): void;

	/**
	 * Deletes a template.
	 *
	 * @param Hall_Template $template The template with the version it was loaded with.
	 *
	 * @throws Concurrent_Modification If the stored version differs.
	 */
	public function delete( Hall_Template $template ): void;
}
