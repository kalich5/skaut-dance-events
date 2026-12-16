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

describe( 'order scanner', () => {
	afterEach( () => vi.unstubAllGlobals() );

	it( 'maps results to colours', () => {
		expect( tone( 'ready' ) ).toBe( 'ok' );
		expect( tone( 'duplicate' ) ).toBe( 'warn' );
		expect( tone( 'unpaid' ) ).toBe( 'error' );
		expect( tone( 'invalid' ) ).toBe( 'error' );
	} );

	it( 'shows the order and checks in only the ticked tickets', async () => {
		const fetch = vi
			.fn()
			.mockReturnValueOnce(
				reply( {
					result: 'ready',
					message: 'Paid – confirm who is here',
					order: {
						holder: 'Eva Malá',
						line: 'VS 2027000012 · 3 tickets',
						tickets: [
							{
								id: 7,
								label: 'Adult · t2:1',
								checked_in: true,
								state: 'Checked in at 19:00 by Door',
							},
							{
								id: 8,
								label: 'Adult · t2:2',
								checked_in: false,
								state: 'Paid, not checked in',
							},
							{
								id: 9,
								label: 'Adult · t2:3',
								checked_in: false,
								state: 'Paid, not checked in',
							},
						],
					},
				} )
			)
			.mockReturnValueOnce(
				reply( { checked_in: 1, message: '1 ticket checked in.' } )
			);

		vi.stubGlobal( 'fetch', fetch );
		document.body.innerHTML = FIXTURE;
		setupScan( document.querySelector< HTMLElement >( '.sde-scan' )! );
		expect(
			document.querySelector< HTMLElement >( '.sde-scan' )!.hidden
		).toBe( false );

		const result = scan( ' SDE1.5.12.x ' );

		await vi.waitFor( () =>
			expect( result.className ).toContain( 'sde-scan__result--ok' )
		);
		expect( result.textContent ).toContain( 'Eva Malá' );
		expect( result.textContent ).toContain( 'Checked in at 19:00' );
		expect( JSON.parse( fetch.mock.calls[ 0 ]![ 1 ].body ) ).toEqual( {
			event: 5,
			code: 'SDE1.5.12.x',
		} );
		expect( fetch.mock.calls[ 0 ]![ 1 ].headers[ 'X-WP-Nonce' ] ).toBe(
			'n'
		);

		const boxes = result.querySelectorAll< HTMLInputElement >(
			'input[type=checkbox]'
		);
		const confirm =
			result.querySelector< HTMLButtonElement >( '.sde-scan__confirm' )!;

		expect( boxes ).toHaveLength( 2 );
		expect( confirm.textContent ).toBe( 'Check in 2 tickets' );
		boxes[ 1 ]!.click();
		expect( confirm.textContent ).toBe( 'Check in 1 ticket' );

		confirm.click();
		await vi.waitFor( () =>
			expect( result.textContent ).toContain( '1 ticket checked in.' )
		);
		expect( JSON.parse( fetch.mock.calls[ 1 ]![ 1 ].body ) ).toEqual( {
			event: 5,
			items: [ 8 ],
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
						order: {
							holder: 'Eva',
							line: 'VS 1',
							tickets: [
								{
									id: 7,
									label: 'Adult',
									checked_in: true,
									state: 'Checked in at 19:00',
								},
							],
						},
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

		const result = scan( 'SDE1.5.12.x' );

		await vi.waitFor( () =>
			expect( result.className ).toContain( 'sde-scan__result--warn' )
		);
		expect( result.querySelector( '.sde-scan__confirm' ) ).toBeNull();
		expect( result.textContent ).toContain( 'Checked in at 19:00' );

		scan( 'SDE1.5.12.x' );
		await vi.waitFor( () =>
			expect( result.className ).toContain( 'sde-scan__result--error' )
		);
		expect( result.textContent ).toContain( 'not allowed' );
	} );
} );
