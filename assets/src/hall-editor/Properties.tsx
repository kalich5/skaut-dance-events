/**
 * The properties panel: the canvas when nothing is selected, otherwise the selected object.
 */
import {
	Button,
	CheckboxControl,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { LIMITS, tableSeats, type HallObject, type Layout } from './layout';
import { objectName, typeLabel } from './messages';
import { setSeatDisabled, setSeatLabel, setTableSeats } from './operations';

interface Props {
	layout: Layout;
	object: HallObject | null;
	onObjectChange: ( patch: Partial< HallObject >, field: string ) => void;
	onCanvasChange: (
		patch: { width?: number; height?: number; grid?: number },
		field: string
	) => void;
	onDuplicate: () => void;
	onDelete: () => void;
}

const CONTROL = {
	__next40pxDefaultSize: true,
	__nextHasNoMarginBottom: true,
} as const;

function NumberField( {
	label,
	value,
	min,
	max,
	onChange,
}: {
	label: string;
	value: number;
	min: number;
	max: number;
	onChange: ( value: number ) => void;
} ) {
	return (
		<TextControl
			{ ...CONTROL }
			label={ label }
			type="number"
			min={ min }
			max={ max }
			value={ String( value ) }
			onChange={ ( raw: string ) => {
				const parsed = Number.parseInt( raw, 10 );

				if ( Number.isFinite( parsed ) ) {
					onChange( parsed );
				}
			} }
		/>
	);
}

function TableFields( {
	table,
	onChange,
}: {
	table: HallObject;
	onChange: ( patch: Partial< HallObject >, field: string ) => void;
} ) {
	return (
		<>
			<SelectControl
				{ ...CONTROL }
				label={ __( 'Shape', 'skaut-dance-events' ) }
				value={ table.shape ?? 'round' }
				options={ [
					{
						value: 'round',
						label: __( 'Round', 'skaut-dance-events' ),
					},
					{
						value: 'rect',
						label: __( 'Rectangular', 'skaut-dance-events' ),
					},
				] }
				onChange={ ( shape: string ) =>
					onChange(
						{ shape: shape === 'rect' ? 'rect' : 'round' },
						'shape'
					)
				}
			/>
			<TextControl
				{ ...CONTROL }
				label={ __( 'Table number', 'skaut-dance-events' ) }
				value={ table.number ?? '' }
				maxLength={ LIMITS.shortMax }
				onChange={ ( number: string ) =>
					onChange( { number }, 'number' )
				}
			/>
			<NumberField
				label={ __( 'Number of seats', 'skaut-dance-events' ) }
				value={ table.seats ?? 1 }
				min={ 1 }
				max={ LIMITS.maxTableSeats }
				onChange={ ( seats ) =>
					onChange( setTableSeats( table, seats ), 'seats' )
				}
			/>
			<fieldset className="sde-properties__seats">
				<legend>{ __( 'Seats', 'skaut-dance-events' ) }</legend>
				{ tableSeats( table ).map( ( seat ) => (
					<div key={ seat.number } className="sde-properties__seat">
						<TextControl
							{ ...CONTROL }
							label={ sprintf(
								/* translators: %d: seat number */
								__( 'Seat %d label', 'skaut-dance-events' ),
								seat.number
							) }
							placeholder={ String( seat.number ) }
							value={
								table.seat_labels?.[ String( seat.number ) ] ??
								''
							}
							maxLength={ LIMITS.shortMax }
							onChange={ ( label: string ) =>
								onChange(
									setSeatLabel( table, seat.number, label ),
									`seat_label_${ seat.number }`
								)
							}
						/>
						<CheckboxControl
							__nextHasNoMarginBottom
							label={ __( 'Disabled', 'skaut-dance-events' ) }
							checked={ ! seat.enabled }
							onChange={ ( disabled: boolean ) =>
								onChange(
									setSeatDisabled(
										table,
										seat.number,
										disabled
									),
									`seat_disabled_${ seat.number }`
								)
							}
						/>
					</div>
				) ) }
			</fieldset>
		</>
	);
}

export default function Properties( {
	layout,
	object,
	onObjectChange,
	onCanvasChange,
	onDuplicate,
	onDelete,
}: Props ) {
	if ( ! object ) {
		return (
			<div className="sde-properties">
				<h3>{ __( 'Hall', 'skaut-dance-events' ) }</h3>
				<p className="description">
					{ __(
						'Select an object on the canvas or with the Tab key to edit it.',
						'skaut-dance-events'
					) }
				</p>
				<NumberField
					label={ __( 'Width (cm)', 'skaut-dance-events' ) }
					value={ layout.width }
					min={ LIMITS.minSize }
					max={ LIMITS.maxSize }
					onChange={ ( width ) =>
						onCanvasChange( { width }, 'width' )
					}
				/>
				<NumberField
					label={ __( 'Height (cm)', 'skaut-dance-events' ) }
					value={ layout.height }
					min={ LIMITS.minSize }
					max={ LIMITS.maxSize }
					onChange={ ( height ) =>
						onCanvasChange( { height }, 'height' )
					}
				/>
				<NumberField
					label={ __( 'Grid step (cm)', 'skaut-dance-events' ) }
					value={ layout.grid }
					min={ 1 }
					max={ LIMITS.maxGrid }
					onChange={ ( grid ) => onCanvasChange( { grid }, 'grid' ) }
				/>
			</div>
		);
	}

	const change = ( field: keyof HallObject ) => ( value: number | string ) =>
		onObjectChange( { [ field ]: value }, field );

	return (
		<div className="sde-properties">
			<h3>{ objectName( object ) }</h3>
			<p className="description">{ typeLabel( object.type ) }</p>
			<div className="sde-properties__grid">
				<NumberField
					label={ __( 'X (cm)', 'skaut-dance-events' ) }
					value={ object.x }
					min={ 0 }
					max={ layout.width - 1 }
					onChange={ change( 'x' ) }
				/>
				<NumberField
					label={ __( 'Y (cm)', 'skaut-dance-events' ) }
					value={ object.y }
					min={ 0 }
					max={ layout.height - 1 }
					onChange={ change( 'y' ) }
				/>
				<NumberField
					label={ __( 'Width (cm)', 'skaut-dance-events' ) }
					value={ object.width }
					min={ 1 }
					max={ layout.width }
					onChange={ change( 'width' ) }
				/>
				<NumberField
					label={ __( 'Height (cm)', 'skaut-dance-events' ) }
					value={ object.height }
					min={ 1 }
					max={ layout.height }
					onChange={ change( 'height' ) }
				/>
				<NumberField
					label={ __( 'Rotation (°)', 'skaut-dance-events' ) }
					value={ object.rotation }
					min={ 0 }
					max={ 359 }
					onChange={ change( 'rotation' ) }
				/>
			</div>
			{ object.type === 'label' ? (
				<TextControl
					{ ...CONTROL }
					label={ __( 'Text', 'skaut-dance-events' ) }
					value={ object.text ?? '' }
					maxLength={ LIMITS.textMax }
					onChange={ change( 'text' ) }
				/>
			) : (
				<TextControl
					{ ...CONTROL }
					label={
						object.type === 'seat'
							? __( 'Seat label', 'skaut-dance-events' )
							: __( 'Label', 'skaut-dance-events' )
					}
					value={ object.label ?? '' }
					maxLength={ LIMITS.labelMax }
					onChange={ change( 'label' ) }
				/>
			) }
			{ object.type === 'seat' && (
				<TextControl
					{ ...CONTROL }
					label={ __( 'Row', 'skaut-dance-events' ) }
					value={ object.row ?? '' }
					maxLength={ LIMITS.shortMax }
					onChange={ change( 'row' ) }
				/>
			) }
			{ object.type === 'table' && (
				<TableFields table={ object } onChange={ onObjectChange } />
			) }
			<div className="sde-properties__actions">
				<Button variant="secondary" onClick={ onDuplicate }>
					{ __( 'Duplicate', 'skaut-dance-events' ) }
				</Button>
				<Button variant="secondary" isDestructive onClick={ onDelete }>
					{ __( 'Delete', 'skaut-dance-events' ) }
				</Button>
			</div>
		</div>
	);
}
