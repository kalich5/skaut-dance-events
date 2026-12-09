/**
 * The hall layout document (ADR-0016) and pure functions on it.
 * Mirrors Domain\Hall\Hall_Layout and Table_Seats; the server stays authoritative.
 */

export const OBJECT_TYPES = [
	'table',
	'seat',
	'stage',
	'dance_floor',
	'bar',
	'area',
	'blocked_area',
	'label',
	'decoration',
] as const;

export type ObjectType = ( typeof OBJECT_TYPES )[ number ];

export interface HallObject {
	id: string;
	type: ObjectType;
	x: number;
	y: number;
	width: number;
	height: number;
	rotation: number;
	label?: string;
	shape?: 'round' | 'rect';
	number?: string;
	seats?: number;
	seat_labels?: Record< string, string >;
	disabled_seats?: number[];
	row?: string;
	text?: string;
}

export interface Layout {
	schema: 1;
	width: number;
	height: number;
	grid: number;
	objects: HallObject[];
}

export interface LayoutError {
	path: string;
	code: string;
}

export interface TableSeat {
	number: number;
	label: string;
	enabled: boolean;
	x: number;
	y: number;
}

export const LIMITS = {
	minSize: 100,
	maxSize: 10000,
	maxGrid: 500,
	maxObjects: 1000,
	maxTableSeats: 30,
	labelMax: 50,
	shortMax: 20,
	textMax: 200,
	idMax: 32,
} as const;

export const SEAT_SIZE = 40;
const SEAT_GAP = 5;

/** Default sizes of new objects. */
export const DEFAULT_SIZES: Record< ObjectType, [ number, number ] > = {
	table: [ 150, 150 ],
	seat: [ SEAT_SIZE, SEAT_SIZE ],
	stage: [ 600, 300 ],
	dance_floor: [ 600, 400 ],
	bar: [ 300, 100 ],
	area: [ 400, 300 ],
	blocked_area: [ 200, 200 ],
	label: [ 300, 50 ],
	decoration: [ 100, 100 ],
};

/** PHP round(): halves away from zero, so seats match the server preview. */
export function phpRound( value: number ): number {
	return Math.sign( value ) * Math.round( Math.abs( value ) );
}

export function snap( value: number, grid: number ): number {
	return grid > 1 ? Math.round( value / grid ) * grid : Math.round( value );
}

export function clamp( value: number, min: number, max: number ): number {
	return Math.min( Math.max( value, min ), max );
}

/** Keeps an object's size and position inside the canvas. */
export function fitToCanvas( object: HallObject, layout: Layout ): HallObject {
	const width = clamp( Math.round( object.width ), 1, layout.width );
	const height = clamp( Math.round( object.height ), 1, layout.height );

	return {
		...object,
		width,
		height,
		x: clamp( Math.round( object.x ), 0, layout.width - width ),
		y: clamp( Math.round( object.y ), 0, layout.height - height ),
		rotation: ( ( Math.round( object.rotation ) % 360 ) + 360 ) % 360,
	};
}

/** All seats of a table, placed like Domain\Hall\Table_Seats::of(). */
export function tableSeats( table: HallObject ): TableSeat[] {
	const seats = table.seats ?? 0;
	const result: TableSeat[] = [];

	for ( let number = 1; number <= seats; number++ ) {
		const [ x, y ] =
			table.shape === 'round'
				? aroundCircle( number, seats, table )
				: aroundRectangle( number, seats, table );

		result.push( {
			number,
			label: table.seat_labels?.[ String( number ) ] ?? String( number ),
			enabled: ! ( table.disabled_seats ?? [] ).includes( number ),
			x,
			y,
		} );
	}

	return result;
}

function aroundCircle(
	number: number,
	seats: number,
	{ x, y, width, height }: HallObject
): [ number, number ] {
	const radius = Math.min( width, height ) / 2 + SEAT_GAP + SEAT_SIZE / 2;
	const angle = -Math.PI / 2 + ( 2 * Math.PI * ( number - 1 ) ) / seats;

	return [
		phpRound( x + width / 2 + radius * Math.cos( angle ) ),
		phpRound( y + height / 2 + radius * Math.sin( angle ) ),
	];
}

function aroundRectangle(
	number: number,
	seats: number,
	{ x, y, width, height }: HallObject
): [ number, number ] {
	const offset = SEAT_GAP + SEAT_SIZE / 2;
	const distance = ( ( number - 0.5 ) * 2 * ( width + height ) ) / seats;
	let point: [ number, number ];

	if ( distance < width ) {
		point = [ x + distance, y - offset ];
	} else if ( distance < width + height ) {
		point = [ x + width + offset, y + distance - width ];
	} else if ( distance < 2 * width + height ) {
		point = [ x + 2 * width + height - distance, y + height + offset ];
	} else {
		point = [ x - offset, y + 2 * ( width + height ) - distance ];
	}

	return [ phpRound( point[ 0 ] ), phpRound( point[ 1 ] ) ];
}

/** Sellable seats: enabled table seats and standalone seats. */
export function seatCount( layout: Layout ): number {
	return layout.objects.reduce( ( count, object ) => {
		if ( object.type === 'table' ) {
			return (
				count +
				( object.seats ?? 0 ) -
				( object.disabled_seats ?? [] ).length
			);
		}

		return object.type === 'seat' ? count + 1 : count;
	}, 0 );
}

