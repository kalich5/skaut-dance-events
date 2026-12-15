/**
 * The SVG canvas: draws the layout and turns pointer drags into previews.
 */
import { __ } from '@wordpress/i18n';
import { useRef } from '@wordpress/element';
import type { PointerEvent as ReactPointerEvent, RefObject } from 'react';

import {
	snap,
	tableSeats,
	SEAT_SIZE,
	type HallObject,
	type Layout,
} from './layout';
import { objectName } from './messages';
import { updateObject } from './operations';

type DragMode = 'move' | 'resize' | 'rotate';

interface Drag {
	mode: DragMode;
	id: string;
	start: { x: number; y: number };
	original: HallObject;
	base: Layout;
	result: Layout | null;
}

interface Pan {
	clientX: number;
	clientY: number;
	left: number;
	top: number;
}

interface Props {
	layout: Layout;
	zoom: number;
	selectedId: string | null;
	panning: boolean;
	scrollRef: RefObject< HTMLDivElement | null >;
	onSelect: ( id: string | null ) => void;
	onPreview: ( layout: Layout ) => void;
	onCommit: ( layout: Layout | null ) => void;
}

const FILLS: Record< string, string > = {
	table: '#f0f0f1',
	seat: '#ffffff',
	stage: '#c5d9ed',
	dance_floor: '#f5e6ab',
	bar: '#e5d4ef',
	area: '#f6f7f7',
	blocked_area: 'url(#sde-hatch)',
	label: 'transparent',
	decoration: '#e7f5e9',
};

/** The result of a drag from its start to a pointer position in canvas units. */
export function dragResult(
	drag: Pick< Drag, 'mode' | 'id' | 'start' | 'original' | 'base' >,
	point: { x: number; y: number },
	free: boolean
): Layout {
	const { original, base } = drag;
	const grid = free ? 1 : base.grid;
	const dx = point.x - drag.start.x;
	const dy = point.y - drag.start.y;

	if ( drag.mode === 'move' ) {
		return updateObject( base, drag.id, {
			x: snap( original.x + dx, grid ),
			y: snap( original.y + dy, grid ),
		} );
	}

	const cx = original.x + original.width / 2;
	const cy = original.y + original.height / 2;

	if ( drag.mode === 'rotate' ) {
		const angle =
			( Math.atan2( point.y - cy, point.x - cx ) * 180 ) / Math.PI + 90;

		return updateObject( base, drag.id, {
			rotation: free
				? Math.round( angle )
				: Math.round( angle / 15 ) * 15,
		} );
	}

	// Resize in the object's own (rotated) frame, keeping the top left corner.
	const theta = ( -original.rotation * Math.PI ) / 180;
	const lx = dx * Math.cos( theta ) - dy * Math.sin( theta );
	const ly = dx * Math.sin( theta ) + dy * Math.cos( theta );

	return updateObject( base, drag.id, {
		width: Math.max( 10, snap( original.width + lx, grid ) ),
		height: Math.max( 10, snap( original.height + ly, grid ) ),
	} );
}

function caption( content: string, object: HallObject ) {
	if ( content === '' ) {
		return null;
	}

	return (
		<text
			x={ object.x + object.width / 2 }
			y={ object.y + object.height / 2 }
			fontSize={ Math.min( 40, Math.max( 12, object.height / 3 ) ) }
			textAnchor="middle"
			dominantBaseline="central"
			className="sde-canvas__text"
		>
			{ content }
		</text>
	);
}

function Shape( { object }: { object: HallObject } ) {
	const fill = FILLS[ object.type ] ?? '#ffffff';
	const round =
		object.type === 'seat' ||
		( object.type === 'table' && object.shape === 'round' );

	if ( round ) {
		return (
			<ellipse
				className="sde-canvas__shape"
				cx={ object.x + object.width / 2 }
				cy={ object.y + object.height / 2 }
				rx={ object.width / 2 }
				ry={ object.height / 2 }
				fill={ fill }
				vectorEffect="non-scaling-stroke"
			/>
		);
	}

	return (
		<rect
			className="sde-canvas__shape"
			x={ object.x }
			y={ object.y }
			width={ object.width }
			height={ object.height }
			fill={ fill }
			strokeDasharray={
				object.type === 'label' || object.type === 'blocked_area'
					? '6 4'
					: undefined
			}
			vectorEffect="non-scaling-stroke"
		/>
	);
}

