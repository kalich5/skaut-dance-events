import { describe, expect, it } from 'vitest';

import { dragResult } from './Canvas';
import { commit, createHistory, HISTORY_LIMIT, redo, undo } from './history';
import { documentFixture } from './fixtures';
import { validate, type HallObject } from './layout';
import {
	addObject,
	duplicateObject,
	moveObject,
	removeObject,
	resizeCanvas,
	setSeatDisabled,
	setSeatLabel,
	setTableSeats,
	updateObject,
} from './operations';

function find(
	layout: ReturnType< typeof documentFixture >,
	id: string
): HallObject {
	return layout.objects.find( ( object ) => object.id === id ) as HallObject;
}

describe( 'operations', () => {
	it( 'adds objects with free IDs, table numbers and seat labels that validate', () => {
		let layout = documentFixture();

		for ( const type of [
			'table',
			'table',
			'seat',
			'seat',
			'label',
			'stage',
		] as const ) {
			layout = addObject( layout, type, { x: 1000, y: 700 } ).layout;
		}

		const tables = layout.objects.filter(
			( object ) => object.type === 'table'
		);
		expect( tables.map( ( table ) => table.number ) ).toEqual( [
			'1',
			'2',
			'3',
			'4',
		] );
		expect( validate( layout ) ).toBeNull();
	} );

	it( 'keeps a new object inside the canvas', () => {
		const { layout, id } = addObject( documentFixture(), 'stage', {
			x: 1990,
			y: 1490,
		} );
		const stage = find( layout, id );

		expect( stage.x + stage.width ).toBeLessThanOrEqual( 2000 );
		expect( stage.y + stage.height ).toBeLessThanOrEqual( 1500 );
	} );

	it( 'duplicates with a new number one grid step away', () => {
		const result = duplicateObject( documentFixture(), 't1' );

		expect( result ).not.toBeNull();
		const copy = find( result!.layout, result!.id );
		expect( [ copy.number, copy.x, copy.y, copy.seats ] ).toEqual( [
			'3',
			150,
			150,
			8,
		] );
		expect( validate( result!.layout ) ).toBeNull();
	} );

	it( 'duplicates a standalone seat with a free label in the same row', () => {
		const result = duplicateObject( documentFixture(), 's1' );
		const copy = find( result!.layout, result!.id );

		expect( [ copy.row, copy.label ] ).toEqual( [ 'A', '2' ] );
	} );

	it( 'moves, clamps and removes', () => {
		let layout = moveObject( documentFixture(), 't1', -500, 50 );
		expect( [ find( layout, 't1' ).x, find( layout, 't1' ).y ] ).toEqual( [
			0, 150,
		] );

		layout = removeObject( layout, 't1' );
		expect( layout.objects.map( ( object ) => object.id ) ).toEqual( [
			't2',
			's1',
			'l1',
		] );
	} );

	it( 'never changes the ID or type through an update', () => {
		const layout = updateObject( documentFixture(), 't1', {
			id: 'x',
			type: 'bar',
			label: 'VIP',
		} );

		expect( find( layout, 't1' ).type ).toBe( 'table' );
		expect( find( layout, 't1' ).label ).toBe( 'VIP' );
	} );

	it( 'pulls objects inside a smaller canvas', () => {
		const layout = resizeCanvas( documentFixture(), 500, 1500 );

		expect( find( layout, 's1' ).x ).toBe( 460 );
		expect( validate( layout ) ).toBeNull();
	} );

	it( 'edits table seats', () => {
		const table = find( documentFixture(), 't1' );

		expect( setSeatLabel( table, 2, 'B' ).seat_labels ).toEqual( {
			1: 'A',
			2: 'B',
		} );
		expect( setSeatLabel( table, 1, ' ' ).seat_labels ).toEqual( {} );
		expect( setSeatDisabled( table, 5, true ).disabled_seats ).toEqual( [
			5,
		] );
		expect(
			setSeatDisabled( { ...table, disabled_seats: [ 5 ] }, 5, false )
				.disabled_seats
		).toEqual( [] );
		expect(
			setTableSeats(
				{
					...table,
					disabled_seats: [ 2, 7 ],
					seat_labels: { 1: 'A', 8: 'H' },
				},
				4
			)
		).toEqual( {
			seats: 4,
			seat_labels: { 1: 'A' },
			disabled_seats: [ 2 ],
		} );
	} );
} );

describe( 'dragResult', () => {
	const base = documentFixture();
	const original = find( base, 't1' );
	const drag = { id: 't1', start: { x: 120, y: 120 }, original, base };

	it( 'moves by the pointer distance snapped to the grid', () => {
		const moved = dragResult(
			{ ...drag, mode: 'move' },
			{ x: 180, y: 140 },
			false
		);

		expect( [ find( moved, 't1' ).x, find( moved, 't1' ).y ] ).toEqual( [
			150, 100,
		] );
	} );

	it( 'moves freely when the grid is ignored', () => {
		const moved = dragResult(
			{ ...drag, mode: 'move' },
			{ x: 183, y: 141 },
			true
		);

		expect( [ find( moved, 't1' ).x, find( moved, 't1' ).y ] ).toEqual( [
			163, 121,
		] );
	} );

	it( 'rotates in 15° steps around the centre', () => {
		// Centre (175, 175); a point straight right of it is 90°.
		const rotated = dragResult(
			{ ...drag, mode: 'rotate' },
			{ x: 300, y: 180 },
			false
		);

		expect( find( rotated, 't1' ).rotation ).toBe( 90 );
	} );

	it( 'resizes in the rotated frame', () => {
		const table = find( base, 't2' ); // Rotated by 90°.
		const resized = dragResult(
			{
				mode: 'resize',
				id: 't2',
				start: { x: 0, y: 0 },
				original: table,
				base,
			},
			{ x: 0, y: 100 },
			false
		);

		expect( find( resized, 't2' ).width ).toBe( 300 );
		expect( find( resized, 't2' ).height ).toBe( 100 );
	} );
} );

describe( 'history', () => {
	it( 'undoes and redoes commits', () => {
		const first = documentFixture();
		const second = removeObject( first, 't1' );
		let history = commit( createHistory( first ), second );

		history = undo( history );
		expect( history.present ).toBe( first );
		history = redo( history );
		expect( history.present ).toBe( second );
		expect( redo( history ) ).toBe( history );
	} );

	it( 'merges edits with the same key into one step', () => {
		const first = documentFixture();
		let history = createHistory( first );

		history = commit(
			history,
			updateObject( first, 't1', { label: 'V' } ),
			't1:label'
		);
		history = commit(
			history,
			updateObject( first, 't1', { label: 'VIP' } ),
			't1:label'
		);

		expect( history.past ).toHaveLength( 1 );
		expect( undo( history ).present ).toBe( first );
	} );

	it( 'drops redo after a new edit and limits the past', () => {
		let history = createHistory( documentFixture() );

		for ( let i = 0; i < HISTORY_LIMIT + 5; i++ ) {
			history = commit(
				history,
				moveObject( history.present, 't1', 1, 0 )
			);
		}

		expect( history.past ).toHaveLength( HISTORY_LIMIT );
		history = commit(
			undo( history ),
			removeObject( history.present, 't1' )
		);
		expect( history.future ).toHaveLength( 0 );
	} );
} );
