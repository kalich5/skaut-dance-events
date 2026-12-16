/**
 * The public reservation API of the hall map (ADR-0022, ADR-0023): REST calls, the stored token and formatting.
 * No DOM here, so it is unit tested; the server stays the only source of items and prices.
 */

export const HEADER = 'X-SDE-Reservation';

export interface Price {
	amount: number;
	currency: string;
}

export interface Item {
	id: number;
	kind: 'seat' | 'table' | 'standing';
	ticket_type: number;
	object_id: string | null;
	seats: string[];
	quantity: number;
	price: Price | null;
}

export interface Reservation {
	event: number;
	expires_at: string;
	ticket_count: number;
	items: Item[];
	total: Price | null;
}

export type Failure =
	| 'taken'
	| 'expired'
	| 'limit'
	| 'capacity'
	| 'not_on_sale'
	| 'rate_limited'
	| 'invalid'
	| 'error';

export type Result< T > =
	| { ok: true; data: T }
	| { ok: false; failure: Failure; field?: string; error?: string };

export interface Order {
	variable_symbol: string;
	status: string;
	total: Price;
	due_at: string;
	payment: Payment | null;
}

export interface Payment {
	account: string;
	iban: string;
	holder: string;
	message: string;
	qr_svg: string;
}

export interface Slot {
	key: string;
	item: Item;
	index: number;
}

export interface Stored {
	token: string;
	expires: string;
}

type Fetch = typeof fetch;

/**
 * The storage key: the REST root differs per site, so sites sharing an origin do not mix up their tokens.
 *
 * @param api   The REST root of the site.
 * @param event The event ID.
 */
export function storageKey( api: string, event: number ): string {
	return `sde-reservation:${ api }:${ event }`;
}

/**
 * The stored token, or null when there is none or it has expired.
 *
 * @param raw The stored JSON.
 * @param now The current time.
 */
export function readStored( raw: string | null, now: Date ): Stored | null {
	try {
		const stored = JSON.parse( raw ?? 'null' ) as Partial< Stored > | null;

		if (
			typeof stored?.token === 'string' &&
			typeof stored.expires === 'string' &&
			Date.parse( stored.expires ) > now.getTime()
		) {
			return { token: stored.token, expires: stored.expires };
		}
	} catch {
		// A broken value counts as none.
	}

	return null;
}

/**
 * What went wrong, from the status and the error code of a REST response.
 *
 * @param status The HTTP status.
 * @param error  The `data.error` code of a 422 response.
 * @param field  The `data.field` of an invalid order.
 */
export function failure(
	status: number,
	error?: string,
	field?: string
): Failure {
	if ( 409 === status ) {
		return 'taken';
	}

	if ( 404 === status ) {
		return 'expired';
	}

	if ( 429 === status ) {
		return 'rate_limited';
	}

	if ( 422 === status ) {
		if ( field ) {
			return 'invalid';
		}

		if ( 'limit_exceeded' === error ) {
			return 'limit';
		}

		return 'capacity' === error ? 'capacity' : 'not_on_sale';
	}

	return 'error';
}

/**
 * Calls the API.
 *
 * @param fetcher The fetch function.
 * @param address The URL.
 * @param method  The method.
 * @param token   The reservation token; '' for none.
 * @param body    The JSON body.
 */
export async function call< T >(
	fetcher: Fetch,
	address: string,
	method: string,
	token: string,
	body?: Record< string, unknown >
): Promise< Result< T > > {
	const headers: Record< string, string > = { Accept: 'application/json' };

	if ( '' !== token ) {
		headers[ HEADER ] = token;
	}

	if ( body ) {
		headers[ 'Content-Type' ] = 'application/json';
	}

	try {
		const response = await fetcher( address, {
			method,
			headers,
			body: body ? JSON.stringify( body ) : undefined,
			credentials: 'omit',
			cache: 'no-store',
		} );
		const data = ( await response.json() ) as unknown;

		if ( response.ok ) {
			return { ok: true, data: data as T };
		}

		const details = (
			data as { data?: { error?: string; field?: string } } | null
		 )?.data;

		return {
			ok: false,
			failure: failure( response.status, details?.error, details?.field ),
			field: details?.field,
			error: details?.error,
		};
	} catch {
		return { ok: false, failure: 'error' };
	}
}

