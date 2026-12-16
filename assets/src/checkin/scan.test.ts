// @vitest-environment jsdom
/**
 * The scanner screen (ADR-0046): the field sends the code, the answer colours the screen and offers the rest of
 * the order.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';

import { setupScan, tone } from './scan';

const FIXTURE = `
<section class="sde-scan" hidden data-api="https://example.org/wp-json/skaut-dance-events/v1" data-nonce="n" data-event="5">
	<form class="sde-scan__form"><input class="sde-scan__code"><button type="submit">Check</button></form>
	<div class="sde-scan__result" role="status"></div>
</section>`;

const reply = ( body: object, ok = true ) =>
	Promise.resolve( {
		ok,
		status: ok ? 200 : 403,
		json: () => Promise.resolve( body ),
	} );

function scan( code: string ): HTMLElement {
	const root = document.querySelector< HTMLElement >( '.sde-scan' )!;
	const input = root.querySelector< HTMLInputElement >( '.sde-scan__code' )!;

	input.value = code;
	root.querySelector( 'form' )!.dispatchEvent(
		new Event( 'submit', { cancelable: true } )
	);

	return root.querySelector< HTMLElement >( '.sde-scan__result' )!;
}

describe( 'ticket scanner', () => {
	afterEach( () => vi.unstubAllGlobals() );

	it( 'maps results to colours', () => {
		expect( tone( 'checked_in' ) ).toBe( 'ok' );
		expect( tone( 'duplicate' ) ).toBe( 'warn' );
		expect( tone( 'unpaid' ) ).toBe( 'error' );
		expect( tone( 'invalid' ) ).toBe( 'error' );
	} );

	it( 'checks a code in and then the rest of the order', async () => {
		const fetch = vi
			.fn()
			.mockReturnValueOnce(
				reply( {
					result: 'checked_in',
					message: 'Checked in',
					ticket: {
						holder: 'Eva',
						line: 'Adult · t2:1',
						state: 'Checked in at 19:00',
					},
					pending: [ 8, 9 ],
				} )
			)
			.mockReturnValueOnce(
				reply( {
					checked_in: 2,
					message: '2 more tickets checked in.',
				} )
			);

		vi.stubGlobal( 'fetch', fetch );
		document.body.innerHTML = FIXTURE;
		setupScan( document.querySelector< HTMLElement >( '.sde-scan' )! );
		expect(
			document.querySelector< HTMLElement >( '.sde-scan' )!.hidden
		).toBe( false );

		const result = scan( ' SDE1.5.7.x ' );

		await vi.waitFor( () =>
			expect( result.className ).toContain( 'sde-scan__result--ok' )
		);
		expect( result.textContent ).toContain( 'Eva' );
		expect( JSON.parse( fetch.mock.calls[ 0 ]![ 1 ].body ) ).toEqual( {
			event: 5,
			code: 'SDE1.5.7.x',
		} );
		expect( fetch.mock.calls[ 0 ]![ 1 ].headers[ 'X-WP-Nonce' ] ).toBe(
			'n'
		);

		result.querySelector< HTMLButtonElement >( '.sde-scan__more' )!.click();
		await vi.waitFor( () =>
			expect( result.textContent ).toContain(
				'2 more tickets checked in.'
			)
		);
		expect( JSON.parse( fetch.mock.calls[ 1 ]![ 1 ].body ) ).toEqual( {
			event: 5,
			items: [ 8, 9 ],
		} );
	} );

	it( 'shows refusals and errors in red or orange', async () => {
		vi.stubGlobal(
			'fetch',
			vi
				.fn()
				.mockReturnValueOnce(
					reply( {
						result: 'duplicate',
						message: 'Already checked in',
						ticket: null,
						pending: [ 3 ],
					} )
				)
				.mockReturnValueOnce(
					reply(
						{ message: 'Sorry, you are not allowed to do that.' },
						false
					)
				)
		);
		document.body.innerHTML = FIXTURE;
		setupScan( document.querySelector< HTMLElement >( '.sde-scan' )! );

		const result = scan( 'SDE1.5.7.x' );

		await vi.waitFor( () =>
			expect( result.className ).toContain( 'sde-scan__result--warn' )
		);
		expect( result.querySelector( '.sde-scan__more' ) ).toBeNull();

		scan( 'SDE1.5.7.x' );
		await vi.waitFor( () =>
			expect( result.className ).toContain( 'sde-scan__result--error' )
		);
		expect( result.textContent ).toContain( 'not allowed' );
	} );
} );
