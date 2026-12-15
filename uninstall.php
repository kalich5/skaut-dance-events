<?php
/**
 * Runs when the plugin is deleted.
 *
 * Tables are dropped only on sites where the option to delete data on uninstall is set (ADR-0011).
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Lifecycle\Uninstaller;

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/autoload.php';

( new Uninstaller( Migrations::shipped(), new Role_Installer() ) )->uninstall();
