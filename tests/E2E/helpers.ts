/**
 * Shared steps of the end-to-end tests (phase 37, ADR-0044).
 */
import { expect, type Locator, type Page } from '@playwright/test';

/** The public page with the Hall map and Order blocks. */
export const PAGE = process.env.E2E_PAGE ?? '/ples/';

/** The demo event. */
export const EVENT = process.env.E2E_EVENT ?? '1';

/**
 * Signs in to the WordPress admin with the test administrator CI created.
 *
 * @param page The page.
 */
export async function login( page: Page ): Promise< void > {
	await page.goto( '/wp-login.php' );
	await page
		.getByLabel( 'Username or Email Address' )
		.fill( process.env.E2E_USER ?? 'admin' );
	await page
		.getByLabel( 'Password', { exact: true } )
		.fill( process.env.E2E_PASSWORD ?? '' );
	await page.getByRole( 'button', { name: 'Log In' } ).click();
	await expect( page ).toHaveURL( /wp-admin/, { timeout: 30_000 } );
}

/**
 * Opens a screen of the plugin and returns its content area (without the admin menu).
 *
 * @param page  The page, signed in.
 * @param slug  The screen slug after `skaut-dance-events-`.
 * @param query More query arguments, each starting with `&`.
 */
export async function screen(
	page: Page,
	slug: string,
	query = ''
): Promise< Locator > {
	await page.goto(
		`/wp-admin/admin.php?page=skaut-dance-events-${ slug }${ query }`
	);

	return page.locator( '#wpbody-content' );
}

/**
 * A seat of the public hall map.
 *
 * @param page   The page.
 * @param table  The table number.
 * @param number The seat label.
 */
export function seat( page: Page, table: number, number: number ): Locator {
	return page.getByRole( 'button', {
		name: new RegExp( `^Table ${ table }, seat ${ number } –` ),
	} );
}
