/**
 * Scanning tickets at the door (ADR-0046): a barcode reader types into the code field and presses Enter, or the
 * phone camera reads the QR code (`BarcodeDetector` where the browser has it, `jsqr` elsewhere, e.g. on iPhone).
 * The server decides; this script only shows its answer big, with a sound and a vibration.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import jsQR from 'jsqr';

export type Tone = 'ok' | 'warn' | 'error';

export interface ScanResult {
	result: string;
	message: string;
	ticket: { holder: string; line: string; state: string } | null;
	pending: number[];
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
	if ( 'checked_in' === result ) {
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

	const show = (
		kind: Tone,
		lines: string[],
		pending: number[] = []
	): void => {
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

		if ( pending.length > 0 ) {
			const more = document.createElement( 'button' );

			more.type = 'button';
			more.className = 'button button-primary sde-scan__more';
			more.textContent = sprintf(
				/* translators: %d: number of tickets */
				_n(
					'Check in %d more ticket of this order',
					'Check in %d more tickets of this order',
					pending.length,
					'skaut-dance-events'
				),
				pending.length
			);
			more.addEventListener( 'click', () => {
				more.disabled = true;
				post< { message: string } >( '/checkin/tickets', {
					items: pending,
				} )
					.then( ( data ) => {
						more.replaceWith( data.message );
						feedback( 'ok' );
					} )
					.catch( ( error: Error ) => {
						more.replaceWith( error.message );
						feedback( 'error' );
					} );
			} );
			output.append( more );
		}

		feedback( kind );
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

			show(
				tone( data.result ),
				[
					data.message,
					data.ticket?.holder ?? '',
					data.ticket?.line ?? '',
					data.ticket?.state ?? '',
				],
				'checked_in' === data.result ? data.pending : []
			);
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
