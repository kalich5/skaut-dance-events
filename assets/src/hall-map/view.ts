/**
 * Pan and zoom of the public hall map (ADR-0020): buttons, drag and pinch, plus seat selection (ADR-0023).
 * Without this script the map simply scales to its container.
 */
import { setupCart } from './cart';
import { STEP, isZoomed, pan, zoomAt, type View } from './zoom';

// Movement in pixels before a press becomes a drag; a shorter one stays a click on a seat.
const DRAG = 4;

function readView( svg: SVGSVGElement ): View {
	const [ x = 0, y = 0, width = 1, height = 1 ] = (
		svg.getAttribute( 'viewBox' ) ?? ''
	)
		.split( ' ' )
		.map( Number );

	return { x, y, width, height };
}

function setup( root: HTMLElement ): void {
	const viewport = root.querySelector< HTMLElement >(
		'.sde-hall-map__viewport'
	);
	const svg = viewport?.querySelector< SVGSVGElement >( 'svg' );
	const controls = root.querySelector< HTMLElement >(
		'.sde-hall-map__controls'
	);

	if ( ! viewport || ! svg || ! controls ) {
		return;
	}

	const hall = readView( svg );
	let view = hall;
	const pointers = new Map< number, { x: number; y: number } >();
	let start = { x: 0, y: 0 };
	let dragged = false;

	const show = ( next: View ): void => {
		view = next;
		svg.setAttribute(
			'viewBox',
			`${ view.x } ${ view.y } ${ view.width } ${ view.height }`
		);
		viewport.classList.toggle( 'is-zoomed', isZoomed( view, hall ) );
	};

	// Hall units per screen pixel.
	const unit = (): number => view.width / ( svg.clientWidth || 1 );

	const toHall = ( clientX: number, clientY: number ): [ number, number ] => {
		const box = svg.getBoundingClientRect();

		return [
			view.x + ( clientX - box.left ) * unit(),
			view.y + ( clientY - box.top ) * unit(),
		];
	};

	controls.hidden = false;
	controls.addEventListener( 'click', ( event ) => {
		const action = (
			event.target as HTMLElement
		 ).closest< HTMLButtonElement >( '[data-zoom]' )?.dataset.zoom;
		const cx = view.x + view.width / 2;
		const cy = view.y + view.height / 2;

		if ( 'in' === action ) {
			show( zoomAt( view, hall, STEP, cx, cy ) );
		} else if ( 'out' === action ) {
			show( zoomAt( view, hall, 1 / STEP, cx, cy ) );
		} else if ( 'reset' === action ) {
			show( hall );
		}
	} );

	// The pointer is captured only once it drags, so a plain press still clicks the seat under it.
	viewport.addEventListener( 'pointerdown', ( event ) => {
		start = { x: event.clientX, y: event.clientY };
		dragged = false;
		pointers.set( event.pointerId, start );
	} );

	viewport.addEventListener(
		'click',
		( event ) => {
			if ( dragged ) {
				event.stopPropagation();
				dragged = false;
			}
		},
		true
	);

	viewport.addEventListener( 'pointermove', ( event ) => {
		const previous = pointers.get( event.pointerId );

		if ( ! previous ) {
			return;
		}

		const current = { x: event.clientX, y: event.clientY };

		if (
			! dragged &&
			Math.hypot( current.x - start.x, current.y - start.y ) > DRAG
		) {
			dragged = true;
			viewport.setPointerCapture( event.pointerId );
		}

		if ( ! dragged ) {
			return;
		}
		const other = [ ...pointers.entries() ].find(
			( [ id ] ) => id !== event.pointerId
		)?.[ 1 ];

		if ( other ) {
			// Pinch: zoom by the change of the finger distance around their centre.
			const before = Math.hypot(
				previous.x - other.x,
				previous.y - other.y
			);
			const after = Math.hypot(
				current.x - other.x,
				current.y - other.y
			);
			const [ px, py ] = toHall(
				( current.x + other.x ) / 2,
				( current.y + other.y ) / 2
			);

			if ( before > 0 ) {
				show( zoomAt( view, hall, after / before, px, py ) );
			}
		} else if ( isZoomed( view, hall ) ) {
			show(
				pan(
					view,
					hall,
					( current.x - previous.x ) * unit(),
					( current.y - previous.y ) * unit()
				)
			);
		}

		pointers.set( event.pointerId, current );
	} );

	const release = ( event: PointerEvent ): void => {
		pointers.delete( event.pointerId );
	};

	viewport.addEventListener( 'pointerup', release );
	viewport.addEventListener( 'pointercancel', release );
}

document
	.querySelectorAll< HTMLElement >( '.sde-hall-map' )
	.forEach( ( root ) => {
		setup( root );
		setupCart( root );
	} );
