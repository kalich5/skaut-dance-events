/**
 * The REST calls of the editor (`skaut-dance-events/v1`, ADR-0017).
 */
import apiFetch from '@wordpress/api-fetch';

import type { Layout } from './layout';

export type SaveResult =
	| { kind: 'saved'; version: number }
	| { kind: 'conflict' }
	| { kind: 'invalid'; path: string; code: string }
	| { kind: 'error'; message: string };

interface RestError {
	code?: string;
	message?: string;
	data?: { status?: number; error?: string; path?: string };
}

function path( template: number ): string {
	return `/skaut-dance-events/v1/hall-templates/${ template }/layout`;
}

export async function saveLayout(
	template: number,
	layout: Layout,
	version: number
): Promise< SaveResult > {
	try {
		const response = await apiFetch< { version: number } >( {
			path: path( template ),
			method: 'PUT',
			data: { layout, version },
		} );

		return { kind: 'saved', version: response.version };
	} catch ( caught ) {
		const error = ( caught ?? {} ) as RestError;

		if ( error.data?.status === 409 ) {
			return { kind: 'conflict' };
		}

		if ( error.data?.status === 422 ) {
			return {
				kind: 'invalid',
				path: error.data.path ?? '',
				code: error.data.error ?? '',
			};
		}

		return { kind: 'error', message: error.message ?? '' };
	}
}

export function loadLayout(
	template: number
): Promise< { layout: Layout; version: number } > {
	return apiFetch< { layout: Layout; version: number } >( {
		path: path( template ),
	} );
}
