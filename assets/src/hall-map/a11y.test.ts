// @vitest-environment jsdom
/**
 * Accessibility checks of the public hall map (ADR-0036): axe-core over the block markup and the keyboard model.
 * The fixture mirrors `templates/hall-map.php` and `Hall_Map_Svg` while sales are open; keep them in step.
 */
import axe from 'axe-core';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { setupCart } from './cart';

const seat = ( id: string, x: number, state: string ): string =>
	`<g class="sde-hall-map__seat sde-hall-map__seat--${ state }" data-state="${ state }" data-seat="${ id }" role="button" tabindex="0" aria-pressed="false" aria-disabled="${
		'available' === state ? 'false' : 'true'
	}" aria-label="Table 1, seat ${ id } – Adult, 300 Kč"><circle cx="${ x }" cy="20" r="10"/><title>Seat ${ id }</title></g>`;

const FIXTURE = `
<main>
<div class="sde-hall-map" data-event="5" data-api="https://example.org/wp-json/skaut-dance-events/v1">
	<p class="sde-hall-map__sales">Sales are open.</p>
	<div class="sde-hall-map__controls">
		<button type="button" class="sde-hall-map__button" data-zoom="in" aria-label="Zoom in">+</button>
		<button type="button" class="sde-hall-map__button" data-zoom="out" aria-label="Zoom out">−</button>
		<button type="button" class="sde-hall-map__button" data-zoom="reset">Whole hall</button>
	</div>
	<div class="sde-hall-map__viewport">
		<svg class="sde-hall-map__svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 40" role="group" aria-labelledby="m-title m-desc"><title id="m-title">Hall map of Ball</title><desc id="m-desc">2 seats are available now. Move between seats with the arrow keys and select with Enter or Space.</desc>
			${ seat( 't1:1', 20, 'available' ) }${ seat( 't1:2', 60, 'available' ) }${ seat( 't1:3', 100, 'reserved' ) }
		</svg>
	</div>
	<ul class="sde-hall-map__legend"><li><span class="sde-hall-map__swatch" aria-hidden="true"></span> Available</li></ul>
	<div class="sde-hall-map__table"><table class="sde-hall-map__summary"><caption>Tickets for Ball</caption>
		<thead><tr><th scope="col">Ticket type</th><th scope="col">Price</th><th scope="col">Standing tickets</th></tr></thead>
		<tbody><tr><th scope="row">Standing</th><td>200 Kč</td><td><span class="sde-hall-map__add" data-type="2" data-name="Standing"><input type="number" class="sde-hall-map__quantity" min="1" max="100" value="1" aria-label="Number of tickets: Standing"><button type="button" class="sde-hall-map__button">Add</button></span></td></tr></tbody>
	</table></div>
	<p class="sde-hall-map__status" role="status" aria-live="polite"></p>
	<section class="sde-hall-map__cart" aria-label="Your selection">
		<h2 class="sde-hall-map__cart-title">Your selection</h2>
		<p class="sde-hall-map__timer"></p>
		<ul class="sde-hall-map__items"></ul>
		<p class="sde-hall-map__total"></p>
		<div class="sde-hall-map__actions">
			<button type="button" class="sde-hall-map__button" data-cart="release">Release all</button>
			<button type="button" class="sde-hall-map__button sde-hall-map__button--primary" data-cart="continue" disabled>Continue</button>
		</div>
		<form id="c" class="sde-hall-map__checkout" novalidate>
			<h3>Your details</h3>
			<p class="sde-hall-map__field"><label for="c-first_name">First name</label><input id="c-first_name" name="first_name" type="text" autocomplete="given-name" required aria-describedby="c-first_name-error"><span id="c-first_name-error"></span></p>
			<p class="sde-hall-map__field"><label for="c-email">Email</label><input id="c-email" name="email" type="email" autocomplete="email" required aria-describedby="c-email-error"><span id="c-email-error"></span></p>
			<fieldset><legend>Names on the tickets (optional)</legend><div class="sde-hall-map__attendee-list"></div></fieldset>
			<p class="sde-hall-map__field"><input id="c-consent" name="consent" type="checkbox" required aria-describedby="c-consent-error"><label for="c-consent">I agree.</label><span id="c-consent-error"></span></p>
			<button type="submit" class="sde-hall-map__button sde-hall-map__button--primary">Place order</button>
		</form>
	</section>
	<section class="sde-hall-map__confirmation" hidden tabindex="-1" aria-label="Order placed"></section>
</div>
</main>`;

describe( 'hall map accessibility', () => {
	beforeEach( () => {
		vi.useFakeTimers();
		// The cart loads availability on start; the request never answers here.
		vi.stubGlobal(
			'fetch',
			vi.fn( () => new Promise( () => {} ) )
		);
		document.documentElement.lang = 'en';
		document.title = 'Ball';
		document.body.innerHTML = FIXTURE;
		setupCart( document.querySelector< HTMLElement >( '.sde-hall-map' )! );
	} );

	afterEach( () => {
		vi.useRealTimers();
		vi.unstubAllGlobals();
	} );

	it( 'has no axe violations (WCAG 2.2 A/AA)', async () => {
		vi.useRealTimers();
		const result = await axe.run( document.body, {
			runOnly: [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ],
			// jsdom has no layout, so colour contrast cannot be computed here.
			rules: { 'color-contrast': { enabled: false } },
		} );

		expect( result.passes.length ).toBeGreaterThan( 10 );
		expect(
			result.violations.map( ( violation ) => violation.id )
		).toEqual( [] );
	} );

	it( 'makes the map one tab stop and moves with the arrow keys', () => {
		const seats = [
			...document.querySelectorAll< SVGGElement >( '[data-seat]' ),
		];

		expect(
			seats.map( ( item ) => item.getAttribute( 'tabindex' ) )
		).toEqual( [ '0', '-1', '-1' ] );

		seats[ 0 ]!.focus();
		seats[ 0 ]!.dispatchEvent(
			new KeyboardEvent( 'keydown', { key: 'ArrowRight', bubbles: true } )
		);

		expect( seats[ 0 ]!.ownerDocument.activeElement ).toBe( seats[ 1 ] );
		expect(
			seats.map( ( item ) => item.getAttribute( 'tabindex' ) )
		).toEqual( [ '-1', '0', '-1' ] );

		seats[ 1 ]!.dispatchEvent(
			new KeyboardEvent( 'keydown', { key: 'End', bubbles: true } )
		);

		expect( seats[ 0 ]!.ownerDocument.activeElement ).toBe( seats[ 2 ] );
	} );
} );
