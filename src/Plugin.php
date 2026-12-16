<?php
/**
 * Contains the Plugin class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events;

use SkautDance\Events\Admin\Admin_Hooks;
use SkautDance\Events\Frontend\Hall_Map_Block;
use SkautDance\Events\Frontend\Order_Block;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\Rest\Checkin_Controller;
use SkautDance\Events\Infrastructure\Rest\Hall_Layout_Controller;
use SkautDance\Events\Infrastructure\Rest\Public_Hall_Controller;
use SkautDance\Events\Infrastructure\Rest\Reservation_Controller;
use SkautDance\Events\Infrastructure\WordPress\Email_Sender;
use SkautDance\Events\Infrastructure\WordPress\Order_Expiry;
use SkautDance\Events\Infrastructure\WordPress\Reservation_Cleanup;
use SkautDance\Events\Lifecycle\Activator;
use SkautDance\Events\Lifecycle\Deactivator;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Lifecycle\Site_Tables;

/**
 * The single entry point of the plugin: wires everything to WordPress hooks.
 */
final class Plugin {

	public const VERSION = '0.1.0';

	public const TEXT_DOMAIN = 'skaut-dance-events';

	/**
	 * Constructs the plugin.
	 *
	 * @param string                 $file           The absolute path of the main plugin file.
	 * @param Hooks                  $hooks          The hook registrar.
	 * @param Activator              $activator      Handles activation and site provisioning.
	 * @param Deactivator            $deactivator    Handles deactivation.
	 * @param Migrator               $migrator       Migrates the current site's tables.
	 * @param Site_Tables            $site_tables    Drops the plugin's tables with a deleted site.
	 * @param Role_Installer         $role_installer Keeps the roles of the current site up to date.
	 * @param Admin_Hooks            $admin          Registers the admin menu, settings and notices.
	 * @param Hall_Layout_Controller $rest   Registers the REST routes.
	 * @param Hall_Map_Block         $frontend Registers the public blocks.
	 * @param Order_Block            $order_page Registers the guest order block.
	 * @param Public_Hall_Controller $public_rest Registers the public REST routes.
	 * @param Reservation_Controller $reservations Registers the reservation REST routes.
	 * @param Reservation_Cleanup    $cleanup     Schedules the cleanup of expired reservations.
	 * @param Order_Expiry           $expiry      Schedules the expiry of unpaid orders.
	 * @param Email_Sender           $emails      Sends the queued customer emails.
	 * @param Checkin_Controller     $checkin     Registers the scanning REST routes.
	 */
	public function __construct(
		private readonly string $file,
		private readonly Hooks $hooks,
		private readonly Activator $activator,
		private readonly Deactivator $deactivator,
		private readonly Migrator $migrator,
		private readonly Site_Tables $site_tables,
		private readonly Role_Installer $role_installer,
		private readonly Admin_Hooks $admin,
		private readonly Hall_Layout_Controller $rest,
		private readonly Hall_Map_Block $frontend,
		private readonly Order_Block $order_page,
		private readonly Public_Hall_Controller $public_rest,
		private readonly Reservation_Controller $reservations,
		private readonly Reservation_Cleanup $cleanup,
		private readonly Order_Expiry $expiry,
		private readonly Email_Sender $emails,
		private readonly Checkin_Controller $checkin
	) {}

	/**
	 * Registers all hooks of the plugin.
	 */
	public function register(): void {
		$this->hooks->on_activation( $this->file, array( $this->activator, 'activate' ) );
		$this->hooks->on_deactivation( $this->file, array( $this->deactivator, 'deactivate' ) );
		// Priority 200: after WordPress core has finished initializing the new site.
		$this->hooks->add_action( 'wp_initialize_site', array( $this->activator, 'provision_new_site' ), 200 );
		$this->hooks->add_filter( 'wpmu_drop_tables', array( $this->site_tables, 'add_to_dropped_tables' ), 10, 2 );
		// Lazy check: migrates the current site if it is behind, e.g. after a plugin update.
		$this->hooks->add_action( 'plugins_loaded', array( $this->migrator, 'migrate' ) );
		$this->hooks->add_action( 'plugins_loaded', array( $this->role_installer, 'maybe_provision' ) );
		$this->hooks->add_action( 'init', array( $this, 'load_textdomain' ) );
		$this->admin->register( $this->hooks );
		$this->rest->register( $this->hooks );
		$this->frontend->register( $this->hooks );
		$this->order_page->register( $this->hooks );
		$this->public_rest->register( $this->hooks );
		$this->reservations->register( $this->hooks );
		$this->cleanup->register( $this->hooks );
		$this->expiry->register( $this->hooks );
		$this->emails->register( $this->hooks );
		$this->checkin->register( $this->hooks );
	}

	/**
	 * Loads the translations bundled with the plugin.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( self::TEXT_DOMAIN, false, dirname( plugin_basename( $this->file ) ) . '/languages' );
	}
}
