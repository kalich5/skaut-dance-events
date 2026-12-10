<?php
/**
 * Shown instead of a public part when its event does not exist or is not public (ADR-0020).
 *
 * Override it by copying this file to `<your theme>/skaut-dance-events/unavailable.php`.
 * Variables in `$args`:
 * - `wrapper` string Block wrapper attributes, already escaped.
 * - `message` string The message.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

?>
<div <?php echo $args['wrapper']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<p class="sde-hall-map__sales"><?php echo esc_html( $args['message'] ); ?></p>
</div>
