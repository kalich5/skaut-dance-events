import { describe, expect, it, vi } from 'vitest';

import {
	HEADER,
	attendeeSlots,
	svgImage,
	call,
	failure,
	formatPrice,
	ownSeats,
	readStored,
	remaining,
	rovingIndex,
	ticketCount,
	storageKey,
	url,
	type Reservation,
} from './reservation';

const now = new Date( '2026-12-15T10:00:00Z' );

const reservation: Reservation = {
	event: 3,
	expires_at: '2026-12-15T10:15:00Z',
	ticket_count: 9,
	items: [
		{
			id: 1,
			kind: 'table',
			ticket_type: 2,
			object_id: 't1',
			seats: [ 't1:1', 't1:2' ],
			quantity: 8,
			price: { amount: 250000, currency: 'CZK' },
		},
		{
			id: 2,
			kind: 'standing',
			ticket_type: 5,
			object_id: null,
			seats: [],
			quantity: 1,
			price: null,
		},
	],
	total: { amount: 250000, currency: 'CZK' },
};

describe( 'storage', () => {
	it( 'keys tokens by site and event', () => {
		expect( storageKey( 'https://a.cz/one/wp-json/x', 3 ) ).not.toBe(
			storageKey( 'https://a.cz/two/wp-json/x', 3 )
		);
	} );

	it( 'reads only valid, unexpired tokens', () => {
		const stored = { token: 'abc', expires: '2026-12-15T10:15:00Z' };

		expect( readStored( JSON.stringify( stored ), now ) ).toEqual( stored );
		expect(
			readStored(
				JSON.stringify( {
					...stored,
					expires: '2026-12-15T09:59:59Z',
				} ),
				now
			)
		).toBeNull();
		expect( readStored( '{broken', now ) ).toBeNull();
		expect( readStored( null, now ) ).toBeNull();
		expect( readStored( '{"token":1}', now ) ).toBeNull();
	} );
} );

describe( 'failure', () => {
	it( 'maps REST errors', () => {
		expect( failure( 409 ) ).toBe( 'taken' );
		expect( failure( 404 ) ).toBe( 'expired' );
		expect( failure( 429 ) ).toBe( 'rate_limited' );
		expect( failure( 422, 'limit_exceeded' ) ).toBe( 'limit' );
		expect( failure( 422, 'capacity' ) ).toBe( 'capacity' );
		expect( failure( 422, 'not_a_table' ) ).toBe( 'not_on_sale' );
		expect( failure( 422, 'required', 'email' ) ).toBe( 'invalid' );
		expect( failure( 500 ) ).toBe( 'error' );
	} );
} );

describe( 'call', () => {
	it( 'sends the token header and JSON body', async () => {
		const fetcher = vi.fn( async () =>
			Response.json( reservation, { status: 200 } )
		);
		const result = await call(
			fetcher as unknown as typeof fetch,
			'https://a.cz/x',
			'POST',
			'tok',
			{ seat: 't1:1' }
		);
		const init = fetcher.mock.calls[ 0 ] as unknown as [
			string,
			RequestInit,
		];
		const headers = init[ 1 ].headers as Record< string, string >;

		expect( result ).toEqual( { ok: true, data: reservation } );
		expect( headers[ HEADER ] ).toBe( 'tok' );
		expect( init[ 1 ].body ).toBe( '{"seat":"t1:1"}' );
		expect( init[ 1 ].credentials ).toBe( 'omit' );
	} );

	it( 'sends no token header without a token and maps errors', async () => {
		const fetcher = vi.fn( async () =>
			Response.json(
				{
					code: 'sde_invalid_reservation',
					data: { error: 'capacity' },
				},
				{ status: 422 }
			)
		);
		const result = await call(
			fetcher as unknown as typeof fetch,
			'https://a.cz/x',
			'GET',
			''
		);
		const init = fetcher.mock.calls[ 0 ] as unknown as [
			string,
			RequestInit,
		];

		expect( result ).toEqual( {
			ok: false,
			failure: 'capacity',
			error: 'capacity',
		} );
		expect(
			( init[ 1 ].headers as Record< string, string > )[ HEADER ]
		).toBeUndefined();
	} );

	it( 'turns a network error into a failure', async () => {
		const fetcher = vi.fn( async () => {
			throw new TypeError( 'offline' );
		} );

		expect(
			await call(
				fetcher as unknown as typeof fetch,
				'https://a.cz/x',
				'GET',
				''
			)
		).toEqual( { ok: false, failure: 'error' } );
	} );
} );