function text( object: HallObject ): string {
	switch ( object.type ) {
		case 'table':
			return object.number ?? '';
		case 'label':
			return object.text ?? '';
		case 'seat':
			return `${ object.row ?? '' } ${ object.label ?? '' }`.trim();
		default:
			return object.label ?? '';
	}
}

interface ObjectProps {
	object: HallObject;
	selected: boolean;
	zoom: number;
	onFocus: () => void;
	onStart: ( event: ReactPointerEvent, mode: DragMode ) => void;
}

function CanvasObject( {
	object,
	selected,
	zoom,
	onFocus,
	onStart,
}: ObjectProps ) {
	const cx = object.x + object.width / 2;
	const cy = object.y + object.height / 2;
	const handle = 14 / zoom;

	return (
		<g
			className={ `sde-canvas__object sde-canvas__object--${ object.type }${ selected ? ' is-selected' : '' }` }
			transform={ `rotate(${ object.rotation } ${ cx } ${ cy })` }
			tabIndex={ 0 }
			role="button"
			aria-pressed={ selected }
			aria-label={ objectName( object ) }
			data-id={ object.id }
			onFocus={ onFocus }
			onPointerDown={ ( event ) => onStart( event, 'move' ) }
		>
			<Shape object={ object } />
			{ object.type === 'table' &&
				tableSeats( object ).map( ( seat ) => (
					<circle
						key={ seat.number }
						className={ `sde-canvas__seat${ seat.enabled ? '' : ' is-disabled' }` }
						cx={ seat.x }
						cy={ seat.y }
						r={ SEAT_SIZE / 2 }
						strokeDasharray={ seat.enabled ? undefined : '4 4' }
						vectorEffect="non-scaling-stroke"
						aria-hidden="true"
					/>
				) ) }
			{ caption( text( object ), object ) }
			{ selected && (
				<>
					<rect
						className="sde-canvas__frame"
						x={ object.x }
						y={ object.y }
						width={ object.width }
						height={ object.height }
						vectorEffect="non-scaling-stroke"
					/>
					<line
						className="sde-canvas__frame"
						x1={ cx }
						y1={ object.y }
						x2={ cx }
						y2={ object.y - 3 * handle }
						vectorEffect="non-scaling-stroke"
					/>
					<circle
						className="sde-canvas__handle sde-canvas__handle--rotate"
						cx={ cx }
						cy={ object.y - 3 * handle }
						r={ handle / 2 }
						vectorEffect="non-scaling-stroke"
						onPointerDown={ ( event ) =>
							onStart( event, 'rotate' )
						}
					>
						<title>
							{ __( 'Drag to rotate', 'skaut-dance-events' ) }
						</title>
					</circle>
					<rect
						className="sde-canvas__handle sde-canvas__handle--resize"
						x={ object.x + object.width - handle / 2 }
						y={ object.y + object.height - handle / 2 }
						width={ handle }
						height={ handle }
						vectorEffect="non-scaling-stroke"
						onPointerDown={ ( event ) =>
							onStart( event, 'resize' )
						}
					>
						<title>
							{ __( 'Drag to resize', 'skaut-dance-events' ) }
						</title>
					</rect>
				</>
			) }
		</g>
	);
}

