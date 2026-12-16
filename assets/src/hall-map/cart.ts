/**
 * Seat selection and the cart of the public hall map (ADR-0023). The server holds the reservation and quotes the
 * prices; this only shows them. Without the cart elements of the template the map stays read-only.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

import {
	attendeeSlots,
	call,
	formatPrice,
	ownSeats,
	readStored,
	remaining,
	rovingIndex,
	ticketCount,
	storageKey,
	svgImage,
	url,
	type Failure,
	type Item,
	type Order,
	type Reservation,
	type Result,
} from './reservation';

const POLL = 30_000;
const STATES = [ 'available', 'selected', 'reserved', 'unavailable' ];

function message( failure: Failure ): string {
	switch ( failure ) {
		case 'taken':
			return __(
				'Someone else has just taken this seat. The map is updated.',
				'skaut-dance-events'
			);
		case 'expired':
			return __(
				'Your reservation has expired. Please select again.',
				'skaut-dance-events'
			);
		case 'limit':
			return __(
				'You have reached the most tickets one order may have.',
				'skaut-dance-events'
			);
		case 'capacity':
			return __(
				'Not that many tickets are left.',
				'skaut-dance-events'
			);
		case 'invalid':
			return __( 'Please check the form.', 'skaut-dance-events' );
		case 'not_on_sale':
			return __( 'This is not on sale now.', 'skaut-dance-events' );
		case 'rate_limited':
			return __(
				'Too many attempts. Please try again in a few minutes.',
				'skaut-dance-events'
			);
		default:
			return __(
				'Something went wrong. Please try again.',
				'skaut-dance-events'
			);
	}
}

function fieldMessage( error?: string ): string {
	if ( 'required' === error ) {
		return __( 'This field is required.', 'skaut-dance-events' );
	}

	return 'too_long' === error
		? __( 'This is too long.', 'skaut-dance-events' )
		: __( 'Please check this value.', 'skaut-dance-events' );
}

function storage(): Storage | null {
	try {
		return window.localStorage;
	} catch {
		return null;
	}
}

export function setupCart( root: HTMLElement ): void {
	const api = root.dataset.api ?? '';
	const event = Number( root.dataset.event );
	const cart = root.querySelector< HTMLElement >( '.sde-hall-map__cart' );
	const status = root.querySelector< HTMLElement >( '.sde-hall-map__status' );

	if ( '' === api || ! event || ! cart || ! status ) {
		return;
	}

	const svg = root.querySelector< SVGSVGElement >( '.sde-hall-map__svg' );
	const list = cart.querySelector< HTMLElement >( '.sde-hall-map__items' );
	const total = cart.querySelector< HTMLElement >( '.sde-hall-map__total' );
	const timer = cart.querySelector< HTMLElement >( '.sde-hall-map__timer' );
	const form = cart.querySelector< HTMLFormElement >(
		'.sde-hall-map__checkout'
	);
	const attendees = form?.querySelector< HTMLElement >(
		'.sde-hall-map__attendee-list'
	);
	const bar = root.querySelector< HTMLElement >( '.sde-hall-map__bar' );
	const summary = bar?.querySelector< HTMLElement >(
		'.sde-hall-map__bar-summary'
	);
	// The bar shows only while the cart is off screen (ADR-0037); without the observer it stays on.
	let cartOnScreen = false;
	const proceed = cart.querySelector< HTMLButtonElement >(
		'[data-cart="continue"]'
	);
	const confirmation = root.querySelector< HTMLElement >(
		'.sde-hall-map__confirmation'
	);
	const key = storageKey( api, event );
	const locale = document.documentElement.lang || undefined;
	const seats = [ ...root.querySelectorAll< SVGGElement >( '[data-seat]' ) ];
	const initial = new Map(
		seats.map( ( seat ) => [
			seat.dataset.seat ?? '',
			seat.dataset.state ?? 'unavailable',
		] )
	);
	let availability: Record< string, string > = {};
	let token = '';
	let reservation: Reservation | null = null;
	let busy = false;
	let warned = '';
	const WARN = 120_000;

	const say = ( text: string ): void => {
		status.textContent = text;
	};

	const label = ( item: Item ): string => {
		const name = ( selector: string ): string =>
			(
				root.querySelector( selector )?.getAttribute( 'aria-label' ) ??
				''
			).split( ' – ' )[ 0 ] ?? '';

		if ( 'standing' === item.kind ) {
			const type =
				root.querySelector< HTMLElement >(
					`.sde-hall-map__add[data-type="${ item.ticket_type }"]`
				)?.dataset.name ?? '';

			return `${ item.quantity }× ${ type }`;
		}

		return 'table' === item.kind
			? name( `[data-table="${ CSS.escape( item.object_id ?? '' ) }"]` )
			: name( `[data-seat="${ CSS.escape( item.object_id ?? '' ) }"]` );
	};

	// One optional name field per ticket; typed names survive a rebuild.
	const buildAttendees = (): void => {
		if ( ! attendees ) {
			return;
		}

		const typed = new Map(
			[
				...attendees.querySelectorAll< HTMLInputElement >( 'input' ),
			].map( ( input ) => [ input.dataset.attendee ?? '', input.value ] )
		);

		attendees.replaceChildren(
			...attendeeSlots( reservation ).map( ( slot ) => {
				const row = document.createElement( 'p' );
				const caption = document.createElement( 'label' );
				const input = document.createElement( 'input' );
				const id = `${ form?.id || 'sde' }-attendee-${ slot.key }`;
				const seat = root
					.querySelector(
						`[data-seat="${ CSS.escape( slot.key ) }"]`
					)
					?.getAttribute( 'aria-label' )
					?.split( ' – ' )[ 0 ];

				row.className = 'sde-hall-map__field';
				caption.htmlFor = id;
				caption.textContent =
					seat ??
					`${ label( { ...slot.item, quantity: 1 } ).replace(
						/^1× /,
						''
					) } ${ slot.index + 1 }`;
				input.id = id;
				input.type = 'text';
				input.maxLength = 100;
				input.autocomplete = 'off';
				input.dataset.attendee = slot.key;
				input.value = typed.get( slot.key ) ?? '';
				row.append( caption, input );

				return row;
			} )
		);
	};

	const clearErrors = (): void => {
		form?.querySelectorAll( '.sde-hall-map__error' ).forEach( ( error ) => {
			error.textContent = '';
		} );
		form?.querySelectorAll( '[aria-invalid]' ).forEach( ( input ) =>
			input.removeAttribute( 'aria-invalid' )
		);
	};

	const showError = ( field: string, error?: string ): void => {
		const input = field.startsWith( 'attendees.' )
			? form?.querySelector< HTMLInputElement >(
					`[data-attendee="${ CSS.escape( field.slice( 10 ) ) }"]`
				)
			: form?.querySelector< HTMLInputElement >(
					`[name="${ CSS.escape( field ) }"]`
				);

		if ( ! input ) {
			say( message( 'invalid' ) );

			return;
		}

		input.setAttribute( 'aria-invalid', 'true' );
		// The first invalid field in the form, not the last one reported.
		form?.querySelector< HTMLElement >( '[aria-invalid="true"]' )?.focus();

		const target = document.getElementById(
			input.getAttribute( 'aria-describedby' ) ?? ''
		);

		if ( target ) {
			target.textContent = fieldMessage( error );
		} else {
			say( fieldMessage( error ) );
		}
	};

	const render = (): void => {
		const own = ownSeats( reservation );

		seats.forEach( ( seat ) => {
			const id = seat.dataset.seat ?? '';
			const base =
				availability[ id ] ?? initial.get( id ) ?? 'unavailable';
			const state = own.has( id ) ? 'selected' : base;

			STATES.forEach( ( name ) =>
				seat.classList.toggle(
					`sde-hall-map__seat--${ name }`,
					name === state
				)
			);
			seat.dataset.state = state;
			seat.querySelector( '.sde-hall-map__cross' )?.setAttribute(
				'visibility',
				'available' === state || 'selected' === state
					? 'hidden'
					: 'visible'
			);

			if ( seat.hasAttribute( 'role' ) ) {
				seat.setAttribute( 'aria-pressed', String( own.has( id ) ) );
				seat.setAttribute(
					'aria-disabled',
					String( 'available' !== state && 'selected' !== state )
				);
			}
		} );

		const items = reservation?.items ?? [];

		cart.hidden = 0 === items.length;

		if ( proceed ) {
			proceed.disabled = ! form || 0 === items.length;
		}

		if ( form && 0 === items.length ) {
			form.hidden = true;
		} else if ( form && ! form.hidden ) {
			buildAttendees();
		}
		list?.replaceChildren(
			...items.map( ( item ) => {
				const row = document.createElement( 'li' );
				const remove = document.createElement( 'button' );

				row.className = 'sde-hall-map__item';
				row.textContent = `${ label( item ) } – ${
					item.price ? formatPrice( item.price, locale ?? 'cs' ) : '—'
				} `;
				remove.type = 'button';
				remove.className = 'sde-hall-map__button';
				remove.dataset.item = String( item.id );
				remove.textContent = __( 'Remove', 'skaut-dance-events' );
				remove.setAttribute(
					'aria-label',
					sprintf(
						/* translators: %s: seat, table or tickets */
						__( 'Remove %s', 'skaut-dance-events' ),
						label( item )
					)
				);
				row.append( remove );

				return row;
			} )
		);

		if ( total ) {
			total.textContent = reservation?.total
				? sprintf(
						/* translators: %s: price */
						__( 'Total: %s', 'skaut-dance-events' ),
						formatPrice( reservation.total, locale ?? 'cs' )
					)
				: '';
		}

		tick();
	};

	const drop = (): void => {
		token = '';
		reservation = null;
		storage()?.removeItem( key );
		render();
	};

	const refresh = async (): Promise< void > => {
		const result = await call< { seats: Record< string, string > } >(
			fetch,
			url( api, `/events/${ event }/availability` ),
			'GET',
			''
		);

		if ( result.ok ) {
			availability = result.data.seats;
			render();
		}
	};

	const accept = ( result: Result< Reservation > ): void => {
		if ( result.ok ) {
			reservation = result.data;
			storage()?.setItem(
				key,
				JSON.stringify( { token, expires: result.data.expires_at } )
			);
			render();

			return;
		}

		if ( 'expired' === result.failure ) {
			drop();
		}

		say( message( result.failure ) );
	};

	function showBar(): void {
		if ( ! bar || ! summary ) {
			return;
		}

		const items = reservation?.items ?? [];

		bar.hidden = 0 === items.length || cartOnScreen;
		summary.textContent = reservation
			? [
					sprintf(
						/* translators: %d: number of tickets */
						_n(
							'%d ticket',
							'%d tickets',
							ticketCount( items ),
							'skaut-dance-events'
						),
						ticketCount( items )
					),
					reservation.total
						? formatPrice( reservation.total, locale ?? 'cs' )
						: '',
					remaining( reservation.expires_at, new Date() ),
				]
					.filter( Boolean )
					.join( ' · ' )
			: '';
	}

	function tick(): void {
		showBar();

		if ( ! timer || ! reservation ) {
			return;
		}

		if ( Date.parse( reservation.expires_at ) <= Date.now() ) {
			drop();
			say( message( 'expired' ) );
			void refresh();

			return;
		}

		// Announced once, two minutes before the end; the timer itself is not a live region.
		if (
			warned !== reservation.expires_at &&
			Date.parse( reservation.expires_at ) - Date.now() <= WARN
		) {
			warned = reservation.expires_at;
			say(
				__(
					'Your selection is held for less than two minutes. Finish the order or the seats will be released.',
					'skaut-dance-events'
				)
			);
		}

		timer.textContent = sprintf(
			/* translators: %s: minutes and seconds, e.g. 12:05 */
			__( 'Held for you for %s', 'skaut-dance-events' ),
			remaining( reservation.expires_at, new Date() )
		);
	}

	// Runs one change at a time; creates the reservation on the first one.
	const change = async (
		method: string,
		path: string,
		body?: Record< string, unknown >
	): Promise< void > => {
		if ( busy ) {
			return;
		}

		busy = true;
		say( '' );

		try {
			if ( '' === token ) {
				const created = await call< {
					token: string;
					reservation: Reservation;
				} >(
					fetch,
					url( api, `/events/${ event }/reservations` ),
					'POST',
					''
				);

				if ( ! created.ok ) {
					say( message( created.failure ) );

					return;
				}

				token = created.data.token;
				accept( { ok: true, data: created.data.reservation } );
			}

			accept(
				await call< Reservation >(
					fetch,
					url( api, path ),
					method,
					token,
					body
				)
			);
		} finally {
			busy = false;
			void refresh();
		}
	};

	const release = async (): Promise< void > => {
		if ( '' !== token ) {
			await call(
				fetch,
				url( api, '/reservations/current' ),
				'DELETE',
				token
			);
		}

		drop();
		say( __( 'Your selection was released.', 'skaut-dance-events' ) );
		void refresh();
	};

	const placed = ( order: Order ): void => {
		drop();

		if ( confirmation ) {
			confirmation.textContent = sprintf(
				/* translators: 1: variable symbol, 2: amount, 3: date and time */
				__(
					'Thank you, your order is placed. Variable symbol: %1$s. Amount: %2$s. Please pay by %3$s.',
					'skaut-dance-events'
				),
				order.variable_symbol,
				formatPrice( order.total, locale ?? 'cs' ),
				new Date( order.due_at ).toLocaleString( locale )
			);
			if ( order.payment ) {
				const details = document.createElement( 'dl' );
				const rows: Array< [ string, string ] > = [
					[
						__( 'Account', 'skaut-dance-events' ),
						order.payment.account,
					],
					[ __( 'IBAN', 'skaut-dance-events' ), order.payment.iban ],
					[
						__( 'Account holder', 'skaut-dance-events' ),
						order.payment.holder,
					],
					[
						__( 'Amount', 'skaut-dance-events' ),
						formatPrice( order.total, locale ?? 'cs' ),
					],
					[
						__( 'Variable symbol', 'skaut-dance-events' ),
						order.variable_symbol,
					],
					[
						__( 'Message', 'skaut-dance-events' ),
						order.payment.message,
					],
				];
				const qr = document.createElement( 'img' );

				details.className = 'sde-hall-map__payment';
				rows.filter( ( [ , value ] ) => '' !== value ).forEach(
					( [ name, value ] ) => {
						const term = document.createElement( 'dt' );
						const description = document.createElement( 'dd' );

						term.textContent = name;
						description.textContent = value;
						details.append( term, description );
					}
				);
				qr.className = 'sde-hall-map__qr';
				qr.src = svgImage( order.payment.qr_svg );
				qr.alt = __(
					'QR Platba code with the payment details',
					'skaut-dance-events'
				);
				qr.width = 200;
				qr.height = 200;
				confirmation.append( details, qr );
			}

			confirmation.hidden = false;
			confirmation.focus();
		}

		void refresh();
	};

	form?.addEventListener( 'submit', ( submitted ) => {
		submitted.preventDefault();

		if ( busy || '' === token ) {
			return;
		}

		const value = ( name: string ): string =>
			form.querySelector< HTMLInputElement >( `[name="${ name }"]` )
				?.value ?? '';
		const names: Record< string, string > = {};

		form.querySelectorAll< HTMLInputElement >( '[data-attendee]' ).forEach(
			( input ) => {
				if ( '' !== input.value.trim() ) {
					names[ input.dataset.attendee ?? '' ] = input.value;
				}
			}
		);
		clearErrors();
		say( '' );
		busy = true;

		void call< Order >(
			fetch,
			url( api, '/reservations/current/checkout' ),
			'POST',
			token,
			{
				customer: {
					first_name: value( 'first_name' ),
					last_name: value( 'last_name' ),
					email: value( 'email' ),
					phone: value( 'phone' ),
				},
				attendees: names,
				consent:
					form.querySelector< HTMLInputElement >( '[name="consent"]' )
						?.checked ?? false,
			}
		).then( ( result ) => {
			busy = false;

			if ( result.ok ) {
				placed( result.data );
			} else if ( 'invalid' === result.failure && result.field ) {
				showError( result.field, result.error );
			} else {
				if ( 'expired' === result.failure ) {
					drop();
				}

				say( message( result.failure ) );
				void refresh();
			}
		} );
	} );

	const activate = ( target: Element ): void => {
		const own = ownSeats( reservation );
		const seat = target.closest< SVGGElement >( '[data-seat][role]' );
		const table = target.closest< SVGGElement >( '[data-table]' );

		if ( seat ) {
			const id = seat.dataset.seat ?? '';
			const item = own.get( id );

			if ( item ) {
				void change(
					'DELETE',
					`/reservations/current/items/${ item.id }`
				);
			} else if ( 'available' === seat.dataset.state ) {
				void change( 'POST', '/reservations/current/items', {
					seat: id,
				} );
			}
		} else if ( table ) {
			const id = table.dataset.table ?? '';
			const item = reservation?.items.find(
				( entry ) => 'table' === entry.kind && entry.object_id === id
			);

			void ( item
				? change( 'DELETE', `/reservations/current/items/${ item.id }` )
				: change( 'POST', '/reservations/current/items', {
						table: id,
					} ) );
		}
	};

	svg?.addEventListener( 'click', ( clicked ) =>
		activate( clicked.target as Element )
	);
	// Roving tabindex (ADR-0036): the map is one tab stop and the arrow keys move between seats and tables.
	const targets = [
		...( svg?.querySelectorAll< SVGGElement >( '[role="button"]' ) ?? [] ),
	];
	const rove = ( next: SVGGElement ): void => {
		targets.forEach( ( target ) =>
			target.setAttribute( 'tabindex', target === next ? '0' : '-1' )
		);
	};

	if ( targets[ 0 ] ) {
		rove( targets[ 0 ] );
	}

	svg?.addEventListener( 'focusin', ( focused ) => {
		const target = ( focused.target as Element ).closest< SVGGElement >(
			'[role="button"]'
		);

		if ( target ) {
			rove( target );
		}
	} );
	svg?.addEventListener( 'keydown', ( pressed ) => {
		if ( 'Enter' === pressed.key || ' ' === pressed.key ) {
			pressed.preventDefault();
			activate( pressed.target as Element );

			return;
		}

		const current = targets.indexOf(
			( pressed.target as Element ).closest< SVGGElement >(
				'[role="button"]'
			) as SVGGElement
		);
		const next =
			current < 0
				? null
				: rovingIndex( pressed.key, current, targets.length );

		if ( null !== next ) {
			pressed.preventDefault();
			targets[ next ]?.focus();
		}
	} );

	root.addEventListener( 'click', ( clicked ) => {
		const target = clicked.target as HTMLElement;
		const add = target.closest< HTMLElement >( '.sde-hall-map__add' );
		const item = target.closest< HTMLElement >( '[data-item]' );
		const action =
			target.closest< HTMLElement >( '[data-cart]' )?.dataset.cart;

		if ( add && target.closest( 'button' ) ) {
			void change( 'POST', '/reservations/current/items', {
				ticket_type: Number( add.dataset.type ),
				quantity: Number(
					add.querySelector< HTMLInputElement >( 'input' )?.value ?? 1
				),
			} );
		} else if ( item ) {
			void change(
				'DELETE',
				`/reservations/current/items/${ item.dataset.item ?? '' }`
			);
		} else if ( 'show' === action ) {
			cart.scrollIntoView( { block: 'start' } );
			cart.focus();
		} else if ( 'release' === action ) {
			void release();
		} else if ( 'continue' === action && form ) {
			form.hidden = false;
			buildAttendees();
			form.querySelector< HTMLInputElement >( 'input' )?.focus();
		}
	} );

	if ( 'IntersectionObserver' in window ) {
		new IntersectionObserver( ( [ entry ] ) => {
			cartOnScreen = entry?.isIntersecting ?? false;
			showBar();
		} ).observe( cart );
	}

	window.setInterval( tick, 1000 );
	window.setInterval( () => {
		if ( 'visible' === document.visibilityState ) {
			void refresh();
		}
	}, POLL );
	document.addEventListener( 'visibilitychange', () => {
		if ( 'visible' === document.visibilityState ) {
			void refresh();
		}
	} );

	// Restore the cart of a reload, then load the current availability: the page itself may be cached.
	void ( async () => {
		const stored = readStored(
			storage()?.getItem( key ) ?? null,
			new Date()
		);

		if ( stored ) {
			token = stored.token;
			accept(
				await call< Reservation >(
					fetch,
					url( api, '/reservations/current' ),
					'GET',
					token
				)
			);
			say( '' );
		}

		await refresh();
	} )();
}
