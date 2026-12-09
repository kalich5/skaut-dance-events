<?php
/**
 * Contains the Capability enum.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application;

/**
 * The plugin's capabilities (requirement 12, ADR-0013).
 */
enum Capability: string {

	case Manage_Events       = 'sd_manage_events';
	case Manage_Halls        = 'sd_manage_halls';
	case Manage_Ticket_Types = 'sd_manage_ticket_types';
	case Manage_Orders       = 'sd_manage_orders';
	case Manage_Payments     = 'sd_manage_payments';
	case Manage_Checkin      = 'sd_manage_checkin';
	case View_Reports        = 'sd_view_reports';
	case Export_Data         = 'sd_export_data';
	case Manage_Settings     = 'sd_manage_settings';
}
