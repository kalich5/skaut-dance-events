<?php
/**
 * The guest order page (ADR-0031).
 *
 * Override it by copying this file to `<your theme>/skaut-dance-events/order.php`.
 * Variables in `$args`:
 * - `wrapper`         string Block wrapper attributes, already escaped.
 * - `event`           string The event name.
 * - `variable_symbol` string The variable symbol.
 * - `status`          string The status value; `status_label` its name.
 * - `total`           string The formatted total.
 * - `due`             string The formatted deadline, empty when paid or cancelled.
 * - `tickets`         list<array{qr: string, name: string, place: string, price: string, attendee: string}>;
 *                     `qr` is the ticket's QR image (a data URI) once the order is paid, else empty (ADR-0046).
 * - `payment`         array{account: string, iban: string, holder: string, message: string, qr: string}|null
 * Ticket cells carry `data-label` with their column header for the narrow-screen card layout (ADR-0037).
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

?>
<div <?php echo $args['wrapper']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<h2><?php echo esc_html( sprintf( /* translators: 1: event name, 2: variable symbol */ __( '%1$s – order %2$s', 'skaut-dance-events' ), $args['event'], $args['variable_symbol'] ) ); ?></h2>
	<p class="sde-order__status sde-order__status--<?php echo esc_attr( $args['status'] ); ?>"><strong><?php echo esc_html( $args['status_label'] ); ?></strong></p>
	<table class="sde-order__table">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Ticket', 'skaut-dance-events' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Place', 'skaut-dance-events' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Attendee', 'skaut-dance-events' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Price', 'skaut-dance-events' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $args['tickets'] as $skaut_dance_events_ticket ) : ?>
				<tr>
					<td data-label="<?php esc_attr_e( 'Ticket', 'skaut-dance-events' ); ?>"><?php echo esc_html( $skaut_dance_events_ticket['name'] ); ?></td>
					<td data-label="<?php esc_attr_e( 'Place', 'skaut-dance-events' ); ?>"><?php echo esc_html( $skaut_dance_events_ticket['place'] ); ?></td>
					<td data-label="<?php esc_attr_e( 'Attendee', 'skaut-dance-events' ); ?>"><?php echo esc_html( $skaut_dance_events_ticket['attendee'] ); ?></td>
					<td data-label="<?php esc_attr_e( 'Price', 'skaut-dance-events' ); ?>"><?php echo esc_html( $skaut_dance_events_ticket['price'] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
		<tfoot>
			<tr>
				<th scope="row" colspan="3"><?php esc_html_e( 'Total', 'skaut-dance-events' ); ?></th>
				<td><strong><?php echo esc_html( $args['total'] ); ?></strong></td>
			</tr>
		</tfoot>
	</table>
	<?php if ( '' !== $args['due'] ) : ?>
		<p><?php echo esc_html( sprintf( /* translators: %s: payment deadline */ __( 'Please pay by %s.', 'skaut-dance-events' ), $args['due'] ) ); ?></p>
	<?php endif; ?>
	<?php if ( array() !== array_filter( array_column( $args['tickets'], 'qr' ) ) ) : ?>
		<h3><?php esc_html_e( 'Your tickets', 'skaut-dance-events' ); ?></h3>
		<p><?php esc_html_e( 'Show the QR code of each ticket at the entrance, on your phone or printed.', 'skaut-dance-events' ); ?></p>
		<div class="sde-order__tickets">
			<?php foreach ( $args['tickets'] as $skaut_dance_events_ticket ) : ?>
				<?php $skaut_dance_events_label = implode( ' · ', array_filter( array( $skaut_dance_events_ticket['name'], $skaut_dance_events_ticket['place'], $skaut_dance_events_ticket['attendee'] ) ) ); ?>
				<figure class="sde-order__ticket">
					<img src="<?php echo esc_attr( $skaut_dance_events_ticket['qr'] ); ?>" alt="<?php echo esc_attr( sprintf( /* translators: %s: ticket type, place and attendee */ __( 'Ticket QR code: %s', 'skaut-dance-events' ), $skaut_dance_events_label ) ); ?>" width="200" height="200">
					<figcaption><?php echo esc_html( $skaut_dance_events_label ); ?></figcaption>
				</figure>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<?php if ( null !== $args['payment'] ) : ?>
		<dl class="sde-order__payment">
			<dt><?php esc_html_e( 'Account', 'skaut-dance-events' ); ?></dt>
			<dd><?php echo esc_html( $args['payment']['account'] ); ?></dd>
			<dt><?php esc_html_e( 'IBAN', 'skaut-dance-events' ); ?></dt>
			<dd><?php echo esc_html( $args['payment']['iban'] ); ?></dd>
			<?php if ( '' !== $args['payment']['holder'] ) : ?>
				<dt><?php esc_html_e( 'Account holder', 'skaut-dance-events' ); ?></dt>
				<dd><?php echo esc_html( $args['payment']['holder'] ); ?></dd>
			<?php endif; ?>
			<dt><?php esc_html_e( 'Variable symbol', 'skaut-dance-events' ); ?></dt>
			<dd><?php echo esc_html( $args['variable_symbol'] ); ?></dd>
			<dt><?php esc_html_e( 'Amount', 'skaut-dance-events' ); ?></dt>
			<dd><?php echo esc_html( $args['total'] ); ?></dd>
			<dt><?php esc_html_e( 'Message for the payee', 'skaut-dance-events' ); ?></dt>
			<dd><?php echo esc_html( $args['payment']['message'] ); ?></dd>
		</dl>
		<img class="sde-order__qr" src="<?php echo esc_attr( $args['payment']['qr'] ); ?>" alt="<?php esc_attr_e( 'QR Platba code for this payment', 'skaut-dance-events' ); ?>" width="200" height="200">
	<?php endif; ?>
</div>
