import apiFetch from '@wordpress/api-fetch';
import { beforeEach, describe, expect, it, vi, type Mock } from 'vitest';

import { saveLayout } from './api';
import { keyAction } from './keyboard';
import { documentFixture } from './fixtures';
import { errorMessage } from './messages';

vi.mock( '@wordpress/api-fetch', () => ( { default: vi.fn() } ) );

const mockedFetch = apiFetch as unknown as Mock;

describe( 'saveLayout', () => {
	beforeEach( () => {
		mockedFetch.mockReset();
	} );

	it( 'sends the layout with the loaded version and returns the new version', async () => {
		mockedFetch.mockResolvedValue( {
			version: 3,
			seat_count: 14,
			table_count: 2,
		} );

		await expect( saveLayout( 7, documentFixture(), 2 ) ).resolves.toEqual(
			{ kind: 'saved', version: 3 }
		);
		expect( mockedFetch ).toHaveBeenCalledWith( {
			path: '/skaut-dance-events/v1/hall-templates/7/layout',
			method: 'PUT',
			data: { layout: documentFixture(), version: 2 },
		} );
	} );

	it( 'maps a conflict', async () => {
		mockedFetch.mockRejectedValue( {
			code: 'sde_conflict',
			data: { status: 409 },
		} );

		await expect( saveLayout( 7, documentFixture(), 2 ) ).resolves.toEqual(
			{ kind: 'conflict' }
		);
	} );

	it( 'maps a validation error with its path', async () => {
		mockedFetch.mockRejectedValue( {
			code: 'sde_invalid_layout',
			data: { status: 422, error: 'duplicate', path: 'objects.1.number' },
		} );

		await expect( saveLayout( 7, documentFixture(), 2 ) ).resolves.toEqual(
			{
				kind: 'invalid',
				path: 'objects.1.number',
				code: 'duplicate',
			}
		);
	} );

	it( 'maps other failures to a message', async () => {
		mockedFetch.mockRejectedValue( {
			code: 'rest_forbidden',
			message: 'Forbidden',
			data: { status: 403 },
		} );

		await expect( saveLayout( 7, documentFixture(), 2 ) ).resolves.toEqual(
			{ kind: 'error', message: 'Forbidden' }
		);
	} );
} );

describe( 'errorMessage', () => {
	it( 'names the object and the field', () => {
		expect(
			errorMessage( 'duplicate', 'objects.1.number', documentFixture() )
		).toBe( 'Table 2, 5 seats: table number is used more than once.' );
		expect(
			errorMessage( 'out_of_range', 'width', documentFixture() )
		).toBe( 'Hall width is out of the allowed range.' );
	} );
} );

describe( 'keyAction', () => {
	const key = (
		value: string,
		modifiers: Partial< {
			ctrlKey: boolean;
			metaKey: boolean;
			shiftKey: boolean;
		} > = {}
	) => ( {
		key: value,
		ctrlKey: false,
		metaKey: false,
		shiftKey: false,
		...modifiers,
	} );

	it( 'moves by the grid step, or by 1 with Shift', () => {
		expect( keyAction( key( 'ArrowLeft' ), 50, true ) ).toEqual( {
			type: 'move',
			dx: -50,
			dy: 0,
		} );
		expect(
			keyAction( key( 'ArrowDown', { shiftKey: true } ), 50, true )
		).toEqual( { type: 'move', dx: 0, dy: 1 } );
	} );

	it( 'maps editing shortcuts on an object', () => {
		expect( keyAction( key( 'Delete' ), 50, true ) ).toEqual( {
			type: 'delete',
		} );
		expect( keyAction( key( 'r' ), 50, true ) ).toEqual( {
			type: 'rotate',
			by: 15,
		} );
		expect( keyAction( key( 'R', { shiftKey: true } ), 50, true ) ).toEqual(
			{ type: 'rotate', by: -15 }
		);
		expect( keyAction( key( 'd', { ctrlKey: true } ), 50, true ) ).toEqual(
			{ type: 'duplicate' }
		);
		expect( keyAction( key( 'z', { metaKey: true } ), 50, true ) ).toEqual(
			{ type: 'undo' }
		);
		expect(
			keyAction( key( 'Z', { ctrlKey: true, shiftKey: true } ), 50, true )
		).toEqual( { type: 'redo' } );
		expect( keyAction( key( 'Escape' ), 50, true ) ).toEqual( {
			type: 'deselect',
		} );
	} );

	it( 'leaves text fields alone except for saving', () => {
		expect( keyAction( key( 'ArrowLeft' ), 50, false ) ).toBeNull();
		expect( keyAction( key( 'Backspace' ), 50, false ) ).toBeNull();
		expect(
			keyAction( key( 'z', { ctrlKey: true } ), 50, false )
		).toBeNull();
		expect( keyAction( key( 's', { ctrlKey: true } ), 50, false ) ).toEqual(
			{ type: 'save' }
		);
	} );
} );
