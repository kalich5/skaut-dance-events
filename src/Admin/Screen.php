<?php
/**
 * Contains the Screen interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Application\Capability;

/**
 * One admin screen of the plugin.
 */
interface Screen {

	/**
	 * The page slug, e.g. `skaut-dance-events-settings`.
	 *
	 * @return non-falsy-string
	 */
	public function slug(): string;

	/**
	 * The translated page and menu title.
	 */
	public function title(): string;

	/**
	 * The capability required to open the screen.
	 */
	public function capability(): Capability;

	/**
	 * Renders the screen. Must check the capability itself and escape all output.
	 */
	public function render(): void;
}
