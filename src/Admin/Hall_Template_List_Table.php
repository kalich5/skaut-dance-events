<?php
/**
 * Contains the Hall_Template_List_Table class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Application\Hall\Hall_Template_Repository;
use SkautDance\Events\Domain\Hall\Hall_Template;
use WP_List_Table;

/**
 * The list of hall templates on the Halls screen.
 */
final class Hall_Template_List_Table extends WP_List_Table {

	private const PER_PAGE = 20;

	/**
	 * Constructs the table.
	 *
	 * @param Hall_Template_Repository $templates The templates of the current site.
	 */
	public function __construct( private readonly Hall_Template_Repository $templates ) {
		parent::__construct(
			array(
				'singular' => 'hall_template',
				'plural'   => 'hall_templates',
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
			'name'       => __( 'Name', 'skaut-dance-events' ),
			'tables'     => __( 'Tables', 'skaut-dance-events' ),
			'seats'      => __( 'Seats', 'skaut-dance-events' ),
			'updated_at' => __( 'Last changed', 'skaut-dance-events' ),
		);
	}

	/**
	 * Loads the current page of templates.
	 */
	public function prepare_items(): void {
		$this->items           = $this->templates->list( $this->get_pagenum(), self::PER_PAGE );
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'name' );
		$this->set_pagination_args(
			array(
				'total_items' => $this->templates->count(),
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/**
	 * The message when there are no templates.
	 */
	public function no_items(): void {
		esc_html_e( 'No hall templates found.', 'skaut-dance-events' );
	}

	/**
	 * The name column with row actions.
	 *
	 * @param mixed $item The template.
	 */
	protected function column_name( mixed $item ): string {
		if ( ! $item instanceof Hall_Template || null === $item->id ) {
			return '';
		}

		$id      = $item->id->value();
		$edit    = Halls_Screen::url(
			array(
				'action'   => 'edit',
				'template' => $id,
			)
		);
		$delete  = Halls_Screen::url(
			array(
				'action'   => 'delete',
				'template' => $id,
			)
		);
		$actions = array(
			'edit'      => sprintf( '<a href="%s">%s</a>', esc_url( $edit ), esc_html__( 'Edit', 'skaut-dance-events' ) ),
			'duplicate' => sprintf( '<a href="%s">%s</a>', esc_url( Hall_Template_Actions::link( Hall_Template_Actions::DUPLICATE, $id ) ), esc_html__( 'Duplicate', 'skaut-dance-events' ) ),
			'export'    => sprintf( '<a href="%s">%s</a>', esc_url( Hall_Template_Actions::link( Hall_Template_Actions::EXPORT, $id ) ), esc_html__( 'Export', 'skaut-dance-events' ) ),
			'delete'    => sprintf( '<a href="%s">%s</a>', esc_url( $delete ), esc_html__( 'Delete', 'skaut-dance-events' ) ),
		);

		return sprintf( '<strong><a class="row-title" href="%s">%s</a></strong>', esc_url( $edit ), esc_html( $item->name ) ) . $this->row_actions( $actions );
	}

	/**
	 * The other columns.
	 *
	 * @param mixed $item        The template.
	 * @param mixed $column_name The column.
	 */
	protected function column_default( mixed $item, mixed $column_name ): string {
		if ( ! $item instanceof Hall_Template ) {
			return '';
		}

		return match ( $column_name ) {
			'tables'     => esc_html( number_format_i18n( $item->layout->table_count() ) ),
			'seats'      => esc_html( number_format_i18n( $item->layout->seat_count() ) ),
			'updated_at' => esc_html( Events_Screen::format_time( $item->updated_at ) ),
			default      => '',
		};
	}
}
