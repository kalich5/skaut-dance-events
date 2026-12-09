/**
 * Translated names and messages.
 */
import { __, sprintf } from '@wordpress/i18n';

import {
	LIMITS,
	objectIndexFromPath,
	type HallObject,
	type Layout,
	type ObjectType,
} from './layout';

export function typeLabel( type: ObjectType ): string {
	const labels: Record< ObjectType, string > = {
		table: __( 'Table', 'skaut-dance-events' ),
		seat: __( 'Seat', 'skaut-dance-events' ),
		stage: __( 'Stage', 'skaut-dance-events' ),
		dance_floor: __( 'Dance floor', 'skaut-dance-events' ),
		bar: __( 'Bar', 'skaut-dance-events' ),
		area: __( 'Area', 'skaut-dance-events' ),
		blocked_area: __( 'Blocked area', 'skaut-dance-events' ),
		label: __( 'Label', 'skaut-dance-events' ),
		decoration: __( 'Decoration', 'skaut-dance-events' ),
	};

	return labels[ type ];
}

/** A short name of an object for buttons, focus and messages. */
export function objectName( object: HallObject ): string {
	switch ( object.type ) {
		case 'table':
			return sprintf(
				/* translators: 1: table number, 2: number of seats */
				__( 'Table %1$s, %2$d seats', 'skaut-dance-events' ),
				object.number ?? '',
				( object.seats ?? 0 ) - ( object.disabled_seats ?? [] ).length
			);
		case 'seat':
			return sprintf(
				/* translators: %s: seat row and label */
				__( 'Seat %s', 'skaut-dance-events' ),
				`${ object.row ?? '' } ${ object.label ?? '' }`.trim()
			);
		case 'label':
			return sprintf(
				/* translators: %s: label text */
				__( 'Label "%s"', 'skaut-dance-events' ),
				object.text ?? ''
			);
		default:
			return object.label
				? `${ typeLabel( object.type ) }: ${ object.label }`
				: typeLabel( object.type );
	}
}

function fieldLabel( field: string ): string {
	const labels: Record< string, string > = {
		width: __( 'width', 'skaut-dance-events' ),
		height: __( 'height', 'skaut-dance-events' ),
		grid: __( 'grid', 'skaut-dance-events' ),
		x: __( 'position X', 'skaut-dance-events' ),
		y: __( 'position Y', 'skaut-dance-events' ),
		rotation: __( 'rotation', 'skaut-dance-events' ),
		label: __( 'label', 'skaut-dance-events' ),
		number: __( 'table number', 'skaut-dance-events' ),
		seats: __( 'number of seats', 'skaut-dance-events' ),
		seat_labels: __( 'seat label', 'skaut-dance-events' ),
		disabled_seats: __( 'disabled seats', 'skaut-dance-events' ),
		row: __( 'row', 'skaut-dance-events' ),
		text: __( 'text', 'skaut-dance-events' ),
		id: __( 'ID', 'skaut-dance-events' ),
	};

	return labels[ field ] ?? field;
}

function problem( code: string ): string {
	const problems: Record< string, string > = {
		required: __( 'is required', 'skaut-dance-events' ),
		too_long: __( 'is too long', 'skaut-dance-events' ),
		out_of_range: __( 'is out of the allowed range', 'skaut-dance-events' ),
		duplicate: __( 'is used more than once', 'skaut-dance-events' ),
		invalid_value: __( 'has an invalid value', 'skaut-dance-events' ),
		invalid_format: __( 'has an invalid format', 'skaut-dance-events' ),
		all_disabled: __(
			'cannot disable every seat of the table',
			'skaut-dance-events'
		),
	};

	return problems[ code ] ?? __( 'is not valid', 'skaut-dance-events' );
}

/** A readable message for a validation error from the client or the server. */
export function errorMessage(
	code: string,
	path: string,
	layout: Layout
): string {
	if ( code === 'too_many' ) {
		return sprintf(
			/* translators: %d: maximum number of objects */
			__( 'The layout has more than %d objects.', 'skaut-dance-events' ),
			LIMITS.maxObjects
		);
	}

	const index = objectIndexFromPath( path );
	const object = index === null ? undefined : layout.objects[ index ];
	const field =
		path
			.split( '.' )
			.filter( ( part ) => ! /^\d+$/.test( part ) )
			.pop() ?? '';
	const subject = object
		? `${ objectName( object ) }: ${ fieldLabel( field ) }`
		: sprintf(
				/* translators: %s: field name */
				__( 'Hall %s', 'skaut-dance-events' ),
				fieldLabel( field )
			);

	return `${ subject } ${ problem( code ) }.`;
}
