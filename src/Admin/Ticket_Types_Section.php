<?php
/**
 * Contains the Ticket_Types_Section class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use DateTimeImmutable;
use SkautDance\Events\Application\Hall\Event_Hall_Repository;
use SkautDance\Events\Application\Ticket\Ticket_Type_Repository;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Hall\Event_Seat;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;
use SkautDance\Events\Domain\Ticket\Ticket_Type;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Data;
use SkautDance\Events\Domain\Ticket\Ticket_Visibility;

/**
 * The ticket types and seat assignment sections of the event edit screen (ADR-0019).
 */
final class Ticket_Types_Section {

	/**
	 * Constructs the section.
	 *
	 * @param Ticket_Type_Repository $types The ticket types.
	 * @param Event_Hall_Repository  $halls The event seats.
	 */
	public function __construct( private readonly Ticket_Type_Repository $types, private readonly Event_Hall_Repository $halls ) {}

	/**
	 * A price for display, e.g. `2 500,00 CZK`, without floating point.
	 *
	 * @param Money $money The amount.
	 */
	public static function format_money( Money $money ): string {
		global $wp_locale;

		[ $major, $minor ] = array_pad( explode( '.', $money->to_decimal() ), 2, '' );
		$decimal           = $wp_locale instanceof \WP_Locale ? $wp_locale->number_format['decimal_point'] : '.';

		return number_format_i18n( (int) $major ) . ( '' === $minor ? '' : $decimal . $minor ) . ' ' . $money->currency()->code();
	}

	/**
	 * Renders both sections.
	 *
	 * @param Event  $event   The event.
	 * @param int    $id      The event ID.
	 * @param string $editing The requested ticket type ID to edit, or ''.
	 */
	public function render( Event $event, int $id, string $editing ): void {
		$types = $this->types->for_event( new Event_Id( $id ) );
		$seats = $this->halls->seats( new Event_Id( $id ) );

		printf( '<h2 id="sde-ticket-types">%s</h2>', esc_html__( 'Ticket types', 'skaut-dance-events' ) );
		$this->render_list( $event, $id, $types, $seats );

		$edited = null;

		foreach ( $types as $type ) {
			if ( (string) $type->id?->value() === $editing ) {
				$edited = $type;
			}
		}

		$this->render_form( $id, $edited );
		$this->render_assignment( $event, $id, $types, $seats );
	}

