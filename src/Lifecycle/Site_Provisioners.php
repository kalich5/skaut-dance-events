<?php
/**
 * Contains the Site_Provisioners class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Lifecycle;

/**
 * Runs several provisioners in order, e.g. the schema and the roles.
 */
final class Site_Provisioners implements Site_Provisioner {

	/**
	 * The provisioners.
	 *
	 * @var list<Site_Provisioner>
	 */
	private readonly array $provisioners;

	/**
	 * Constructs the composite.
	 *
	 * @param Site_Provisioner ...$provisioners The provisioners, in order.
	 */
	public function __construct( Site_Provisioner ...$provisioners ) {
		$this->provisioners = array_values( $provisioners );
	}

	/**
	 * Provisions the current site with every provisioner.
	 */
	public function provision(): void {
		foreach ( $this->provisioners as $provisioner ) {
			$provisioner->provision();
		}
	}
}
