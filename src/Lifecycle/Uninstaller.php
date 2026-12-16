<?php
/**
 * Contains the Uninstaller class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Lifecycle;

use SkautDance\Events\Admin\Payment_Actions;
use SkautDance\Events\Application\Email\Email_Type;
use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\Database\Table_Names;
use SkautDance\Events\Infrastructure\WordPress\Email_Sender;
use SkautDance\Events\Infrastructure\WordPress\Email_Templates;
use SkautDance\Events\Infrastructure\WordPress\Export_Log;
use SkautDance\Events\Infrastructure\WordPress\Order_Expiry;
use SkautDance\Events\Infrastructure\WordPress\Order_Link;
use SkautDance\Events\Infrastructure\WordPress\Reservation_Cleanup;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Payee_Settings;

/**
 * Removes the plugin's roles and options, and its tables only on an explicit per-site setting (ADR-0011, ADR-0013).
 */
final class Uninstaller {

	public const DELETE_DATA_OPTION = 'skaut_dance_events_delete_data_on_uninstall';

	/**
	 * Constructs the uninstaller.
	 *
	 * @param Migrations     $migrations     The migrations, which know the plugin's tables.
	 * @param Role_Installer $role_installer Removes the plugin roles and capabilities.
	 */
	public function __construct(
		private readonly Migrations $migrations,
		private readonly Role_Installer $role_installer
	) {}

	/**
	 * Uninstalls the plugin from the site, or from every site of a network.
	 */
	public function uninstall(): void {
		if ( ! is_multisite() ) {
			$this->uninstall_site();

			return;
		}

		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );

			try {
				$this->uninstall_site();
			} finally {
				restore_current_blog();
			}
		}
	}

	/**
	 * Uninstalls the plugin from the current site.
	 */
	private function uninstall_site(): void {
		Reservation_Cleanup::unschedule();
		Order_Expiry::unschedule();
		Email_Sender::unschedule();
		delete_option( Migrator::LOCK_OPTION );
		delete_option( Migrator::ERROR_OPTION );
		$this->role_installer->uninstall();

		if ( ! (bool) get_option( self::DELETE_DATA_OPTION, false ) ) {
			// Tables are kept, so the schema version stays for a later reinstall.
			return;
		}

		global $wpdb;

		$names = new Table_Names( $wpdb->prefix );

		foreach ( $this->migrations->tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated table name from Table_Names.
			$wpdb->query( "DROP TABLE IF EXISTS `{$names->get( $table )}`" );
		}

		delete_option( Migrator::VERSION_OPTION );
		delete_option( self::DELETE_DATA_OPTION );
		delete_option( WordPress_Payee_Settings::ACCOUNT_OPTION );
		delete_option( WordPress_Payee_Settings::HOLDER_OPTION );
		delete_option( Payment_Actions::MAPPING_OPTION );
		delete_option( Order_Link::PAGE_OPTION );
		delete_option( Export_Log::OPTION );
		delete_option( Email_Templates::SENDER_NAME_OPTION );
		delete_option( Email_Templates::SENDER_EMAIL_OPTION );

		foreach ( Email_Type::cases() as $type ) {
			delete_option( Email_Templates::option( $type, 'subject' ) );
			delete_option( Email_Templates::option( $type, 'body' ) );
		}
	}
}
