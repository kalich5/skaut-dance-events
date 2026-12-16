/**
 * Scanning orders at the door (ADR-0046, ADR-0047): a barcode reader types into the code field and presses Enter,
 * or the phone camera reads the QR code (`BarcodeDetector` where the browser has it, `jsqr` elsewhere, e.g. on
 * iPhone). The server shows the order; the operator unticks whoever is missing and confirms.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import jsQR from 'jsqr';

export type Tone = 'ok' | 'warn' | 'error';

export interface ScanTicket {
	id: number;
	label: string;
	checked_in: boolean;
	state: string;
}

export interface ScanResult {
	result: string;
	message: string;
	order: { holder: string; line: string; tickets: ScanTicket[] } | null;
}

interface Detector {
	detect: (
		source: CanvasImageSource
	) => Promise< Array< { rawValue: string } > >;
}

// The same code read again within this time is the same ticket still in front of the camera.
const REPEAT = 3000;
const INTERVAL = 250;

export function tone( result: string ): Tone {
	if ( 'ready' === result ) {
		return 'ok';
	}

	return 'duplicate' === result ? 'warn' : 'error';
}

function feedback( kind: Tone ): void {
	navigator.vibrate?.( 'ok' === kind ? 120 : [ 250, 100, 250 ] );

	try {
		const audio = new AudioContext();
		const beep = audio.createOscillator();

		beep.frequency.value = 'ok' === kind ? 880 : 220;
		beep.connect( audio.destination );
		beep.start();
		beep.stop( audio.currentTime + ( 'ok' === kind ? 0.15 : 0.4 ) );
	} catch {
		// No sound is fine.
	}
}

export function setupScan( root: HTMLElement ): void {
	const form = root.querySelector< HTMLFormElement >( '.sde-scan__form' );
	const input = root.querySelector< HTMLInputElement >( '.sde-scan__code' );
	const output = root.querySelector< HTMLElement >( '.sde-scan__result' );
	const api = root.dataset.api ?? '';
	const event = Number( root.dataset.event );

	if ( ! form || ! input || ! output || ! api || ! event ) {
		return;
	}

	const camera =
		root.querySelector< HTMLButtonElement >( '.sde-scan__camera' );
	const video = root.querySelector< HTMLVideoElement >( '.sde-scan__video' );
	let busy = false;
	let last = '';
	let lastAt = 0;
	let stream: MediaStream | null = null;

	const post = async < T >( path: string, body: object ): Promise< T > => {
		const response = await fetch( api + path, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': root.dataset.nonce ?? '',
			},
			body: JSON.stringify( { event, ...body } ),
		} );
		const data = ( await response.json() ) as T & { message?: string };

		if ( ! response.ok ) {
			throw new Error( data.message ?? String( response.status ) );
		}

		return data;
	};

	const show = ( kind: Tone, lines: string[] ): void => {
		output.replaceChildren();
		output.className = `sde-scan__result sde-scan__result--${ kind }`;
		lines
			.filter( ( line ) => '' !== line )
			.forEach( ( line, index ) => {
				const element = document.createElement(
					0 === index ? 'strong' : 'p'
				);

				element.textContent = line;
				output.append( element );
			} );
		feedback( kind );
	};

	const confirm = ( tickets: ScanTicket[] ): void => {
		const list = document.createElement( 'ul' );
		const boxes: HTMLInputElement[] = [];
		const button = document.createElement( 'button' );
		const label = (): void => {
			const count = boxes.filter( ( box ) => box.checked ).length;

			button.disabled = 0 === count;
			button.textContent = sprintf(
				/* translators: %d: number of tickets */
				_n(
					'Check in %d ticket',
					'Check in %d tickets',
					count,
					'skaut-dance-events'
				),
				count
			);
		};

		list.className = 'sde-scan__tickets';
		tickets.forEach( ( ticket ) => {
			const item = document.createElement( 'li' );
			const text = document.createElement( 'label' );

			if ( ticket.checked_in ) {
				text.textContent = `${ ticket.label } – ${ ticket.state }`;
			} else {
				const box = document.createElement( 'input' );

				box.type = 'checkbox';
				box.checked = true;
				box.value = String( ticket.id );
				box.addEventListener( 'change', label );
				boxes.push( box );
				text.append( box, ` ${ ticket.label }` );
			}

			item.append( text );
			list.append( item );
		} );
		output.append( list );

		if ( 0 === boxes.length ) {
			return;
		}

		button.type = 'button';
		button.className = 'button button-primary sde-scan__confirm';
		button.addEventListener( 'click', () => {
			button.disabled = true;
			post< { message: string } >( '/checkin/tickets', {
				items: boxes
					.filter( ( box ) => box.checked )
					.map( ( box ) => Number( box.value ) ),
			} )
				.then( ( data ) => show( 'ok', [ data.message ] ) )
				.catch( ( error: Error ) =>
					show( 'error', [
						__( 'Not checked in', 'skaut-dance-events' ),
						error.message,
					] )
				)
				.finally( () => input.focus() );
		} );
		label();
		output.append( button );
	};

	const check = async ( code: string ): Promise< void > => {
		const now = Date.now();

		if (
			busy ||
			'' === code ||
			( code === last && now - lastAt < REPEAT )
		) {
			return;
		}

		busy = true;
		last = code;
		lastAt = now;

		try {
			const data = await post< ScanResult >( '/checkin/scan', { code } );

			show( tone( data.result ), [
				data.message,
				data.order?.holder ?? '',
				data.order?.line ?? '',
			] );

			if ( data.order && 'ready' === data.result ) {
				confirm( data.order.tickets );
			} else {
				data.order?.tickets.forEach( ( ticket ) => {
					const line = document.createElement( 'p' );

					line.textContent = `${ ticket.label } – ${ ticket.state }`;
					output.append( line );
				} );
			}
		} catch ( error ) {
			show( 'error', [
				__( 'Not checked', 'skaut-dance-events' ),
				( error as Error ).message,
			] );
		} finally {
			busy = false;
			input.focus();
		}
	};

	const stop = (): void => {
		stream?.getTracks().forEach( ( track ) => track.stop() );
		stream = null;

		if ( video ) {
			video.hidden = true;
		}

		if ( camera ) {
			camera.textContent = __( 'Scan with camera', 'skaut-dance-events' );
		}
	};

	const read = ( detector: Detector | null ): void => {
		const canvas = document.createElement( 'canvas' );
		const context = canvas.getContext( '2d', { willReadFrequently: true } );

		const frame = async (): Promise< void > => {
			if ( ! stream || ! video ) {
				return;
			}

			if ( video.readyState >= 2 ) {
				let code = '';

				if ( detector ) {
					code =
						( await detector.detect( video ) )[ 0 ]?.rawValue ?? '';
				} else if ( context ) {
					canvas.width = video.videoWidth;
					canvas.height = video.videoHeight;
					context.drawImage( video, 0, 0 );
					code =
						jsQR(
							context.getImageData(
								0,
								0,
								canvas.width,
								canvas.height
							).data,
							canvas.width,
							canvas.height
						)?.data ?? '';
				}

				await check( code );
			}

			window.setTimeout( () => void frame(), INTERVAL );
		};

		void frame();
	};

	form.addEventListener( 'submit', ( submitted ) => {
		submitted.preventDefault();
		const code = input.value.trim();

		input.value = '';
		// A reader may scan the same ticket again on purpose.
		last = '';
		void check( code );
	} );

	camera?.addEventListener( 'click', () => {
		if ( stream ) {
			stop();

			return;
		}

		navigator.mediaDevices
			?.getUserMedia( {
				video: { facingMode: 'environment' },
				audio: false,
			} )
			.then( async ( media ) => {
				const Native = (
					window as unknown as {
						BarcodeDetector?: new ( options: {
							formats: string[];
						} ) => Detector;
					}
				 ).BarcodeDetector;

				stream = media;

				if ( video ) {
					video.srcObject = media;
					video.hidden = false;
					await video.play();
				}

				camera.textContent = __( 'Stop camera', 'skaut-dance-events' );
				read(
					Native ? new Native( { formats: [ 'qr_code' ] } ) : null
				);
			} )
			.catch( () =>
				show( 'error', [
					__( 'The camera is not available', 'skaut-dance-events' ),
					__(
						'Allow the camera for this site, or use the code field.',
						'skaut-dance-events'
					),
				] )
			);
	} );

	root.hidden = false;
	input.focus();
}

document
	.querySelectorAll< HTMLElement >( '.sde-scan' )
	.forEach( ( root ) => setupScan( root ) );
