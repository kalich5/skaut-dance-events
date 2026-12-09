<?php
/**
 * Contains the Roles class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application;

/**
 * The role → capability matrix (requirement 12, ADR-0013).
 */
final class Roles {

	/**
	 * Bump whenever the matrix changes, so every site updates its roles lazily.
	 */
	public const VERSION = 1;

	public const ADMINISTRATOR = 'administrator';

	/**
	 * The plugin's own roles and their display names.
	 */
	public const PLUGIN_ROLES = array(
		'sd_event_manager'   => 'Event Manager',
		'sd_payment_manager' => 'Payment Manager',
		'sd_checkin_manager' => 'Check-in Manager',
		'sd_viewer'          => 'Viewer',
	);

	/**
	 * The plugin capabilities of each role, including the WordPress administrator.
	 *
	 * @return array<string, list<Capability>>
	 */
	public static function matrix(): array {
		return array(
			self::ADMINISTRATOR  => Capability::cases(),
			'sd_event_manager'   => array(
				Capability::Manage_Events,
				Capability::Manage_Halls,
				Capability::Manage_Ticket_Types,
				Capability::Manage_Orders,
				Capability::Manage_Payments,
				Capability::Manage_Checkin,
				Capability::View_Reports,
				Capability::Export_Data,
			),
			'sd_payment_manager' => array(
				Capability::Manage_Orders,
				Capability::Manage_Payments,
				Capability::View_Reports,
				Capability::Export_Data,
			),
			'sd_checkin_manager' => array(
				Capability::Manage_Checkin,
			),
			'sd_viewer'          => array(
				Capability::View_Reports,
			),
		);
	}
}
