<?php
/**
 * Contains the Role_Installer class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Lifecycle;

use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Roles;

/**
 * Installs the plugin roles and capabilities on the current site; roles are stored per site (ADR-0013).
 */
final class Role_Installer implements Site_Provisioner {

	public const VERSION_OPTION = 'skaut_dance_events_roles_version';

	/**
	 * Installs or updates the roles on the current site. Idempotent.
	 */
	public function provision(): void {
		foreach ( Roles::matrix() as $slug => $capabilities ) {
			$granted = array_map( static fn ( Capability $capability ): string => $capability->value, $capabilities );
			$role    = get_role( $slug );

			if ( null === $role ) {
				if ( Roles::ADMINISTRATOR !== $slug ) {
					add_role( $slug, Roles::PLUGIN_ROLES[ $slug ], array_fill_keys( array_merge( array( 'read' ), $granted ), true ) );
				}

				continue;
			}

			foreach ( Capability::cases() as $capability ) {
				if ( in_array( $capability->value, $granted, true ) ) {
					$role->add_cap( $capability->value );
				} elseif ( $role->has_cap( $capability->value ) ) {
					$role->remove_cap( $capability->value );
				}
			}
		}

		update_option( self::VERSION_OPTION, Roles::VERSION, true );
	}

	/**
	 * Updates the roles when the matrix changed since they were installed (lazy check on every request).
	 */
	public function maybe_provision(): void {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) < Roles::VERSION ) {
			$this->provision();
		}
	}

	/**
	 * Removes the plugin roles and all plugin capabilities from the current site.
	 */
	public function uninstall(): void {
		foreach ( array_keys( Roles::PLUGIN_ROLES ) as $slug ) {
			remove_role( $slug );
		}

		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( Capability::cases() as $capability ) {
				if ( $role->has_cap( $capability->value ) ) {
					$role->remove_cap( $capability->value );
				}
			}
		}

		delete_option( self::VERSION_OPTION );
	}
}