/**
 * A REST URL; works with pretty permalinks and with `?rest_route=`.
 *
 * @param api  The REST root, e.g. `https://example.org/wp-json/skaut-dance-events/v1`.
 * @param path The route, starting with `/`.
 */
export function url( api: string, path: string ): string {
	const [ base = '', query ] = api.split( '?' );

	return query
		? `${ base }?${ query }${ path }`
		: `${ base.replace( /\/$/, '' ) }${ path }`;
}

/**
 * The seats of the reservation: seat key → the item holding it.
 *
 * @param reservation The reservation, or null.
 */
export function ownSeats(
	reservation: Reservation | null
): Map< string, Item > {
	const seats = new Map< string, Item >();

	reservation?.items.forEach( ( item ) =>
		item.seats.forEach( ( seat ) => seats.set( seat, item ) )
	);

	return seats;
}

/**
 * A price for people, in the page language. Minor units are hundredths.
 *
 * @param price  The price.
 * @param locale The language.
 */
export function formatPrice( price: Price, locale: string ): string {
	// shortcut: assumes two decimal places (CZK, EUR); use the currency's exponent when such a currency is added.
	return new Intl.NumberFormat( locale, {
		style: 'currency',
		currency: price.currency,
	} ).format( price.amount / 100 );
}

/**
 * The time left as m:ss; 0:00 when it is over.
 *
 * @param expires The expiry.
 * @param now     The current time.
 */
/**
 * The seat the arrow keys move to (ADR-0036): one tab stop for the whole map, arrows go through the seats.
 *
 * @param key    The pressed key.
 * @param index  The focused seat.
 * @param length The number of seats.
 * @return The index to focus, or null when the key does not move.
 */
export function rovingIndex(
	key: string,
	index: number,
	length: number
): number | null {
	switch ( key ) {
		case 'ArrowRight':
		case 'ArrowDown':
			return Math.min( index + 1, length - 1 );
		case 'ArrowLeft':
		case 'ArrowUp':
			return Math.max( index - 1, 0 );
		case 'Home':
			return 0;
		case 'End':
			return length - 1;
		default:
			return null;
	}
}

/**
 * The number of tickets in a selection (a whole table counts its seats).
 *
 * @param items The reservation items.
 * @return The number of tickets.
 */
export function ticketCount( items: Item[] ): number {
	return items.reduce( ( sum, item ) => sum + item.quantity, 0 );
}

export function remaining( expires: string, now: Date ): string {
	const seconds = Math.max(
		0,
		Math.ceil( ( Date.parse( expires ) - now.getTime() ) / 1000 )
	);

	return `${ Math.floor( seconds / 60 ) }:${ String( seconds % 60 ).padStart(
		2,
		'0'
	) }`;
}

/**
 * One attendee name slot per ticket: the seat key, or `<item>-<n>` for standing tickets (as checkout expects).
 *
 * @param reservation The reservation, or null.
 */
export function attendeeSlots( reservation: Reservation | null ): Slot[] {
	return ( reservation?.items ?? [] ).flatMap( ( item ) =>
		item.seats.length > 0
			? item.seats.map( ( key, index ) => ( { key, item, index } ) )
			: Array.from( { length: item.quantity }, ( _, index ) => ( {
					key: `${ item.id }-${ index + 1 }`,
					item,
					index,
				} ) )
	);
}

/**
 * A QR SVG from the server as an image URL; an `<img>` never runs anything inside the SVG.
 *
 * @param svg The SVG markup.
 */
export function svgImage( svg: string ): string {
	return `data:image/svg+xml;charset=utf-8,${ encodeURIComponent( svg ) }`;
}
