import { describe, expect, it } from 'vitest';

import cases from '../../../tests/Fixtures/table-seats.json';
import { documentFixture } from './fixtures';
import {
	fitToCanvas,
	objectIndexFromPath,
	phpRound,
	seatCount,
	snap,
	tableCount,
	tableSeats,
	validate,
	type HallObject,
	type Layout,
} from './layout';

function withObject( index: number, patch: Partial< HallObject > ): Layout {
	const layout = documentFixture();
	layout.objects[ index ] = {
		...( layout.objects[ index ] as HallObject ),
		...patch,
	};

	return layout;
}

describe( 'tableSeats', () => {
	it.each( cases.map( ( item, index ) => [ index, item ] as const ) )(
		'places seats like the PHP Table_Seats (case %i)',
		( _index, item ) => {
			expect(
				tableSeats( {
					id: 't',
					type: 'table',
					rotation: 0,
					...( item.table as Partial< HallObject > ),
				} as HallObject )
			).toEqual( item.seats );
		}
	);
} );

describe( 'counts', () => {
	it( 'counts sellable seats and tables', () => {
		expect( seatCount( documentFixture() ) ).toBe( 14 );
		expect( tableCount( documentFixture() ) ).toBe( 2 );
	} );
} );

describe( 'validate', () => {
	it( 'accepts the valid document', () => {
		expect( validate( documentFixture() ) ).toBeNull();
	} );

	it.each( [
		[ { ...documentFixture(), width: 99 }, 'width', 'out_of_range' ],
		[ { ...documentFixture(), grid: 0 }, 'grid', 'out_of_range' ],
		[ withObject( 0, { id: 'T 1' } ), 'objects.0.id', 'invalid_format' ],
		[ withObject( 1, { id: 't1' } ), 'objects.1.id', 'duplicate' ],
		[ withObject( 0, { x: 1950 } ), 'objects.0.width', 'out_of_range' ],
		[
			withObject( 0, { rotation: 360 } ),
			'objects.0.rotation',
			'out_of_range',
		],
		[ withObject( 1, { number: '1' } ), 'objects.1.number', 'duplicate' ],
		[ withObject( 0, { number: ' ' } ), 'objects.0.number', 'required' ],
		[ withObject( 0, { seats: 31 } ), 'objects.0.seats', 'out_of_range' ],
		[
			withObject( 0, { seat_labels: { 9: 'X' } } ),
			'objects.0.seat_labels.9',
			'out_of_range',
		],
		[
			withObject( 0, { seat_labels: { 1: 'A', 2: 'A' } } ),
			'objects.0.seat_labels.2',
			'duplicate',
		],
		[
			withObject( 1, { disabled_seats: [ 1, 2, 3, 4, 5, 6 ] } ),
			'objects.1.disabled_seats',
			'all_disabled',
		],
		[ withObject( 2, { label: '' } ), 'objects.2.label', 'required' ],
		[ withObject( 3, { text: '' } ), 'objects.3.text', 'required' ],
		[
			withObject( 3, { label: 'x'.repeat( 51 ) } ),
			'objects.3.label',
			'too_long',
		],
	] )( 'reports case %#', ( layout, path, code ) => {
		expect( validate( layout as Layout ) ).toEqual( { path, code } );
	} );

	it( 'reports duplicate standalone seats in the same row only', () => {
		const layout = documentFixture();
		const seat = layout.objects[ 2 ] as HallObject;

		layout.objects.push( { ...seat, id: 's2', row: 'B' } );
		expect( validate( layout ) ).toBeNull();

		layout.objects.push( { ...seat, id: 's3' } );
		expect( validate( layout ) ).toEqual( {
			path: 'objects.5.label',
			code: 'duplicate',
		} );
	} );
} );

describe( 'helpers', () => {
	it( 'rounds halves away from zero like PHP', () => {
		expect( phpRound( 2.5 ) ).toBe( 3 );
		expect( phpRound( -2.5 ) ).toBe( -3 );
	} );

	it( 'snaps to the grid', () => {
		expect( snap( 74, 50 ) ).toBe( 50 );
		expect( snap( 76, 50 ) ).toBe( 100 );
		expect( snap( 7.6, 1 ) ).toBe( 8 );
	} );

	it( 'keeps objects inside the canvas', () => {
		const object = fitToCanvas(
			{
				id: 'a',
				type: 'area',
				x: 1900,
				y: -5,
				width: 300,
				height: 100,
				rotation: -15,
			},
			documentFixture()
		);

		expect( [ object.x, object.y, object.width, object.rotation ] ).toEqual(
			[ 1700, 0, 300, 345 ]
		);
	} );

	it( 'reads the object index from a path', () => {
		expect( objectIndexFromPath( 'objects.12.seats' ) ).toBe( 12 );
		expect( objectIndexFromPath( 'objects.3' ) ).toBe( 3 );
		expect( objectIndexFromPath( 'width' ) ).toBeNull();
	} );
} );
