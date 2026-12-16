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
 * - `labels`        array   Seat state labels: `available`, `selected`, `reserved`, `unavailable`.
 * - `rows`          array   Ticket types: `type` (ID), `standing` (bool), `name`, `description`, `price`,
 *                           `table_price` ('' = none), `available`.
 * - `selectable`    bool    Whether visitors can select seats now (sales open). The view script needs the
 *                           `sde-hall-map__cart`, `__status` and `__add` elements below; without them the map
 *                           stays read-only (ADR-0023). The checkout form and confirmation are optional (ADR-0024),
 *                           and so is the `sde-hall-map__bar` for phones (ADR-0037). Table cells carry `data-label`
 *                           with their column header for the narrow-screen card layout.
 * - `privacy_url`   string  The privacy policy page; '' when the site has none.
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
			<?php if ( $args['selectable'] ) : ?>
				<li><span class="sde-hall-map__swatch sde-hall-map__swatch--selected" aria-hidden="true"></span> <?php echo esc_html( $args['labels']['selected'] ); ?></li>
			<?php endif; ?>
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
						<?php if ( $args['selectable'] ) : ?>
							<th scope="col"><?php esc_html_e( 'Standing tickets', 'skaut-dance-events' ); ?></th>
						<?php endif; ?>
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
							<td data-label="<?php esc_attr_e( 'Price', 'skaut-dance-events' ); ?>"><?php echo esc_html( $skaut_dance_events_row['price'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Whole table', 'skaut-dance-events' ); ?>"><?php echo esc_html( '' === $skaut_dance_events_row['table_price'] ? '—' : $skaut_dance_events_row['table_price'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Available', 'skaut-dance-events' ); ?>"><?php echo esc_html( $skaut_dance_events_row['available'] ); ?></td>
							<?php if ( $args['selectable'] ) : ?>
								<td data-label="<?php esc_attr_e( 'Standing tickets', 'skaut-dance-events' ); ?>">
									<?php if ( $skaut_dance_events_row['standing'] ) : ?>
										<span class="sde-hall-map__add" data-type="<?php echo esc_attr( (string) $skaut_dance_events_row['type'] ); ?>" data-name="<?php echo esc_attr( $skaut_dance_events_row['name'] ); ?>">
											<input type="number" class="sde-hall-map__quantity" min="1" max="100" value="1" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: ticket type */ __( 'Number of tickets: %s', 'skaut-dance-events' ), $skaut_dance_events_row['name'] ) ); ?>">
											<button type="button" class="sde-hall-map__button"><?php esc_html_e( 'Add', 'skaut-dance-events' ); ?></button>
										</span>
									<?php endif; ?>
								</td>
							<?php endif; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
	<?php if ( $args['selectable'] ) : ?>
		<p class="sde-hall-map__status" role="status" aria-live="polite"></p>
		<section class="sde-hall-map__cart" hidden tabindex="-1" aria-label="<?php esc_attr_e( 'Your selection', 'skaut-dance-events' ); ?>">
			<h2 class="sde-hall-map__cart-title"><?php esc_html_e( 'Your selection', 'skaut-dance-events' ); ?></h2>
			<p class="sde-hall-map__timer"></p>
			<ul class="sde-hall-map__items"></ul>
			<p class="sde-hall-map__total"></p>
			<div class="sde-hall-map__actions">
				<button type="button" class="sde-hall-map__button" data-cart="release"><?php esc_html_e( 'Release all', 'skaut-dance-events' ); ?></button>
				<button type="button" class="sde-hall-map__button sde-hall-map__button--primary" data-cart="continue" disabled><?php esc_html_e( 'Continue', 'skaut-dance-events' ); ?></button>
			</div>
			<?php $skaut_dance_events_form = wp_unique_id( 'sde-checkout-' ); ?>
			<form id="<?php echo esc_attr( $skaut_dance_events_form ); ?>" class="sde-hall-map__checkout" hidden novalidate>
				<h3 class="sde-hall-map__checkout-title"><?php esc_html_e( 'Your details', 'skaut-dance-events' ); ?></h3>
				<?php
				$skaut_dance_events_fields = array(
					'first_name' => array( __( 'First name', 'skaut-dance-events' ), 'text', 'given-name' ),
					'last_name'  => array( __( 'Last name', 'skaut-dance-events' ), 'text', 'family-name' ),
					'email'      => array( __( 'Email', 'skaut-dance-events' ), 'email', 'email' ),
					'phone'      => array( __( 'Phone', 'skaut-dance-events' ), 'tel', 'tel' ),
				);
				foreach ( $skaut_dance_events_fields as $skaut_dance_events_name => $skaut_dance_events_field ) :
					$skaut_dance_events_id = $skaut_dance_events_form . '-' . $skaut_dance_events_name;
					?>
					<p class="sde-hall-map__field">
						<label for="<?php echo esc_attr( $skaut_dance_events_id ); ?>"><?php echo esc_html( $skaut_dance_events_field[0] ); ?></label>
						<input id="<?php echo esc_attr( $skaut_dance_events_id ); ?>" name="<?php echo esc_attr( $skaut_dance_events_name ); ?>" type="<?php echo esc_attr( $skaut_dance_events_field[1] ); ?>" autocomplete="<?php echo esc_attr( $skaut_dance_events_field[2] ); ?>" maxlength="<?php echo esc_attr( 'email' === $skaut_dance_events_name ? '254' : '100' ); ?>" required aria-describedby="<?php echo esc_attr( $skaut_dance_events_id ); ?>-error">
						<span class="sde-hall-map__error" id="<?php echo esc_attr( $skaut_dance_events_id ); ?>-error"></span>
					</p>
				<?php endforeach; ?>
				<fieldset class="sde-hall-map__attendees">
					<legend><?php esc_html_e( 'Names on the tickets (optional)', 'skaut-dance-events' ); ?></legend>
					<div class="sde-hall-map__attendee-list"></div>
				</fieldset>
				<p class="sde-hall-map__field sde-hall-map__field--consent">
					<input id="<?php echo esc_attr( $skaut_dance_events_form ); ?>-consent" name="consent" type="checkbox" required aria-describedby="<?php echo esc_attr( $skaut_dance_events_form ); ?>-consent-error">
					<label for="<?php echo esc_attr( $skaut_dance_events_form ); ?>-consent">
						<?php esc_html_e( 'I agree to the processing of my personal data for this order.', 'skaut-dance-events' ); ?>
						<?php if ( '' !== $args['privacy_url'] ) : ?>
							<a href="<?php echo esc_url( $args['privacy_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy policy', 'skaut-dance-events' ); ?></a>
						<?php endif; ?>
					</label>
					<span class="sde-hall-map__error" id="<?php echo esc_attr( $skaut_dance_events_form ); ?>-consent-error"></span>
				</p>
				<button type="submit" class="sde-hall-map__button sde-hall-map__button--primary"><?php esc_html_e( 'Place order', 'skaut-dance-events' ); ?></button>
			</form>
		</section>
		<div class="sde-hall-map__bar" hidden>
			<span class="sde-hall-map__bar-summary"></span>
			<button type="button" class="sde-hall-map__button sde-hall-map__button--primary" data-cart="show"><?php esc_html_e( 'Show selection', 'skaut-dance-events' ); ?></button>
		</div>
		<section class="sde-hall-map__confirmation" hidden tabindex="-1" aria-label="<?php esc_attr_e( 'Order placed', 'skaut-dance-events' ); ?>"></section>
	<?php endif; ?>
</div>
