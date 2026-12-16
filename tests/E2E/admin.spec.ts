/**
 * The organizer's side on the demo data: statement import and matching, payment review, cancellation,
 * check-in and exports (phase 37). The tests share one site and run in order.
 */
import { readFileSync } from 'node:fs';

import { expect, test } from '@playwright/test';

import { EVENT, PAGE, login, screen, seat } from './helpers';

test.describe.configure( { mode: 'serial' } );

test.beforeEach( async ( { page } ) => {
	await login( page );
} );

test( 'an imported statement pays the matching order', async ( { page } ) => {
	// Demo order 8: two standing tickets, 500 Kč, pending.
	let content = await screen( page, 'orders', '&s=demo8%40example.org' );
	const row = content
		.getByRole( 'row' )
		.filter( { hasText: 'demo8@example.org' } );

	await expect( row ).toContainText( 'Pending payment' );
	const symbol = ( await row.getByRole( 'link' ).first().innerText() ).trim();
	const today = new Date()
		.toLocaleDateString( 'cs-CZ', {
			day: '2-digit',
			month: '2-digit',
			year: 'numeric',
		} )
		.replace( /\s/g, '' );

	content = await screen( page, 'payments' );
	await content.getByLabel( 'CSV file' ).setInputFiles( {
		name: 'e2e.csv',
		mimeType: 'text/csv',
		buffer: Buffer.from(
			`ID pohybu;Datum;Objem;Měna;VS;Protiúčet;Kód banky;Zpráva pro příjemce\ne2e-${ symbol };${ today };500.00;CZK;${ symbol };123456789;0300;Ples\n`
		),
	} );
	await content.getByRole( 'button', { name: 'Upload and preview' } ).click();
	await page
		.locator( '#wpbody-content' )
		.getByRole( 'button', { name: 'Import payments' } )
		.click();

	content = await screen( page, 'orders', '&s=demo8%40example.org' );
	await expect(
		content.getByRole( 'row' ).filter( { hasText: 'demo8@example.org' } )
	).toContainText( 'Paid' );
} );

test( 'a payment with an unknown variable symbol is resolved with a note', async ( {
	page,
} ) => {
	let content = await screen( page, 'payments', '&status=needs_review' );

	await content
		.getByRole( 'row' )
		.filter( { hasText: '1234567890' } )
		.getByRole( 'link', { name: 'Review' } )
		.click();
	content = page.locator( '#wpbody-content' );
	await content.getByLabel( 'Note' ).fill( 'Vráceno odesílateli (E2E).' );
	await content.getByRole( 'button', { name: 'Resolve with note' } ).click();

	content = await screen( page, 'payments', '&status=needs_review' );
	await expect(
		content.getByRole( 'row' ).filter( { hasText: '1234567890' } )
	).toHaveCount( 0 );
} );

test( 'a cancelled order frees its seat on the map', async ( { page } ) => {
	// Demo order 7: seat 1 at table 7, pending.
	await page.goto( PAGE );
	await expect( seat( page, 7, 1 ) ).toHaveAttribute(
		'aria-disabled',
		'true'
	);

	const content = await screen( page, 'orders', '&s=demo7%40example.org' );

	await content
		.getByRole( 'row' )
		.filter( { hasText: 'demo7@example.org' } )
		.getByRole( 'link' )
		.first()
		.click();
	await page
		.locator( '#wpbody-content' )
		.getByRole( 'button', { name: 'Cancel order' } )
		.click();
	await expect( page.locator( '#wpbody-content' ) ).toContainText(
		'Cancelled'
	);

	await page.goto( PAGE );
	await expect( seat( page, 7, 1 ) ).toHaveAttribute(
		'aria-disabled',
		'false'
	);
} );

test( 'a ticket is checked in and the check-in undone', async ( { page } ) => {
	// Demo order 1: a whole table of eight, three tickets checked in.
	const content = await screen(
		page,
		'checkin',
		`&event=${ EVENT }&s=Nov%C3%A1kov%C3%A1`
	);
	const undo = content.getByRole( 'button', { name: /^Undo check-in:/ } );

	await expect( undo ).toHaveCount( 3 );
	await content
		.getByRole( 'button', { name: /^Check in:/ } )
		.first()
		.click();
	await expect(
		page
			.locator( '#wpbody-content' )
			.getByRole( 'button', { name: /^Undo check-in:/ } )
	).toHaveCount( 4 );

	await page
		.locator( '#wpbody-content' )
		.getByRole( 'button', { name: /^Undo check-in:/ } )
		.first()
		.click();
	await expect(
		page
			.locator( '#wpbody-content' )
			.getByRole( 'button', { name: /^Undo check-in:/ } )
	).toHaveCount( 3 );
} );

test( 'the paid order page offers the entrance QR code and the PDF', async ( {
	page,
} ) => {
	await page.goto( process.env.E2E_ORDER_URL ?? '' );
	await expect(
		page.getByRole( 'img', { name: 'Entrance QR code of this order' } )
	).toBeVisible();

	const [ download ] = await Promise.all( [
		page.waitForEvent( 'download' ),
		page.getByRole( 'link', { name: 'Download tickets (PDF)' } ).click(),
	] );

	expect( download.suggestedFilename() ).toMatch( /^tickets-\d+\.pdf$/ );
	expect(
		readFileSync( await download.path() )
			.subarray( 0, 5 )
			.toString()
	).toBe( '%PDF-' );
} );

test( 'a scanned order code checks in the guests who are here', async ( {
	page,
} ) => {
	// A barcode reader types the code and Enter into the focused field.
	const content = await screen( page, 'checkin', `&event=${ EVENT }` );
	const field = content.getByLabel(
		'Ticket code (camera or barcode reader)'
	);
	const result = content.getByRole( 'status' ).last();
	const scan = async ( code: string ) => {
		await field.fill( code );
		await field.press( 'Enter' );
	};

	await expect( field ).toBeFocused();
	await scan( process.env.E2E_TICKET_CODE ?? '' );
	await expect( result ).toContainText( 'Paid – confirm who is here' );
	await expect( result ).toContainText( 'Petr Svoboda' );

	// One guest has not come yet.
	await result.getByRole( 'checkbox' ).last().uncheck();
	await result.getByRole( 'button', { name: 'Check in 1 ticket' } ).click();
	await expect( result ).toContainText( '1 ticket checked in.' );

	await scan( process.env.E2E_TICKET_CODE ?? '' );
	await expect( result.getByRole( 'checkbox' ) ).toHaveCount( 1 );
	await result.getByRole( 'button', { name: 'Check in 1 ticket' } ).click();
	await expect( result ).toContainText( '1 ticket checked in.' );

	await scan( process.env.E2E_TICKET_CODE ?? '' );
	await expect( result ).toContainText( 'Already checked in' );

	await scan( 'SDE1.1.1.AAAAAAAAAAAAAAAAAAAAAA' );
	await expect( result ).toContainText( 'Not a valid ticket' );
} );

test( 'the check-in list downloads as CSV', async ( { page } ) => {
	const content = await screen( page, 'overview', `&event=${ EVENT }` );
	const [ download ] = await Promise.all( [
		page.waitForEvent( 'download' ),
		content
			.getByRole( 'link', { name: 'Check-in list', exact: true } )
			.click(),
	] );
	const path = await download.path();
	const { readFile } = await import( 'node:fs/promises' );
	const text = ( await readFile( path ) ).toString( 'utf8' );

	expect( download.suggestedFilename() ).toMatch( /\.csv$/ );
	expect( text.split( '\n' )[ 0 ] ).toContain( 'Attendee' );
	expect( text ).toContain( 'Nováková' );
} );
