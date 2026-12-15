<?php
/**
 * Contains the Hall_Map_Block class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Frontend;

use SkautDance\Events\Application\Event\Event_Repository;
use SkautDance\Events\Application\Frontend\Hall_Map;
use SkautDance\Events\Application\Frontend\Public_Hall_Map;
use SkautDance\Events\Application\Frontend\Sales_State;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;
use SkautDance\Events\Hooks;
use SkautDance\Events\Infrastructure\Rest\Rest_Api;
use SkautDance\Events\Infrastructure\WordPress\Money_Formatter;

/**
 * The dynamic block `skaut-dance-events/hall-map`: the public hall map of one event (ADR-0020). No shortcode (ADR-0015).
 */
final class Hall_Map_Block {

	public const EDITOR_HANDLE = 'skaut-dance-events-hall-map-editor';

	public const VIEW_HANDLE = 'skaut-dance-events-hall-map-view';

	/**
	 * Filters the seat state labels: `array{available: string, reserved: string, unavailable: string}`.
	 */
	public const LABELS_FILTER = 'skaut_dance_events_hall_map_labels';

	/**
	 * Constructs the block.
	 *
	 * @param string           $plugin_file The main plugin file.
	 * @param Public_Hall_Map  $maps        The public read model.
	 * @param Event_Repository $events      The events, listed in the block editor.
	 */
	public function __construct(
		private readonly string $plugin_file,
		private readonly Public_Hall_Map $maps,
		private readonly Event_Repository $events
	) {}

	/**
	 * Registers the hooks.
	 *
	 * @param Hooks $hooks The hook registrar.
	 */
	public function register( Hooks $hooks ): void {
		$hooks->add_action( 'init', array( $this, 'register_block' ) );
		$hooks->add_action( 'enqueue_block_editor_assets', array( $this, 'editor_data' ) );
	}

	/**
	 * Registers the scripts (when built) and the block (`init`). WordPress loads its assets only where it renders.
	 */
	public function register_block(): void {
		$this->register_script( self::EDITOR_HANDLE, 'hall-map-editor' );
		$this->register_script( self::VIEW_HANDLE, 'hall-map-view' );
		register_block_type( dirname( $this->plugin_file ) . '/blocks/hall-map', array( 'render_callback' => array( $this, 'render' ) ) );
	}

