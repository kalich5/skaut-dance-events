import { describe, expect, it } from 'vitest';

import { MAX_ZOOM, clamp, isZoomed, pan, zoomAt } from './zoom';

const hall = { x: 0, y: 0, width: 2000, height: 1000 };

describe( 'zoomAt', () => {
	it( 'keeps the given point in place', () => {
		const view = zoomAt( hall, hall, 2, 500, 250 );

		expect( view ).toEqual( { x: 250, y: 125, width: 1000, height: 500 } );
		// The point 500,250 sits at the same fraction of the view as before.
		expect( ( 500 - view.x ) / view.width ).toBeCloseTo( 500 / 2000 );
	} );

	it( 'stops at the maximum zoom and at the whole hall', () => {
		expect( zoomAt( hall, hall, 100, 1000, 500 ).width ).toBe(
			2000 / MAX_ZOOM
		);
		expect( zoomAt( hall, hall, 0.5, 1000, 500 ) ).toEqual( hall );
		expect( isZoomed( hall, hall ) ).toBe( false );
	} );
} );

describe( 'pan', () => {
	it( 'moves the view and keeps it inside the hall', () => {
		const view = { x: 500, y: 250, width: 1000, height: 500 };

		expect( pan( view, hall, 100, 50 ) ).toEqual( {
			...view,
			x: 400,
			y: 200,
		} );
		expect( pan( view, hall, 5000, -5000 ) ).toEqual( {
			...view,
			x: 0,
			y: 500,
		} );
	} );
} );

describe( 'clamp', () => {
	it( 'keeps the hall aspect ratio', () => {
		expect(
			clamp( { x: 0, y: 0, width: 4000, height: 10 }, hall )
		).toEqual( hall );
	} );
} );
