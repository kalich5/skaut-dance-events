<?php
/**
 * Contains the Event_List_Table class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Application\Event\Event_Repository;
use SkautDance\Events\Application\Hall\Event_Hall_Repository;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Status;
use WP_List_Table;

/**
 * The list of events on the Events screen.
 */
final class Event_List_Table extends WP_List_Table {

	private const PER_PAGE = 20;

	/**
	 * Constructs the table.
	 *
	 * @param Event_Repository      $events The events of the current site.
	 * @param Event_Hall_Repository $halls  The event halls.
	 */
	public function __construct( private readonly Event_Repository $events, private readonly Event_Hall_Repository $halls ) {
		parent::__construct(
			array(
				'singular' => 'event',
				'plural'   => 'events',
				'ajax'     => false,
			)
		);
	}

	/**
	 * The columns.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'name'      => __( 'Name', 'skaut-dance-events' ),
			'starts_at' => __( 'Starts', 'skaut-dance-events' ),
			'venue'     => __( 'Venue', 'skaut-dance-events' ),
			'hall'      => __( 'Hall', 'skaut-dance-events' ),
			'status'    => __( 'Status', 'skaut-dance-events' ),
		);
	}

	/**
	 * Loads the current page of events.
	 */
	public function prepare_items(): void {
		$status                = $this->status_filter();
		$this->items           = $this->events->list( $status, $this->get_pagenum(), self::PER_PAGE );
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'name' );
		$this->set_pagination_args(
			array(
				'total_items' => $this->events->count( $status ),
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/**
	 * The message when there are no events.
	 */
	public function no_items(): void {
		esc_html_e( 'No events found.', 'skaut-dance-events' );
	}

	/**
	 * The status filter links.
	 *
	 * @return array<string, string>
	 */
	protected function get_views(): array {
		$current = $this->status_filter();
		$views   = array(
			'all' => $this->view_link( null, __( 'All', 'skaut-dance-events' ), null === $current ),
		);

		foreach ( Event_Status::cases() as $status ) {
			$views[ $status->value ] = $this->view_link( $status, Events_Screen::status_label( $status ), $status === $current );
		}

		return $views;
	}

	/**
	 * The name column with row actions.
	 *
	 * @param mixed $item The event.
	 */
	protected function column_name( mixed $item ): string {
		if ( ! $item instanceof Event || null === $item->id ) {
			return '';
		}

		$edit    = Events_Screen::url(
			array(
				'action' => 'edit',
				'event'  => $item->id->value(),
			)
		);
		$actions = array( 'edit' => sprintf( '<a href="%s">%s</a>', esc_url( $edit ), esc_html__( 'Edit', 'skaut-dance-events' ) ) );

		if ( $item->status->is_deletable() ) {
			$delete            = Events_Screen::url(
				array(
					'action' => 'delete',
					'event'  => $item->id->value(),
				)
			);
			$actions['delete'] = sprintf( '<a href="%s">%s</a>', esc_url( $delete ), esc_html__( 'Delete', 'skaut-dance-events' ) );
		}

		return sprintf( '<strong><a class="row-title" href="%s">%s</a></strong>', esc_url( $edit ), esc_html( $item->data->name ) ) . $this->row_actions( $actions );
	}

	/**
	 * The other columns.
	 *
	 * @param mixed $item        The event.
	 * @param mixed $column_name The column.
	 */
	protected function column_default( mixed $item, mixed $column_name ): string {
		if ( ! $item instanceof Event ) {
			return '';
		}

		return match ( $column_name ) {
			'starts_at' => esc_html( Events_Screen::format_time( $item->data->starts_at ) ),
			'venue'     => esc_html( $item->data->venue ),
			'hall'      => esc_html( $this->hall( $item ) ),
			'status'    => esc_html( Events_Screen::status_label( $item->status ) ),
			default     => '',
		};
	}

	/**
	 * The hall name and seat count of an event, or a dash.
	 *
	 * @param Event $event The event.
	 */
	private function hall( Event $event ): string {
		// shortcut: one query per row of a 20-row page; batch it if the list grows.
		$hall = null === $event->id ? null : $this->halls->find( $event->id );

		/* translators: 1: hall name, 2: number of seats */
		return null === $hall ? '—' : sprintf( __( '%1$s (%2$d seats)', 'skaut-dance-events' ), $hall->template_name, $hall->layout->seat_count() );
	}

	/**
	 * A filter link.
	 *
	 * @param Event_Status|null $status  The status, or null for all.
	 * @param string            $label   The label.
	 * @param bool              $current Whether the filter is active.
	 */
	private function view_link( ?Event_Status $status, string $label, bool $current ): string {
		return sprintf(
			'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
			esc_url( Events_Screen::url( null === $status ? array() : array( 'status' => $status->value ) ) ),
			$current ? ' class="current" aria-current="page"' : '',
			esc_html( $label ),
			$this->events->count( $status )
		);
	}

	/**
	 * The status filter from the URL.
	 */
	private function status_filter(): ?Event_Status {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		$status = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';

		return Event_Status::tryFrom( $status );
	}
}
