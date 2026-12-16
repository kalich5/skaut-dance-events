<?php
/**
 * Contains the Capability_Matrix_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use ReflectionClass;
use SkautDance\Events\Admin\Checkin_Actions;
use SkautDance\Events\Admin\Event_Actions;
use SkautDance\Events\Admin\Event_Hall_Actions;
use SkautDance\Events\Admin\Export_Actions;
use SkautDance\Events\Admin\Hall_Template_Actions;
use SkautDance\Events\Admin\Order_Actions;
use SkautDance\Events\Admin\Payment_Actions;
use SkautDance\Events\Admin\Privacy_Actions;
use SkautDance\Events\Admin\Ticket_Type_Actions;
use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Roles;
use SkautDance\Events\Infrastructure\Rest\Hall_Layout_Controller;
use SkautDance\Events\Lifecycle\Role_Installer;
use WP_UnitTestCase;
use WPDieException;

/**
 * Every admin action, the exports and the protected REST routes against every role (requirement 12, ADR-0038).
 * The expected capabilities come from the requirement, not from the code under test.
 *
 * @covers \SkautDance\Events\Admin\Checkin_Actions
 * @covers \SkautDance\Events\Admin\Event_Actions
 * @covers \SkautDance\Events\Admin\Event_Hall_Actions
 * @covers \SkautDance\Events\Admin\Export_Actions
 * @covers \SkautDance\Events\Admin\Hall_Template_Actions
 * @covers \SkautDance\Events\Admin\Order_Actions
 * @covers \SkautDance\Events\Admin\Payment_Actions
 * @covers \SkautDance\Events\Admin\Privacy_Actions
 * @covers \SkautDance\Events\Admin\Ticket_Type_Actions
 * @covers \SkautDance\Events\Infrastructure\Rest\Hall_Layout_Controller
 */
final class Capability_Matrix_Test extends WP_UnitTestCase {

	/**
	 * Installs the plugin roles.
	 */
	public function set_up(): void {
		parent::set_up();
		( new Role_Installer() )->provision();
	}

	/**
	 * Removes the plugin roles.
	 */
	public function tear_down(): void {
		( new Role_Installer() )->uninstall();
		parent::tear_down();
	}

	/**
	 * Each role is refused exactly the actions it lacks the capability for; a role with it gets past the
	 * capability check (and then fails on the missing nonce).
	 */
	public function test_matrix(): void {
		$file  = array(
			'name'  => '',
			'path'  => '',
			'size'  => 0,
			'error' => UPLOAD_ERR_NO_FILE,
		);
		$roles = Roles::matrix() + array( 'subscriber' => array() );

		foreach ( $roles as $role => $capabilities ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

			foreach ( $this->actions( $file ) as $name => [ $capability, $action ] ) {
				$allowed = in_array( $capability, $capabilities, true );
				$this->assertSame( ! $allowed, $this->refused( $action ), "{$role} – {$name}" );
			}

			$this->assertSame( in_array( Capability::Manage_Halls, $capabilities, true ), $this->bare( Hall_Layout_Controller::class )->can_manage(), "{$role} – hall layout REST" );
		}
	}

	/**
	 * The actions with the capability the requirement gives them.
	 *
	 * @param array{name: string, path: string, size: int, error: int} $file An empty upload.
	 *
	 * @return array<string, array{Capability, callable(): mixed}>
	 */
	private function actions( array $file ): array {
		$events  = $this->bare( Event_Actions::class );
		$halls   = $this->bare( Event_Hall_Actions::class );
		$types   = $this->bare( Ticket_Type_Actions::class );
		$tmpl    = $this->bare( Hall_Template_Actions::class );
		$orders  = $this->bare( Order_Actions::class );
		$pay     = $this->bare( Payment_Actions::class );
		$checkin = $this->bare( Checkin_Actions::class );
		$export  = $this->bare( Export_Actions::class );
		$privacy = $this->bare( Privacy_Actions::class );

		return array(
			'event save'         => array( Capability::Manage_Events, fn () => $events->save( array() ) ),
			'event status'       => array( Capability::Manage_Events, fn () => $events->change_status( array() ) ),
			'event delete'       => array( Capability::Manage_Events, fn () => $events->delete( array() ) ),
			'event hall assign'  => array( Capability::Manage_Events, fn () => $halls->assign( array() ) ),
			'event hall remove'  => array( Capability::Manage_Events, fn () => $halls->remove( array() ) ),
			'ticket type save'   => array( Capability::Manage_Ticket_Types, fn () => $types->save( array() ) ),
			'ticket type delete' => array( Capability::Manage_Ticket_Types, fn () => $types->delete( array() ) ),
			'ticket type assign' => array( Capability::Manage_Ticket_Types, fn () => $types->assign( array() ) ),
			'hall save'          => array( Capability::Manage_Halls, fn () => $tmpl->save( array() ) ),
			'hall duplicate'     => array( Capability::Manage_Halls, fn () => $tmpl->duplicate( array() ) ),
			'hall delete'        => array( Capability::Manage_Halls, fn () => $tmpl->delete( array() ) ),
			'hall import'        => array( Capability::Manage_Halls, fn () => $tmpl->import( array(), $file ) ),
			'hall export'        => array( Capability::Manage_Halls, fn () => $tmpl->export( array() ) ),
			'order action'       => array( Capability::Manage_Orders, fn () => $orders->run( array() ) ),
			'payment upload'     => array( Capability::Manage_Payments, fn () => $pay->upload( array(), $file ) ),
			'payment confirm'    => array( Capability::Manage_Payments, fn () => $pay->confirm( array() ) ),
			'payment match'      => array( Capability::Manage_Payments, fn () => $pay->match( array() ) ),
			'payment review'     => array( Capability::Manage_Payments, fn () => $pay->review( array() ) ),
			'payment mapping'    => array( Capability::Manage_Payments, fn () => $pay->save_mapping( array() ) ),
			'check-in'           => array( Capability::Manage_Checkin, fn () => $checkin->run( array() ) ),
			'export'             => array( Capability::Export_Data, fn () => $export->prepare( array() ) ),
			'anonymize'          => array( Capability::Manage_Orders, fn () => $privacy->run( array() ) ),
		);
	}

	/**
	 * Whether an action stops on the capability check.
	 *
	 * @param callable(): mixed $action The action.
	 */
	private function refused( callable $action ): bool {
		try {
			$action();
		} catch ( WPDieException $exception ) {
			return str_contains( $exception->getMessage(), 'not allowed' );
		}

		$this->fail( 'Without a nonce every action must stop.' );
	}

	/**
	 * An instance without its dependencies: the checks run before any of them is used.
	 *
	 * @template T of object
	 *
	 * @param class-string<T> $class_name The class.
	 *
	 * @return T
	 */
	private function bare( string $class_name ): object {
		return ( new ReflectionClass( $class_name ) )->newInstanceWithoutConstructor();
	}
}
