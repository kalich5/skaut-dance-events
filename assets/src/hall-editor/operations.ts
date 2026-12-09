/**
 * Edit operations: pure functions from a layout to a new layout.
 */
import {
	DEFAULT_SIZES,
	fitToCanvas,
	type HallObject,
	type Layout,
	type ObjectType,
} from './layout';

const ID_PREFIXES: Record< ObjectType, string > = {
	table: 'table',
	seat: 'seat',
	stage: 'stage',
	dance_floor: 'floor',
	bar: 'bar',
	area: 'area',
	blocked_area: 'blocked',
	label: 'label',
	decoration: 'decor',
};

function nextFree(
	used: Set< string >,
	make: ( n: number ) => string
): string {
	let n = 1;

	while ( used.has( make( n ) ) ) {
		n++;
	}

	return make( n );
}

function freeId( layout: Layout, type: ObjectType ): string {
	return nextFree(
		new Set( layout.objects.map( ( object ) => object.id ) ),
		( n ) => `${ ID_PREFIXES[ type ] }-${ n }`
	);
}

function freeTableNumber( layout: Layout ): string {
	return nextFree(
		new Set(
			layout.objects
				.filter( ( object ) => object.type === 'table' )
				.map( ( object ) => object.number ?? '' )
		),
		String
	);
}

function freeSeatLabel( layout: Layout, row: string ): string {
	return nextFree(
		new Set(
			layout.objects
				.filter(
					( object ) =>
						object.type === 'seat' && ( object.row ?? '' ) === row
				)
				.map( ( object ) => object.label ?? '' )
		),
		String
	);
}

/** A new object of a type near a point, with free ID, table number or seat label. */
export function addObject(
	layout: Layout,
	type: ObjectType,
	at: { x: number; y: number }
): { layout: Layout; id: string } {
	const [ width, height ] = DEFAULT_SIZES[ type ];
	const id = freeId( layout, type );
	let object: HallObject = {
		id,
		type,
		x: at.x - width / 2,
		y: at.y - height / 2,
		width,
		height,
		rotation: 0,
	};

	if ( type === 'table' ) {
		object = {
			...object,
			shape: 'round',
			number: freeTableNumber( layout ),
			seats: 8,
		};
	} else if ( type === 'seat' ) {
		object = { ...object, label: freeSeatLabel( layout, '' ) };
	} else if ( type === 'label' ) {
		object = { ...object, text: 'Text' };
	}

	return {
		layout: {
			...layout,
			objects: [ ...layout.objects, fitToCanvas( object, layout ) ],
		},
		id,
	};
}

export function removeObject( layout: Layout, id: string ): Layout {
	return {
		...layout,
		objects: layout.objects.filter( ( object ) => object.id !== id ),
	};
}

/** Changes fields of an object; position and size stay inside the canvas. */
export function updateObject(
	layout: Layout,
	id: string,
	patch: Partial< HallObject >
): Layout {
	return {
		...layout,
		objects: layout.objects.map( ( object ) =>
			object.id === id
				? fitToCanvas(
						{ ...object, ...patch, id, type: object.type },
						layout
					)
				: object
		),
	};
}

/** Moves an object by a distance, clamped to the canvas. */
export function moveObject(
	layout: Layout,
	id: string,
	dx: number,
	dy: number
): Layout {
	const object = layout.objects.find( ( item ) => item.id === id );

	return object
		? updateObject( layout, id, { x: object.x + dx, y: object.y + dy } )
		: layout;
}

/** A copy one grid step away, with a free ID, table number or seat label. */
export function duplicateObject(
	layout: Layout,
	id: string
): { layout: Layout; id: string } | null {
	const original = layout.objects.find( ( object ) => object.id === id );

	if ( ! original ) {
		return null;
	}

	const copyId = freeId( layout, original.type );
	const step = Math.max( layout.grid, 10 );
	let copy: HallObject = {
		...original,
		id: copyId,
		x: original.x + step,
		y: original.y + step,
	};

	if ( copy.type === 'table' ) {
		copy = { ...copy, number: freeTableNumber( layout ) };
	} else if ( copy.type === 'seat' ) {
		copy = { ...copy, label: freeSeatLabel( layout, copy.row ?? '' ) };
	}

	return {
		layout: {
			...layout,
			objects: [ ...layout.objects, fitToCanvas( copy, layout ) ],
		},
		id: copyId,
	};
}

/** Changes the canvas size; objects are pulled inside, never dropped. */
export function resizeCanvas(
	layout: Layout,
	width: number,
	height: number
): Layout {
	const resized = { ...layout, width, height };

	return {
		...resized,
		objects: layout.objects.map( ( object ) =>
			fitToCanvas( object, resized )
		),
	};
}

/** Sets the label of a table seat; an empty label restores the number. */
export function setSeatLabel(
	table: HallObject,
	seat: number,
	label: string
): Partial< HallObject > {
	const labels = { ...( table.seat_labels ?? {} ) };

	if ( label.trim() === '' ) {
		delete labels[ String( seat ) ];
	} else {
		labels[ String( seat ) ] = label;
	}

	return { seat_labels: labels };
}

/** Enables or disables a table seat. */
export function setSeatDisabled(
	table: HallObject,
	seat: number,
	disabled: boolean
): Partial< HallObject > {
	const current = ( table.disabled_seats ?? [] ).filter(
		( item ) => item !== seat
	);

	return {
		disabled_seats: disabled
			? [ ...current, seat ].sort( ( a, b ) => a - b )
			: current,
	};
}

/** Changes the seat count and drops labels and disabled seats that no longer exist. */
export function setTableSeats(
	table: HallObject,
	seats: number
): Partial< HallObject > {
	return {
		seats,
		seat_labels: Object.fromEntries(
			Object.entries( table.seat_labels ?? {} ).filter(
				( [ seat ] ) => Number( seat ) <= seats
			)
		),
		disabled_seats: ( table.disabled_seats ?? [] ).filter(
			( seat ) => seat <= seats
		),
	};
}
