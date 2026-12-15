<?php
/**
 * Contains the Schema_Site_Provisioner class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Lifecycle;

use SkautDance\Events\Infrastructure\Database\Migrator;

/**
 * Provisions a site by migrating its tables to the newest schema.
 */
final class Schema_Site_Provisioner implements Site_Provisioner {

	/**
	 * Constructs the provisioner.
	 *
	 * @param Migrator $migrator The migrator.
	 */
	public function __construct( private readonly Migrator $migrator ) {}

	/**
	 * Migrates the current site. A failure is recorded by the migrator and retried by the lazy check.
	 */
	public function provision(): void {
		$this->migrator->migrate();
	}
}