	/**
	 * Gives the block editor the events to choose from (`enqueue_block_editor_assets`), to people who can edit posts.
	 */
	public function editor_data(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$events = array();

		// shortcut: the 100 newest events; a search field when sites keep more.
		foreach ( $this->events->list( null, 1, 100 ) as $event ) {
			if ( null !== $event->id && Event_Status::Archived !== $event->status ) {
				$events[] = array(
					'id'   => $event->id->value(),
					'name' => $event->data->name,
				);
			}
		}

		wp_add_inline_script( self::EDITOR_HANDLE, 'window.sdeHallMapEvents = ' . wp_json_encode( $events, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * The block output.
	 *
	 * @param array<string, mixed> $attributes The block attributes.
	 */
	public function render( array $attributes ): string {
		$event = $attributes['event'] ?? 0;
		$map   = $this->maps->for_event( is_int( $event ) ? $event : 0 );

		if ( null === $map ) {
			return Templates::render(
				'unavailable',
				array(
					'wrapper' => get_block_wrapper_attributes( array( 'class' => 'sde-hall-map sde-hall-map--unavailable' ) ),
					'message' => __( 'This event is not available.', 'skaut-dance-events' ),
				)
			);
		}

		$labels     = self::labels();
		$selectable = Sales_State::Open === $map->sales;
		$wrapper    = array( 'class' => 'sde-hall-map' );

		if ( $selectable ) {
			// The view script reserves through the public REST API (ADR-0022); the root differs per site.
			$wrapper['data-event'] = (string) $map->event->id?->value();
			$wrapper['data-api']   = esc_url_raw( rest_url( Rest_Api::NAMESPACE ) );
		}

		return Templates::render(
			'hall-map',
			array(
				'wrapper'       => get_block_wrapper_attributes( $wrapper ),
				'event_name'    => $map->event->data->name,
				'sales'         => $map->sales->value,
				'sales_message' => self::sales_message( $map ),
				'map'           => Hall_Map_Svg::render( $map, $labels ),
				'labels'        => $labels,
				'rows'          => self::rows( $map ),
				'selectable'    => $selectable,
				'privacy_url'   => get_privacy_policy_url(),
			)
		);
	}

	/**
	 * The seat state labels after the filter; a non-string from the filter keeps the default.
	 *
	 * @return array{available: string, selected: string, reserved: string, unavailable: string}
	 */
	private static function labels(): array {
		$labels   = array(
			'available'   => __( 'Available', 'skaut-dance-events' ),
			'selected'    => __( 'Your selection', 'skaut-dance-events' ),
			'reserved'    => __( 'Reserved', 'skaut-dance-events' ),
			'unavailable' => __( 'Not available', 'skaut-dance-events' ),
		);
		$filtered = apply_filters( 'skaut_dance_events_hall_map_labels', $labels );

		foreach ( array_keys( $labels ) as $key ) {
			if ( is_array( $filtered ) && is_string( $filtered[ $key ] ?? null ) ) {
				$labels[ $key ] = $filtered[ $key ];
			}
		}

		return $labels;
	}

	/**
	 * What to tell the public about the sales.
	 *
	 * @param Hall_Map $map The map.
	 */
	private static function sales_message( Hall_Map $map ): string {
		$start = $map->event->data->sales_start;

		return match ( $map->sales ) {
			Sales_State::Open => __( 'Tickets are on sale.', 'skaut-dance-events' ),
			/* translators: %s: date and time */
			Sales_State::Not_Started => null === $start ? __( 'Ticket sales have not started yet.', 'skaut-dance-events' ) : sprintf( __( 'Ticket sales start on %s.', 'skaut-dance-events' ), (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $start->getTimestamp() ) ),
			Sales_State::Paused => __( 'Ticket sales are paused.', 'skaut-dance-events' ),
			Sales_State::Ended => __( 'Ticket sales have ended.', 'skaut-dance-events' ),
		};
	}

	/**
	 * The summary table rows, formatted for people.
	 *
	 * @param Hall_Map $map The map.
	 *
	 * @return list<array{type: int, standing: bool, name: string, description: string, price: string, table_price: string, available: string}>
	 */
	private static function rows( Hall_Map $map ): array {
		$rows = array();

		foreach ( $map->types as $type ) {
			$count  = $map->available[ (int) $type->id?->value() ] ?? 0;
			$rows[] = array(
				'type'        => (int) $type->id?->value(),
				'standing'    => Ticket_Kind::Standing === $type->data->kind,
				'name'        => $type->data->name,
				'description' => $type->data->description,
				'price'       => Money_Formatter::format( $type->data->price ),
				'table_price' => null === $type->data->table_price ? '' : Money_Formatter::format( $type->data->table_price ),
				'available'   => match ( true ) {
					Sales_State::Open !== $map->sales => '—',
					/* translators: %s: number of tickets */
					Ticket_Kind::Standing === $type->data->kind => sprintf( _n( '%s ticket', '%s tickets', $count, 'skaut-dance-events' ), number_format_i18n( $count ) ),
					/* translators: %s: number of seats */
					default => sprintf( _n( '%s seat', '%s seats', $count, 'skaut-dance-events' ), number_format_i18n( $count ) ),
				},
			);
		}

		return $rows;
	}

	/**
	 * Registers a built script, when the build exists.
	 *
	 * @param non-empty-string $handle The script handle.
	 * @param string           $entry  The build entry name.
	 */
	private function register_script( string $handle, string $entry ): void {
		$asset_file = dirname( $this->plugin_file ) . '/build/' . $entry . '.asset.php';
		$src        = plugins_url( 'build/' . $entry . '.js', $this->plugin_file );

		if ( '' === $src || ! is_readable( $asset_file ) ) {
			return;
		}

		$asset        = require $asset_file;
		$dependencies = is_array( $asset ) && is_array( $asset['dependencies'] ?? null ) ? array_values( array_filter( $asset['dependencies'], static fn( mixed $dependency ): bool => is_string( $dependency ) && '' !== $dependency ) ) : array();
		$version      = is_array( $asset ) && is_string( $asset['version'] ?? null ) ? $asset['version'] : null;

		wp_register_script( $handle, $src, $dependencies, $version, array( 'in_footer' => true ) );
		wp_set_script_translations( $handle, 'skaut-dance-events', dirname( $this->plugin_file ) . '/languages' );
	}
}