export default function Canvas( {
	layout,
	zoom,
	selectedId,
	panning,
	scrollRef,
	onSelect,
	onPreview,
	onCommit,
}: Props ) {
	const svgRef = useRef< SVGSVGElement >( null );
	const drag = useRef< Drag | null >( null );
	const pan = useRef< Pan | null >( null );

	function point( event: ReactPointerEvent ) {
		const matrix = svgRef.current?.getScreenCTM();

		if ( ! matrix ) {
			return null;
		}

		const p = new DOMPoint( event.clientX, event.clientY ).matrixTransform(
			matrix.inverse()
		);

		return { x: p.x, y: p.y };
	}

	function start(
		event: ReactPointerEvent,
		mode: DragMode,
		object: HallObject
	) {
		if ( panning || event.button !== 0 ) {
			return;
		}

		event.stopPropagation();
		const at = point( event );

		if ( ! at ) {
			return;
		}

		onSelect( object.id );
		svgRef.current?.setPointerCapture( event.pointerId );
		drag.current = {
			mode,
			id: object.id,
			start: at,
			original: object,
			base: layout,
			result: null,
		};
	}

	function down( event: ReactPointerEvent ) {
		const scroll = scrollRef.current;

		if ( panning && scroll ) {
			svgRef.current?.setPointerCapture( event.pointerId );
			pan.current = {
				clientX: event.clientX,
				clientY: event.clientY,
				left: scroll.scrollLeft,
				top: scroll.scrollTop,
			};
		} else if (
			event.target === event.currentTarget ||
			( event.target as Element ).classList.contains(
				'sde-canvas__background'
			)
		) {
			onSelect( null );
		}
	}

	function move( event: ReactPointerEvent ) {
		const scroll = scrollRef.current;

		if ( pan.current && scroll ) {
			scroll.scrollLeft =
				pan.current.left - ( event.clientX - pan.current.clientX );
			scroll.scrollTop =
				pan.current.top - ( event.clientY - pan.current.clientY );
			return;
		}

		const at = drag.current ? point( event ) : null;

		if ( drag.current && at ) {
			drag.current.result = dragResult( drag.current, at, event.altKey );
			onPreview( drag.current.result );
		}
	}

	function end() {
		pan.current = null;

		if ( drag.current ) {
			onCommit( drag.current.result );
			drag.current = null;
		}
	}

	return (
		<svg
			ref={ svgRef }
			className={ `sde-canvas${ panning ? ' is-panning' : '' }` }
			width={ layout.width * zoom }
			height={ layout.height * zoom }
			viewBox={ `0 0 ${ layout.width } ${ layout.height }` }
			role="group"
			aria-label={ __( 'Hall layout', 'skaut-dance-events' ) }
			onPointerDown={ down }
			onPointerMove={ move }
			onPointerUp={ end }
			onPointerCancel={ end }
		>
			<defs>
				<pattern
					id="sde-grid"
					width={ layout.grid }
					height={ layout.grid }
					patternUnits="userSpaceOnUse"
				>
					<path
						d={ `M ${ layout.grid } 0 L 0 0 0 ${ layout.grid }` }
						fill="none"
						stroke="#dcdcde"
						vectorEffect="non-scaling-stroke"
					/>
				</pattern>
				<pattern
					id="sde-hatch"
					width="20"
					height="20"
					patternUnits="userSpaceOnUse"
					patternTransform="rotate(45)"
				>
					<rect width="20" height="20" fill="#f0f0f1" />
					<line
						x1="0"
						y1="0"
						x2="0"
						y2="20"
						stroke="#8c8f94"
						strokeWidth="6"
					/>
				</pattern>
			</defs>
			<rect
				className="sde-canvas__background"
				width={ layout.width }
				height={ layout.height }
				fill="#ffffff"
			/>
			{ layout.grid * zoom >= 4 && (
				<rect
					className="sde-canvas__background"
					width={ layout.width }
					height={ layout.height }
					fill="url(#sde-grid)"
				/>
			) }
			{ layout.objects.map( ( object ) => (
				<CanvasObject
					key={ object.id }
					object={ object }
					selected={ object.id === selectedId }
					zoom={ zoom }
					onFocus={ () => onSelect( object.id ) }
					onStart={ ( event, mode ) => start( event, mode, object ) }
				/>
			) ) }
		</svg>
	);
}