	/**
	 * Renders the list of types.
	 *
	 * @param Event             $event The event.
	 * @param int               $id    The event ID.
	 * @param list<Ticket_Type> $types The types.
	 * @param list<Event_Seat>  $seats The seats.
	 */
	private function render_list( Event $event, int $id, array $types, array $seats ): void {
		if ( array() === $types ) {
			printf( '<p>%s</p>', esc_html__( 'No ticket types yet.', 'skaut-dance-events' ) );

			return;
		}

		$assigned = array_count_values( array_filter( array_map( static fn( Event_Seat $seat ): ?int => $seat->ticket_type, $seats ) ) );

		printf(
			'<table class="widefat striped"><thead><tr><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th></tr></thead><tbody>',
			esc_html__( 'Name', 'skaut-dance-events' ),
			esc_html__( 'Kind', 'skaut-dance-events' ),
			esc_html__( 'Price', 'skaut-dance-events' ),
			esc_html__( 'Whole table', 'skaut-dance-events' ),
			esc_html__( 'Tickets', 'skaut-dance-events' ),
			esc_html__( 'Sales', 'skaut-dance-events' ),
			esc_html__( 'Actions', 'skaut-dance-events' )
		);

		foreach ( $types as $type ) {
			$type_id = null === $type->id ? 0 : $type->id->value();
			$data    = $type->data;

			printf(
				'<tr><td>%1$s%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td><td>%6$s</td><td>%7$s</td><td><a href="%8$s">%9$s</a>',
				esc_html( $data->name ),
				esc_html( $this->flags( $data ) ),
				esc_html( Ticket_Kind::Seated === $data->kind ? __( 'Seated', 'skaut-dance-events' ) : __( 'Standing', 'skaut-dance-events' ) ),
				esc_html( self::format_money( $data->price ) ),
				esc_html( null === $data->table_price ? '—' : self::format_money( $data->table_price ) ),
				esc_html(
					Ticket_Kind::Seated === $data->kind
						/* translators: %d: number of seats */
						? sprintf( _n( '%d seat', '%d seats', $assigned[ $type_id ] ?? 0, 'skaut-dance-events' ), $assigned[ $type_id ] ?? 0 )
						/* translators: %d: number of standing tickets */
						: sprintf( _n( '%d ticket', '%d tickets', $data->capacity ?? 0, 'skaut-dance-events' ), $data->capacity ?? 0 )
				),
				esc_html( $this->window( $data ) ),
				esc_url(
					Events_Screen::url(
						array(
							'action'      => 'edit',
							'event'       => $id,
							'ticket_type' => $type_id,
						)
					) . '#sde-ticket-type-form'
				),
				esc_html__( 'Edit', 'skaut-dance-events' )
			);

			if ( $event->status->allows_hall_change() ) {
				$this->form_start( Ticket_Type_Actions::DELETE, $id, $type_id, $type->version, 'sde-inline-form' );
				echo ' ';
				submit_button( __( 'Delete', 'skaut-dance-events' ), 'link-delete small', 'submit', false );
				echo '</form>';
			}

			echo '</td></tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Renders the add or edit form.
	 *
	 * @param int              $id   The event ID.
	 * @param Ticket_Type|null $type The edited type, or null to add one.
	 */
	private function render_form( int $id, ?Ticket_Type $type ): void {
		$data    = $type?->data;
		$type_id = null === $type || null === $type->id ? 0 : $type->id->value();

		printf( '<h3 id="sde-ticket-type-form">%s</h3>', esc_html( null === $type ? __( 'Add ticket type', 'skaut-dance-events' ) : __( 'Edit ticket type', 'skaut-dance-events' ) ) );
		$this->form_start( Ticket_Type_Actions::SAVE, $id, $type_id, null === $type ? 0 : $type->version, '' );
		echo '<table class="form-table" role="presentation"><tbody>';
		$this->input_row( 'ticket-name', 'name', __( 'Name', 'skaut-dance-events' ), 'text', $data->name ?? '', ' required maxlength="' . absint( Ticket_Type_Data::NAME_MAX_LENGTH ) . '"' );
		printf(
			'<tr><th scope="row"><label for="ticket-description">%1$s</label></th><td><textarea id="ticket-description" name="description" rows="3" class="large-text" maxlength="%2$d">%3$s</textarea></td></tr>',
			esc_html__( 'Description', 'skaut-dance-events' ),
			absint( Ticket_Type_Data::DESCRIPTION_MAX_LENGTH ),
			esc_textarea( $data->description ?? '' )
		);
		printf(
			'<tr><th scope="row"><label for="ticket-kind">%1$s</label></th><td><select id="ticket-kind" name="kind"><option value="seated"%2$s>%3$s</option><option value="standing"%4$s>%5$s</option></select></td></tr>',
			esc_html__( 'Kind', 'skaut-dance-events' ),
			selected( Ticket_Kind::Seated->value, ( $data->kind ?? Ticket_Kind::Seated )->value, false ),
			esc_html__( 'Seated (assigned to tables and seats)', 'skaut-dance-events' ),
			selected( Ticket_Kind::Standing->value, $data?->kind->value, false ),
			esc_html__( 'Standing (capacity only)', 'skaut-dance-events' )
		);
		$this->input_row( 'ticket-price', 'price', __( 'Price (CZK)', 'skaut-dance-events' ), 'text', null === $data ? '' : $data->price->to_decimal(), ' required inputmode="decimal"' );
		$this->input_row( 'ticket-table-price', 'table_price', __( 'Whole table price (CZK, seated only)', 'skaut-dance-events' ), 'text', $data?->table_price?->to_decimal() ?? '', ' inputmode="decimal"' );
		$this->input_row( 'ticket-capacity', 'capacity', __( 'Capacity (standing only)', 'skaut-dance-events' ), 'number', null === $data?->capacity ? '' : (string) $data->capacity, ' min="1"' );
		$this->input_row( 'ticket-sales-start', 'sales_start', __( 'Sales start', 'skaut-dance-events' ), 'datetime-local', $this->input_time( $data?->sales_start ), '' );
		$this->input_row( 'ticket-sales-end', 'sales_end', __( 'Sales end', 'skaut-dance-events' ), 'datetime-local', $this->input_time( $data?->sales_end ), '' );
		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="visibility" value="hidden"%2$s> %3$s</label><br><label><input type="checkbox" name="active" value="1"%4$s> %5$s</label></td></tr>',
			esc_html__( 'Availability', 'skaut-dance-events' ),
			checked( Ticket_Visibility::Hidden->value, ( $data->visibility ?? Ticket_Visibility::Public )->value, false ),
			esc_html__( 'Hidden from the public page', 'skaut-dance-events' ),
			checked( $data->active ?? true, true, false ),
			esc_html__( 'Active (can be sold)', 'skaut-dance-events' )
		);
		echo '</tbody></table>';
		printf( '<p class="description">%s</p>', esc_html__( 'Empty sales dates follow the event. Changed prices apply to new orders only.', 'skaut-dance-events' ) );
		submit_button( null === $type ? __( 'Add ticket type', 'skaut-dance-events' ) : __( 'Save ticket type', 'skaut-dance-events' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Renders the seat assignment: one row per table and standalone seat.
	 *
	 * @param Event             $event The event.
	 * @param int               $id    The event ID.
	 * @param list<Ticket_Type> $types The types.
	 * @param list<Event_Seat>  $seats The seats.
	 */
	private function render_assignment( Event $event, int $id, array $types, array $seats ): void {
		printf( '<h2>%s</h2>', esc_html__( 'Seat assignment', 'skaut-dance-events' ) );

		if ( array() === $seats ) {
			printf( '<p>%s</p>', esc_html__( 'Assign a hall to the event first.', 'skaut-dance-events' ) );

			return;
		}

		$objects    = $this->objects( $seats );
		$unassigned = count( array_filter( $seats, static fn( Event_Seat $seat ): bool => null === $seat->ticket_type ) );
		$locked     = ! $event->status->allows_hall_change();

		if ( 0 !== $unassigned ) {
			/* translators: %d: number of seats */
			printf( '<p class="description">%s</p>', esc_html( sprintf( _n( '%d seat has no ticket type and is not for sale.', '%d seats have no ticket type and are not for sale.', $unassigned, 'skaut-dance-events' ), $unassigned ) ) );
		}

		if ( $locked ) {
			printf( '<p class="description">%s</p>', esc_html__( 'The seat assignment is locked because sales have opened.', 'skaut-dance-events' ) );
		} else {
			$this->form_start( Ticket_Type_Actions::ASSIGN, $id, 0, $event->version, '' );
		}

		printf( '<table class="widefat striped sde-seat-assignment"><thead><tr><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th></tr></thead><tbody>', esc_html__( 'Table or seat', 'skaut-dance-events' ), esc_html__( 'Seats', 'skaut-dance-events' ), esc_html__( 'Ticket type', 'skaut-dance-events' ) );

		foreach ( $objects as $object_id => $object ) {
			$field = 'sde-assign-' . $object_id;
			printf( '<tr><td><label for="%1$s">%2$s</label></td><td>%3$d</td><td><select id="%1$s" name="types[%4$s]"%5$s><option value="">%6$s</option>', esc_attr( $field ), esc_html( $object['label'] ), absint( $object['seats'] ), esc_attr( (string) $object_id ), disabled( $locked, true, false ), esc_html__( '— Not for sale —', 'skaut-dance-events' ) );

			foreach ( $types as $type ) {
				if ( Ticket_Kind::Seated === $type->data->kind && null !== $type->id ) {
					printf( '<option value="%d"%s>%s</option>', absint( $type->id->value() ), selected( $type->id->value(), $object['type'], false ), esc_html( $type->data->name ) );
				}
			}

			echo '</select></td></tr>';
		}

		echo '</tbody></table>';

		if ( ! $locked ) {
			submit_button( __( 'Save seat assignment', 'skaut-dance-events' ), 'secondary', 'submit', false );
			echo '</form>';
		}
	}

	/**
	 * The tables and standalone seats of the seats, in layout order.
	 *
	 * @param list<Event_Seat> $seats The seats.
	 *
	 * @return array<string, array{label: string, seats: int, type: int|null}>
	 */
	private function objects( array $seats ): array {
		$objects = array();

		foreach ( $seats as $seat ) {
			$objects[ $seat->object_id ] ??= array(
				/* translators: %s: table number */
				'label' => null === $seat->table_number ? ( null === $seat->row ? $seat->label : $seat->row . ' / ' . $seat->label ) : sprintf( __( 'Table %s', 'skaut-dance-events' ), $seat->table_number ),
				'seats' => 0,
				'type'  => $seat->ticket_type,
			);
			++$objects[ $seat->object_id ]['seats'];
		}

		return $objects;
	}

	/**
	 * Markers for hidden and inactive types.
	 *
	 * @param Ticket_Type_Data $data The type.
	 */
	private function flags( Ticket_Type_Data $data ): string {
		$flags = array();

		if ( Ticket_Visibility::Hidden === $data->visibility ) {
			$flags[] = __( 'hidden', 'skaut-dance-events' );
		}

		if ( ! $data->active ) {
			$flags[] = __( 'inactive', 'skaut-dance-events' );
		}

		return array() === $flags ? '' : ' (' . implode( ', ', $flags ) . ')';
	}

	/**
	 * The sales window of a type for display.
	 *
	 * @param Ticket_Type_Data $data The type.
	 */
	private function window( Ticket_Type_Data $data ): string {
		if ( null === $data->sales_start && null === $data->sales_end ) {
			return __( 'With the event', 'skaut-dance-events' );
		}

		return ( null === $data->sales_start ? '…' : Events_Screen::format_time( $data->sales_start ) ) . ' – ' . ( null === $data->sales_end ? '…' : Events_Screen::format_time( $data->sales_end ) );
	}

	/**
	 * Renders an input row.
	 *
	 * @param string $field_id   The element ID.
	 * @param string $name       The field name.
	 * @param string $label      The label.
	 * @param string $input_type The input type.
	 * @param string $value      The value.
	 * @param string $attributes Extra attributes, fixed strings of this class.
	 */
	private function input_row( string $field_id, string $name, string $label, string $input_type, string $value, string $attributes ): void {
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="%3$s" id="%1$s" name="%4$s" value="%5$s" class="regular-text"%6$s></td></tr>',
			esc_attr( $field_id ),
			esc_html( $label ),
			esc_attr( $input_type ),
			esc_attr( $name ),
			esc_attr( $value ),
			$attributes // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed attribute strings of this class.
		);
	}

	/**
	 * A time for a `datetime-local` input in the site timezone.
	 *
	 * @param DateTimeImmutable|null $time The time.
	 */
	private function input_time( ?DateTimeImmutable $time ): string {
		return null === $time ? '' : $time->setTimezone( wp_timezone() )->format( 'Y-m-d\TH:i' );
	}

	/**
	 * Opens a form with the action, IDs, loaded version and nonce.
	 *
	 * @param string $action  The form action.
	 * @param int    $id      The event ID.
	 * @param int    $type_id The ticket type ID, or 0.
	 * @param int    $version The loaded version of the type (or of the event for the assignment).
	 * @param string $css     The form class.
	 */
	private function form_start( string $action, int $id, int $type_id, int $version, string $css ): void {
		printf( '<form method="post" action="%s" class="%s" style="display:%s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr( $css ), '' === $css ? 'block' : 'inline' );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( $action ) );
		printf( '<input type="hidden" name="event" value="%d">', absint( $id ) );
		printf( '<input type="hidden" name="ticket_type" value="%d">', absint( $type_id ) );
		printf( '<input type="hidden" name="version" value="%d">', absint( $version ) );
		wp_nonce_field( Ticket_Type_Actions::nonce_action( $action, $id, $type_id ) );
	}
}
