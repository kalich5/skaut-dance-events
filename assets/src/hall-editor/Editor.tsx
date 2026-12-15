/**
 * The hall editor: toolbar, canvas, properties panel, undo/redo and saving.
 */
import { Button } from '@wordpress/components';
import {
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { KeyboardEvent as ReactKeyboardEvent } from 'react';

import { loadLayout, saveLayout } from './api';
import Canvas from './Canvas';
import { commit, createHistory, redo, undo, type History } from './history';
import { keyAction } from './keyboard';
import {
	LIMITS,
	OBJECT_TYPES,
	objectIndexFromPath,
	seatCount,
	snap,
	tableCount,
	validate,
	type HallObject,
	type Layout,
	type ObjectType,
} from './layout';
import { errorMessage, objectName, typeLabel } from './messages';
import {
	addObject,
	duplicateObject,
	moveObject,
	removeObject,
	resizeCanvas,
	updateObject,
} from './operations';
import Properties from './Properties';

interface Props {
	template: number;
	initialLayout: Layout;
	initialVersion: number;
}

interface Status {
	kind: 'info' | 'success' | 'error';
	text: string;
}

const ZOOM_MIN = 0.05;
const ZOOM_MAX = 4;

export default function Editor( {
	template,
	initialLayout,
	initialVersion,
}: Props ) {
	const [ history, setHistory ] = useState< History >( () =>
		createHistory( initialLayout )
	);
	const [ draft, setDraft ] = useState< Layout | null >( null );
	const [ saved, setSaved ] = useState< Layout >( initialLayout );
	const [ version, setVersion ] = useState( initialVersion );
	const [ selectedId, setSelectedId ] = useState< string | null >( null );
	const [ zoom, setZoom ] = useState( 1 );
	const [ panning, setPanning ] = useState( false );
	const [ saving, setSaving ] = useState( false );
	const [ conflict, setConflict ] = useState( false );
	const [ status, setStatus ] = useState< Status | null >( null );
	const scrollRef = useRef< HTMLDivElement >( null );

	const layout = draft ?? history.present;
	const dirty = history.present !== saved;
	const selected =
		layout.objects.find( ( object ) => object.id === selectedId ) ?? null;
	const problem = useMemo(
		() => validate( history.present ),
		[ history.present ]
	);

	useLayoutEffect( () => {
		const width = scrollRef.current?.clientWidth ?? 0;

		if ( width > 0 ) {
			setZoom(
				Math.min(
					1,
					Math.max( ZOOM_MIN, ( width - 20 ) / initialLayout.width )
				)
			);
		}
	}, [ initialLayout.width ] );

	useEffect( () => {
		if ( ! dirty ) {
			return undefined;
		}

		const warn = ( event: BeforeUnloadEvent ) => {
			event.preventDefault();
			event.returnValue = '';
		};

		window.addEventListener( 'beforeunload', warn );

		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );

	useEffect( () => {
		const scroll = scrollRef.current;
		const wheel = ( event: WheelEvent ) => {
			if ( event.ctrlKey || event.metaKey ) {
				event.preventDefault();
				setZoom( ( current ) =>
					clampZoom( current * ( event.deltaY < 0 ? 1.1 : 1 / 1.1 ) )
				);
			}
		};

		scroll?.addEventListener( 'wheel', wheel, { passive: false } );

		return () => scroll?.removeEventListener( 'wheel', wheel );
	}, [] );

	function clampZoom( value: number ): number {
		return Math.min( ZOOM_MAX, Math.max( ZOOM_MIN, value ) );
	}

	function apply( next: Layout, mergeKey: string | null = null ) {
		setHistory( ( current ) => commit( current, next, mergeKey ) );
		setDraft( null );
	}

	function announce( text: string, kind: Status[ 'kind' ] = 'info' ) {
		setStatus( { kind, text } );
	}

	function focusObject( id: string ) {
		window.requestAnimationFrame( () => {
			scrollRef.current
				?.querySelector< SVGGElement >(
					`[data-id="${ CSS.escape( id ) }"]`
				)
				?.focus();
		} );
	}

	function add( type: ObjectType ) {
		const scroll = scrollRef.current;
		const at = {
			x: snap(
				( ( scroll?.scrollLeft ?? 0 ) +
					( scroll?.clientWidth ?? 0 ) / 2 ) /
					zoom,
				layout.grid
			),
			y: snap(
				( ( scroll?.scrollTop ?? 0 ) +
					( scroll?.clientHeight ?? 0 ) / 2 ) /
					zoom,
				layout.grid
			),
		};

		if ( layout.objects.length >= LIMITS.maxObjects ) {
			announce( errorMessage( 'too_many', 'objects', layout ), 'error' );
			return;
		}

		const result = addObject( history.present, type, at );
		apply( result.layout );
		setSelectedId( result.id );
		focusObject( result.id );
		announce(
			sprintf(
				/* translators: %s: object type */ __(
					'%s added.',
					'skaut-dance-events'
				),
				typeLabel( type )
			)
		);
	}

	function duplicate() {
		const result = selectedId
			? duplicateObject( history.present, selectedId )
			: null;

		if ( result ) {
			apply( result.layout );
			setSelectedId( result.id );
			focusObject( result.id );
			announce( __( 'Object duplicated.', 'skaut-dance-events' ) );
		}
	}

	function remove() {
		if ( selected ) {
			apply( removeObject( history.present, selected.id ) );
			setSelectedId( null );
			announce(
				sprintf(
					/* translators: %s: object name */ __(
						'%s deleted.',
						'skaut-dance-events'
					),
					objectName( selected )
				)
			);
		}
	}

	function step( direction: 'undo' | 'redo' ) {
		setHistory( ( current ) =>
			direction === 'undo' ? undo( current ) : redo( current )
		);
		setDraft( null );
		announce(
			direction === 'undo'
				? __( 'Undone.', 'skaut-dance-events' )
				: __( 'Redone.', 'skaut-dance-events' )
		);
	}

	function changeObject( patch: Partial< HallObject >, field: string ) {
		if ( selectedId ) {
			apply(
				updateObject( history.present, selectedId, patch ),
				`${ selectedId }:${ field }`
			);
		}
	}

	function changeCanvas(
		patch: { width?: number; height?: number; grid?: number },
		field: string
	) {
		const width = patch.width ?? history.present.width;
		const height = patch.height ?? history.present.height;
		const grid = patch.grid ?? history.present.grid;

		// Ignore intermediate values while typing; resizing would pull objects inside.
		if (
			width < LIMITS.minSize ||
			width > LIMITS.maxSize ||
			height < LIMITS.minSize ||
			height > LIMITS.maxSize ||
			grid < 1 ||
			grid > LIMITS.maxGrid
		) {
			return;
		}

		apply(
			{ ...resizeCanvas( history.present, width, height ), grid },
			`canvas:${ field }`
		);
	}

	function showProblem( path: string, code: string, target: Layout ) {
		const index = objectIndexFromPath( path );
		const object = index === null ? undefined : target.objects[ index ];

		if ( object ) {
			setSelectedId( object.id );
			focusObject( object.id );
		}

		announce( errorMessage( code, path, target ), 'error' );
	}

	async function save() {
		const current = history.present;

		if ( saving ) {
			return;
		}

		if ( problem ) {
			showProblem( problem.path, problem.code, current );
			return;
		}

		setSaving( true );
		announce( __( 'Saving…', 'skaut-dance-events' ) );
		const result = await saveLayout( template, current, version );
		setSaving( false );

		switch ( result.kind ) {
			case 'saved': {
				setVersion( result.version );
				setSaved( current );
				setConflict( false );
				const input = document.getElementById(
					'sde-hall-version'
				) as HTMLInputElement | null;

				if ( input ) {
					input.value = String( result.version );
				}

				announce(
					sprintf(
						/* translators: 1: number of tables, 2: number of seats */
						__(
							'Saved. Tables: %1$d, seats: %2$d.',
							'skaut-dance-events'
						),
						tableCount( current ),
						seatCount( current )
					),
					'success'
				);
				break;
			}
			case 'conflict':
				setConflict( true );
				announce(
					__(
						'Someone else changed this hall in the meantime. Your changes are kept here, but they were not saved.',
						'skaut-dance-events'
					),
					'error'
				);
				break;
			case 'invalid':
				showProblem( result.path, result.code, current );
				break;
			default:
				announce(
					result.message ||
						__(
							'The layout could not be saved.',
							'skaut-dance-events'
						),
					'error'
				);
		}
	}

	async function reload() {
		try {
			const fresh = await loadLayout( template );
			setHistory( createHistory( fresh.layout ) );
			setSaved( fresh.layout );
			setVersion( fresh.version );
			setDraft( null );
			setSelectedId( null );
			setConflict( false );
			announce(
				__( 'The saved layout was loaded.', 'skaut-dance-events' ),
				'success'
			);
		} catch {
			announce(
				__(
					'The saved layout could not be loaded.',
					'skaut-dance-events'
				),
				'error'
			);
		}
	}

	function keyDown( event: ReactKeyboardEvent ) {
		if ( event.key === ' ' && ! isField( event.target ) ) {
			event.preventDefault();
			setPanning( true );
			return;
		}

		const onObject =
			( event.target as Element ).closest?.( '.sde-canvas__object' ) !==
			null;
		const action = keyAction(
			event,
			layout.grid,
			onObject && selected !== null
		);

		if ( ! action ) {
			return;
		}

		event.preventDefault();

		switch ( action.type ) {
			case 'save':
				void save();
				break;
			case 'undo':
			case 'redo':
				step( action.type );
				break;
			case 'duplicate':
				duplicate();
				break;
			case 'delete':
				remove();
				break;
			case 'deselect':
				setSelectedId( null );
				break;
			case 'move':
				if ( selected ) {
					apply(
						moveObject(
							history.present,
							selected.id,
							action.dx,
							action.dy
						),
						`${ selected.id }:move`
					);
				}
				break;
			case 'rotate':
				if ( selected ) {
					changeObject(
						{ rotation: selected.rotation + action.by },
						'rotate'
					);
				}
				break;
		}
	}

	function keyUp( event: ReactKeyboardEvent ) {
		if ( event.key === ' ' ) {
			setPanning( false );
		}
	}

	return (
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions -- Keyboard shortcuts for the whole editor; every control is focusable itself.
		<div className="sde-editor" onKeyDown={ keyDown } onKeyUp={ keyUp }>
			<div
				className="sde-editor__toolbar"
				role="toolbar"
				aria-label={ __( 'Hall editor', 'skaut-dance-events' ) }
			>
				<div
					className="sde-editor__group"
					role="group"
					aria-label={ __( 'Add', 'skaut-dance-events' ) }
				>
					{ OBJECT_TYPES.map( ( type ) => (
						<Button
							key={ type }
							variant="secondary"
							size="compact"
							onClick={ () => add( type ) }
						>
							{ sprintf(
								/* translators: %s: object type */ __(
									'+ %s',
									'skaut-dance-events'
								),
								typeLabel( type )
							) }
						</Button>
					) ) }
				</div>
				<div className="sde-editor__group">
					<Button
						variant="tertiary"
						size="compact"
						onClick={ () => step( 'undo' ) }
						disabled={ history.past.length === 0 }
						accessibleWhenDisabled
					>
						{ __( 'Undo', 'skaut-dance-events' ) }
					</Button>
					<Button
						variant="tertiary"
						size="compact"
						onClick={ () => step( 'redo' ) }
						disabled={ history.future.length === 0 }
						accessibleWhenDisabled
					>
						{ __( 'Redo', 'skaut-dance-events' ) }
					</Button>
					<Button
						variant="tertiary"
						size="compact"
						onClick={ () => setZoom( clampZoom( zoom / 1.25 ) ) }
						label={ __( 'Zoom out', 'skaut-dance-events' ) }
					>
						−
					</Button>
					<span className="sde-editor__zoom">{ `${ Math.round( zoom * 100 ) } %` }</span>
					<Button
						variant="tertiary"
						size="compact"
						onClick={ () => setZoom( clampZoom( zoom * 1.25 ) ) }
						label={ __( 'Zoom in', 'skaut-dance-events' ) }
					>
						+
					</Button>
					<Button
						variant="primary"
						onClick={ () => void save() }
						isBusy={ saving }
						disabled={ saving || ! dirty }
						accessibleWhenDisabled
					>
						{ dirty
							? __( 'Save layout', 'skaut-dance-events' )
							: __( 'Saved', 'skaut-dance-events' ) }
					</Button>
				</div>
			</div>
			<div
				className={ `sde-editor__status${ status ? ` is-${ status.kind }` : '' }` }
				role="status"
				aria-live="polite"
			>
				{ status?.text }
				{ conflict && (
					<Button variant="link" onClick={ () => void reload() }>
						{ __(
							'Discard my changes and load the saved layout',
							'skaut-dance-events'
						) }
					</Button>
				) }
			</div>
			<div className="sde-editor__body">
				<div ref={ scrollRef } className="sde-editor__viewport">
					<Canvas
						layout={ layout }
						zoom={ zoom }
						selectedId={ selectedId }
						panning={ panning }
						scrollRef={ scrollRef }
						onSelect={ setSelectedId }
						onPreview={ setDraft }
						onCommit={ ( next ) =>
							next ? apply( next ) : setDraft( null )
						}
					/>
				</div>
				<Properties
					layout={ layout }
					object={ selected }
					onObjectChange={ changeObject }
					onCanvasChange={ changeCanvas }
					onDuplicate={ duplicate }
					onDelete={ remove }
				/>
			</div>
			<p className="description sde-editor__help">
				{ __(
					'Keyboard: Tab selects objects, arrows move by the grid step (Shift: 1 cm), R rotates, Delete removes, Ctrl+D duplicates, Ctrl+Z undoes, Ctrl+Shift+Z redoes, Ctrl+S saves. Hold Space and drag to pan, Ctrl + wheel zooms, Alt while dragging ignores the grid.',
					'skaut-dance-events'
				) }
			</p>
		</div>
	);
}

function isField( target: EventTarget ): boolean {
	return (
		target instanceof HTMLElement &&
		[ 'INPUT', 'TEXTAREA', 'SELECT', 'BUTTON' ].includes( target.tagName )
	);
}