describe( 'attendeeSlots', () => {
	it( 'gives every seat and standing ticket a key', () => {
		const standing = { ...reservation.items[ 1 ]!, quantity: 2 };

		expect(
			attendeeSlots( {
				...reservation,
				items: [ reservation.items[ 0 ]!, standing ],
			} ).map( ( slot ) => slot.key )
		).toEqual( [ 't1:1', 't1:2', '2-1', '2-2' ] );
		expect( attendeeSlots( null ) ).toEqual( [] );
	} );
} );

describe( 'svgImage', () => {
	it( 'turns server SVG into an image URL', () => {
		expect( svgImage( '<svg a="1"/>' ) ).toBe(
			'data:image/svg+xml;charset=utf-8,%3Csvg%20a%3D%221%22%2F%3E'
		);
	} );
} );

describe( 'url', () => {
	it( 'joins pretty and plain permalinks', () => {
		expect( url( 'https://a.cz/wp-json/sde/v1', '/events/3' ) ).toBe(
			'https://a.cz/wp-json/sde/v1/events/3'
		);
		expect( url( 'https://a.cz/wp-json/sde/v1/', '/events/3' ) ).toBe(
			'https://a.cz/wp-json/sde/v1/events/3'
		);
		expect( url( 'https://a.cz/?rest_route=/sde/v1', '/events/3' ) ).toBe(
			'https://a.cz/?rest_route=/sde/v1/events/3'
		);
	} );
} );

describe( 'ownSeats', () => {
	it( 'maps every held seat to its item', () => {
		const seats = ownSeats( reservation );

		expect( [ ...seats.keys() ] ).toEqual( [ 't1:1', 't1:2' ] );
		expect( seats.get( 't1:2' )?.id ).toBe( 1 );
		expect( ownSeats( null ).size ).toBe( 0 );
	} );
} );

describe( 'formatting', () => {
	it( 'formats minor units as currency', () => {
		expect( formatPrice( { amount: 250050, currency: 'CZK' }, 'en' ) ).toBe(
			new Intl.NumberFormat( 'en', {
				style: 'currency',
				currency: 'CZK',
			} ).format( 2500.5 )
		);
	} );

	it( 'counts down to zero', () => {
		expect( remaining( '2026-12-15T10:12:05Z', now ) ).toBe( '12:05' );
		expect( remaining( '2026-12-15T10:00:00.400Z', now ) ).toBe( '0:01' );
		expect( remaining( '2026-12-15T09:00:00Z', now ) ).toBe( '0:00' );
	} );
} );

describe( 'rovingIndex', () => {
	it( 'moves through the seats and stops at the ends', () => {
		expect( rovingIndex( 'ArrowRight', 0, 3 ) ).toBe( 1 );
		expect( rovingIndex( 'ArrowDown', 2, 3 ) ).toBe( 2 );
		expect( rovingIndex( 'ArrowLeft', 0, 3 ) ).toBe( 0 );
		expect( rovingIndex( 'ArrowUp', 2, 3 ) ).toBe( 1 );
		expect( rovingIndex( 'Home', 2, 3 ) ).toBe( 0 );
		expect( rovingIndex( 'End', 0, 3 ) ).toBe( 2 );
		expect( rovingIndex( 'a', 0, 3 ) ).toBeNull();
	} );
} );

describe( 'ticketCount', () => {
	it( 'adds the quantities', () => {
		expect( ticketCount( reservation.items ) ).toBe( 9 );
		expect( ticketCount( [] ) ).toBe( 0 );
	} );
} );
