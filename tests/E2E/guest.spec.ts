/**
 * Guest purchase on the public page: seats, a whole table, checkout and the payment details (phase 37).
 * Runs on a desktop and a phone; each project buys different seats of the demo hall.
 */
import { expect, test } from '@playwright/test';

import { PAGE, seat } from './helpers';

test( 'a guest buys seats and gets the payment details', async ( {
	page,
}, testInfo ) => {
	const phone = 'phone' === testInfo.project.name;

	await page.goto( PAGE );
	await expect(
		page.getByRole( 'group', {
			name: /Hall map of \[DEMO\] Skautský ples/,
		} )
	).toBeVisible();

	await seat( page, 5, phone ? 2 : 1 ).click();
	await expect( seat( page, 5, phone ? 2 : 1 ) ).toHaveAttribute(
		'aria-pressed',
		'true'
	);

	if ( ! phone ) {
		await page.getByRole( 'button', { name: /^Whole table 6,/ } ).click();
		await expect( seat( page, 6, 8 ) ).toHaveAttribute(
			'aria-pressed',
			'true'
		);
	}

	const cart = page.getByRole( 'region', { name: 'Your selection' } );
	const show = page.getByRole( 'button', { name: 'Show selection' } );

	if ( await show.isVisible() ) {
		await show.click();
	}

	await expect( cart.getByText( /Total:/ ) ).toBeVisible();
	await cart.getByRole( 'button', { name: 'Continue' } ).click();
	await cart.getByLabel( 'First name' ).fill( 'E2E' );
	await cart.getByLabel( 'Last name' ).fill( phone ? 'Phone' : 'Desktop' );
	await cart
		.getByLabel( 'Email' )
		.fill( `e2e-${ testInfo.project.name }@example.org` );
	await cart.getByLabel( 'Phone' ).fill( '+420 777 123 456' );
	await cart.getByLabel( /I agree to the processing/ ).check();
	await cart.getByRole( 'button', { name: 'Place order' } ).click();

	const placed = page.getByRole( 'region', { name: 'Order placed' } );

	await expect( placed ).toContainText( /Variable symbol: \d+/ );
	await expect( placed ).toContainText( phone ? /\b450\b/ : /3[\s,.]?650/ );
	await expect(
		placed.getByRole( 'img', {
			name: 'QR Platba code with the payment details',
		} )
	).toBeVisible();

	// Another visitor sees the bought seats taken.
	await page.goto( PAGE );
	await expect( seat( page, 5, phone ? 2 : 1 ) ).toHaveAttribute(
		'aria-disabled',
		'true'
	);
} );
