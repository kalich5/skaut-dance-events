<?php
/**
 * Contains the Admin_Hooks class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Hooks;

/**
 * Wires the admin menu, settings and notices to WordPress.
 */
final class Admin_Hooks {

	/**
	 * Constructs the wiring.
	 *
	 * @param Menu                   $menu     The admin menu.
	 * @param Settings_Screen        $settings The settings screen.
	 * @param Migration_Error_Notice $notice   The migration error notice.
	 * @param Event_Actions          $events   The event form handlers.
	 * @param Hall_Template_Actions  $halls    The hall template handlers.
	 * @param Event_Hall_Actions     $event_halls The event hall handlers.
	 * @param Ticket_Type_Actions    $tickets  The ticket type handlers.
	 * @param Hall_Editor_Assets     $editor   The hall editor scripts.
	 * @param Payment_Actions        $payments The statement import handlers.
	 * @param Order_Actions          $orders   The order handlers.
	 * @param Export_Actions         $exports  The CSV exports.
	 * @param Checkin_Actions        $checkins The check-in buttons.
	 * @param Privacy_Actions        $privacy  The anonymization buttons.
	 * @param Privacy_Tools          $tools    The personal data exporter, eraser and policy text.
	 * @param Demo_Actions           $demo     The demo data buttons.
	 */
	public function __construct(
		private readonly Menu $menu,
		private readonly Settings_Screen $settings,
		private readonly Migration_Error_Notice $notice,
		private readonly Event_Actions $events,
		private readonly Hall_Template_Actions $halls,
		private readonly Event_Hall_Actions $event_halls,
		private readonly Ticket_Type_Actions $tickets,
		private readonly Hall_Editor_Assets $editor,
		private readonly Payment_Actions $payments,
		private readonly Order_Actions $orders,
		private readonly Export_Actions $exports,
		private readonly Checkin_Actions $checkins,
		private readonly Privacy_Actions $privacy,
		private readonly Privacy_Tools $tools,
		private readonly Demo_Actions $demo
	) {}

	/**
	 * Registers the admin hooks.
	 *
	 * @param Hooks $hooks The hook registrar.
	 */
	public function register( Hooks $hooks ): void {
		$hooks->add_action( 'admin_menu', array( $this->menu, 'register' ) );
		$hooks->add_action( 'admin_init', array( $this->settings, 'register_settings' ) );
		$hooks->add_filter( 'option_page_capability_' . Settings_Screen::OPTION_GROUP, array( $this->settings, 'option_page_capability' ) );
		$hooks->add_action( 'admin_notices', array( $this->notice, 'render' ) );
		$hooks->add_action( 'admin_post_' . Event_Actions::SAVE, array( $this->events, 'handle_save' ) );
		$hooks->add_action( 'admin_post_' . Event_Actions::STATUS, array( $this->events, 'handle_status' ) );
		$hooks->add_action( 'admin_post_' . Event_Actions::DELETE, array( $this->events, 'handle_delete' ) );
		$hooks->add_action( 'admin_post_' . Hall_Template_Actions::SAVE, array( $this->halls, 'handle_save' ) );
		$hooks->add_action( 'admin_post_' . Hall_Template_Actions::DUPLICATE, array( $this->halls, 'handle_duplicate' ) );
		$hooks->add_action( 'admin_post_' . Hall_Template_Actions::DELETE, array( $this->halls, 'handle_delete' ) );
		$hooks->add_action( 'admin_post_' . Hall_Template_Actions::IMPORT, array( $this->halls, 'handle_import' ) );
		$hooks->add_action( 'admin_post_' . Hall_Template_Actions::EXPORT, array( $this->halls, 'handle_export' ) );
		$hooks->add_action( 'admin_post_' . Event_Hall_Actions::ASSIGN, array( $this->event_halls, 'handle_assign' ) );
		$hooks->add_action( 'admin_post_' . Event_Hall_Actions::REMOVE, array( $this->event_halls, 'handle_remove' ) );
		$hooks->add_action( 'admin_post_' . Ticket_Type_Actions::SAVE, array( $this->tickets, 'handle_save' ) );
		$hooks->add_action( 'admin_post_' . Ticket_Type_Actions::DELETE, array( $this->tickets, 'handle_delete' ) );
		$hooks->add_action( 'admin_post_' . Ticket_Type_Actions::ASSIGN, array( $this->tickets, 'handle_assign' ) );
		$hooks->add_action( 'admin_post_' . Payment_Actions::UPLOAD, array( $this->payments, 'handle_upload' ) );
		$hooks->add_action( 'admin_post_' . Payment_Actions::CONFIRM, array( $this->payments, 'handle_confirm' ) );
		$hooks->add_action( 'admin_post_' . Payment_Actions::MAPPING, array( $this->payments, 'handle_mapping' ) );
		$hooks->add_action( 'admin_post_' . Payment_Actions::MATCH, array( $this->payments, 'handle_match' ) );
		$hooks->add_action( 'admin_post_' . Payment_Actions::REVIEW, array( $this->payments, 'handle_review' ) );
		$hooks->add_action( 'admin_post_' . Order_Actions::ACTION, array( $this->orders, 'handle' ) );
		$hooks->add_action( 'admin_post_' . Export_Actions::ACTION, array( $this->exports, 'handle' ) );
		$hooks->add_action( 'admin_post_' . Checkin_Actions::ACTION, array( $this->checkins, 'handle' ) );
		$hooks->add_action( 'admin_post_' . Privacy_Actions::ACTION, array( $this->privacy, 'handle' ) );
		$hooks->add_action( 'admin_post_' . Demo_Actions::ACTION, array( $this->demo, 'handle' ) );
		$hooks->add_filter( 'wp_privacy_personal_data_exporters', array( $this->tools, 'exporters' ) );
		$hooks->add_filter( 'wp_privacy_personal_data_erasers', array( $this->tools, 'erasers' ) );
		$hooks->add_action( 'admin_init', array( $this->tools, 'policy' ) );
		$hooks->add_action( 'admin_enqueue_scripts', array( $this->editor, 'enqueue' ) );
	}
}
