/**
 * Two visitors pick the same seat at once: exactly one holds it, the other is told and sees it taken (phase 37).
 */
import { expect, test } from '@playwright/test';

import { PAGE, seat } from './helpers';

const TAKEN = 'Someone else has just taken this seat. The map is updated.';

test( 'only one of two visitors gets the same seat', async ( { browser } ) => {
	const contexts = await Promise.all( [
		browser.newContext(),
		browser.newContext(),
	] );
	const pages = await Promise.all(
		contexts.map( ( context ) => context.newPage() )
	);

	await Promise.all( pages.map( ( page ) => page.goto( PAGE ) ) );
	await Promise.all(
		pages.map( ( page ) =>
			expect( seat( page, 8, 1 ) ).toHaveAttribute(
				'aria-disabled',
				'false'
			)
		)
	);
	await Promise.all( pages.map( ( page ) => seat( page, 8, 1 ).click() ) );

	await expect
		.poll( async () =>
			Promise.all(
				pages.map( ( page ) =>
					seat( page, 8, 1 ).getAttribute( 'aria-pressed' )
				)
			)
		)
		.toEqual( expect.arrayContaining( [ 'true', 'false' ] ) );

	const loser =
		'true' ===
		( await seat( pages[ 0 ]!, 8, 1 ).getAttribute( 'aria-pressed' ) )
			? pages[ 1 ]!
			: pages[ 0 ]!;

	await expect( loser.getByRole( 'status' ) ).toHaveText( TAKEN );
	await expect( seat( loser, 8, 1 ) ).toHaveAttribute(
		'aria-disabled',
		'true'
	);

	await Promise.all( contexts.map( ( context ) => context.close() ) );
} );