export function tableCount( layout: Layout ): number {
	return layout.objects.filter( ( object ) => object.type === 'table' )
		.length;
}

/** The index of an object in a document path such as `objects.3.seats`. */
export function objectIndexFromPath( path: string ): number | null {
	const match = /^objects\.(\d+)(\.|$)/.exec( path );

	return match ? Number( match[ 1 ] ) : null;
}

function textError(
	value: string | undefined,
	path: string,
	max: number,
	required: boolean
): LayoutError | null {
	const text = ( value ?? '' ).trim();

	if ( required && text === '' ) {
		return { path, code: 'required' };
	}

	return text.length > max ? { path, code: 'too_long' } : null;
}

function rangeError(
	value: number,
	path: string,
	min: number,
	max: number
): LayoutError | null {
	return Number.isInteger( value ) && value >= min && value <= max
		? null
		: { path, code: 'out_of_range' };
}

function tableError(
	object: HallObject,
	path: string,
	numbers: Set< string >
): LayoutError | null {
	const numberError = textError(
		object.number,
		`${ path }.number`,
		LIMITS.shortMax,
		true
	);

	if ( numberError ) {
		return numberError;
	}

	const number = ( object.number ?? '' ).trim();

	if ( numbers.has( number ) ) {
		return { path: `${ path }.number`, code: 'duplicate' };
	}

	numbers.add( number );
	const seats = object.seats ?? 0;
	const seatsError = rangeError(
		seats,
		`${ path }.seats`,
		1,
		LIMITS.maxTableSeats
	);

	if ( seatsError ) {
		return seatsError;
	}

	const labels = new Set< string >();

	for ( const [ seat, label ] of Object.entries(
		object.seat_labels ?? {}
	) ) {
		const labelPath = `${ path }.seat_labels.${ seat }`;

		if ( Number( seat ) < 1 || Number( seat ) > seats ) {
			return { path: labelPath, code: 'out_of_range' };
		}

		const trimmed = label.trim();

		if ( trimmed === '' || trimmed.length > LIMITS.shortMax ) {
			return { path: labelPath, code: 'invalid_value' };
		}

		if ( labels.has( trimmed ) ) {
			return { path: labelPath, code: 'duplicate' };
		}

		labels.add( trimmed );
	}

	const disabled = object.disabled_seats ?? [];

	for ( const [ index, seat ] of disabled.entries() ) {
		if ( seat < 1 || seat > seats ) {
			return {
				path: `${ path }.disabled_seats.${ index }`,
				code: 'out_of_range',
			};
		}
	}

	return new Set( disabled ).size >= seats
		? { path: `${ path }.disabled_seats`, code: 'all_disabled' }
		: null;
}

function objectError(
	object: HallObject,
	path: string,
	layout: Layout,
	seen: { ids: Set< string >; numbers: Set< string >; seats: Set< string > }
): LayoutError | null {
	if ( ! /^[a-z0-9-]{1,32}$/.test( object.id ) ) {
		return { path: `${ path }.id`, code: 'invalid_format' };
	}

	if ( seen.ids.has( object.id ) ) {
		return { path: `${ path }.id`, code: 'duplicate' };
	}

	seen.ids.add( object.id );

	const error =
		rangeError( object.x, `${ path }.x`, 0, layout.width - 1 ) ??
		rangeError( object.y, `${ path }.y`, 0, layout.height - 1 ) ??
		rangeError(
			object.width,
			`${ path }.width`,
			1,
			layout.width - object.x
		) ??
		rangeError(
			object.height,
			`${ path }.height`,
			1,
			layout.height - object.y
		) ??
		rangeError( object.rotation, `${ path }.rotation`, 0, 359 ) ??
		textError(
			object.label,
			`${ path }.label`,
			LIMITS.labelMax,
			object.type === 'seat'
		);

	if ( error ) {
		return error;
	}

	if ( object.type === 'table' ) {
		return tableError( object, path, seen.numbers );
	}

	if ( object.type === 'seat' ) {
		const rowError = textError(
			object.row,
			`${ path }.row`,
			LIMITS.shortMax,
			false
		);
		const key = `${ ( object.row ?? '' ).trim() }\u0000${ (
			object.label ?? ''
		).trim() }`;

		if ( rowError ) {
			return rowError;
		}

		if ( seen.seats.has( key ) ) {
			return { path: `${ path }.label`, code: 'duplicate' };
		}

		seen.seats.add( key );
	}

	if ( object.type === 'label' ) {
		return textError( object.text, `${ path }.text`, LIMITS.textMax, true );
	}

	return null;
}

/** The first rule the layout breaks, with the same paths and codes as the server. */
export function validate( layout: Layout ): LayoutError | null {
	const rootError =
		rangeError( layout.width, 'width', LIMITS.minSize, LIMITS.maxSize ) ??
		rangeError( layout.height, 'height', LIMITS.minSize, LIMITS.maxSize ) ??
		rangeError( layout.grid, 'grid', 1, LIMITS.maxGrid );

	if ( rootError ) {
		return rootError;
	}

	if ( layout.objects.length > LIMITS.maxObjects ) {
		return { path: 'objects', code: 'too_many' };
	}

	const seen = {
		ids: new Set< string >(),
		numbers: new Set< string >(),
		seats: new Set< string >(),
	};

	for ( const [ index, object ] of layout.objects.entries() ) {
		const error = objectError( object, `objects.${ index }`, layout, seen );

		if ( error ) {
			return error;
		}
	}

	return null;
}
