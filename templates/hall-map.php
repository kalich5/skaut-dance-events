<?php
/**
 * The public hall map of an event (block `skaut-dance-events/hall-map`, ADR-0020).
 *
 * Override it by copying this file to `<your theme>/skaut-dance-events/hall-map.php`.
 * Variables in `$args` (a contract; keep escaping everything you print):
 * - `wrapper`       string  Block wrapper attributes, already escaped.
 * - `event_name`    string  The event name.
 * - `sales`         string  `open`, `not_started`, `paused` or `ended`.
 * - `sales_message` string  What to say about the sales.
 * - `map`           string  The SVG of the hall, already escaped; '' when the event has no hall.
 * - `labels`        array   Seat state labels: `available`, `reserved`, `unavailable`.
 * - `rows`          array   Ticket types: `name`, `description`, `price`, `table_price` ('' = none), `available`.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

?>
<div <?php echo $args['wrapper']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<p class="sde-hall-map__sales sde-hall-map__sales--<?php echo esc_attr( $args['sales'] ); ?>"><?php echo esc_html( $args['sales_message'] ); ?></p>
	<?php if ( '' !== $args['map'] ) : ?>
		<div class="sde-hall-map__controls" hidden>
			<button type="button" class="sde-hall-map__button" data-zoom="in" aria-label="<?php esc_attr_e( 'Zoom in', 'skaut-dance-events' ); ?>">+</button>
			<button type="button" class="sde-hall-map__button" data-zoom="out" aria-label="<?php esc_attr_e( 'Zoom out', 'skaut-dance-events' ); ?>">&minus;</button>
			<button type="button" class="sde-hall-map__button" data-zoom="reset"><?php esc_html_e( 'Whole hall', 'skaut-dance-events' ); ?></button>
		</div>
		<div class="sde-hall-map__viewport">
			<?php echo $args['map']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Hall_Map_Svg. ?>
		</div>
		<ul class="sde-hall-map__legend">
			<li><span class="sde-hall-map__swatch sde-hall-map__swatch--available" aria-hidden="true"></span> <?php echo esc_html( $args['labels']['available'] ); ?></li>
			<li><span class="sde-hall-map__swatch sde-hall-map__swatch--reserved" aria-hidden="true"></span> <?php echo esc_html( $args['labels']['reserved'] ); ?></li>
			<li><span class="sde-hall-map__swatch sde-hall-map__swatch--unavailable" aria-hidden="true"></span> <?php echo esc_html( $args['labels']['unavailable'] ); ?></li>
		</ul>
	<?php endif; ?>
	<?php if ( array() !== $args['rows'] ) : ?>
		<div class="sde-hall-map__table">
			<table class="sde-hall-map__summary">
				<caption>
					<?php
					/* translators: %s: event name */
					echo esc_html( sprintf( __( 'Tickets for %s', 'skaut-dance-events' ), $args['event_name'] ) );
					?>
				</caption>
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Ticket type', 'skaut-dance-events' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Price', 'skaut-dance-events' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Whole table', 'skaut-dance-events' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Available', 'skaut-dance-events' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $args['rows'] as $skaut_dance_events_row ) : ?>
						<tr>
							<th scope="row">
								<?php echo esc_html( $skaut_dance_events_row['name'] ); ?>
								<?php if ( '' !== $skaut_dance_events_row['description'] ) : ?>
									<span class="sde-hall-map__description"><?php echo esc_html( $skaut_dance_events_row['description'] ); ?></span>
								<?php endif; ?>
							</th>
							<td><?php echo esc_html( $skaut_dance_events_row['price'] ); ?></td>
							<td><?php echo esc_html( '' === $skaut_dance_events_row['table_price'] ? '—' : $skaut_dance_events_row['table_price'] ); ?></td>
							<td><?php echo esc_html( $skaut_dance_events_row['available'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</div>
