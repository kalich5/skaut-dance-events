/**
 * Keyboard shortcuts of the editor.
 */

export type KeyAction =
	| { type: 'move'; dx: number; dy: number }
	| { type: 'rotate'; by: number }
	| { type: 'delete' }
	| { type: 'duplicate' }
	| { type: 'undo' }
	| { type: 'redo' }
	| { type: 'save' }
	| { type: 'deselect' };

export interface KeyInput {
	key: string;
	ctrlKey: boolean;
	metaKey: boolean;
	shiftKey: boolean;
}

const ARROWS: Record< string, [ number, number ] > = {
	ArrowLeft: [ -1, 0 ],
	ArrowRight: [ 1, 0 ],
	ArrowUp: [ 0, -1 ],
	ArrowDown: [ 0, 1 ],
};

/**
 * The action of a key press. `onObject` says whether an object has focus, so
 * arrows and Delete never steal keys from text fields.
 *
 * @param input    The key event.
 * @param grid     The grid step.
 * @param onObject Whether the focus is on a canvas object.
 */
export function keyAction(
	input: KeyInput,
	grid: number,
	onObject: boolean
): KeyAction | null {
	const key = input.key.toLowerCase();

	if ( input.ctrlKey || input.metaKey ) {
		if ( key === 's' ) {
			return { type: 'save' };
		}

		if ( ! onObject ) {
			return null;
		}

		if ( key === 'z' ) {
			return { type: input.shiftKey ? 'redo' : 'undo' };
		}

		if ( key === 'y' ) {
			return { type: 'redo' };
		}

		return key === 'd' ? { type: 'duplicate' } : null;
	}

	if ( ! onObject ) {
		return null;
	}

	const arrow = ARROWS[ input.key ];

	if ( arrow ) {
		const step = input.shiftKey ? 1 : Math.max( grid, 1 );

		return { type: 'move', dx: arrow[ 0 ] * step, dy: arrow[ 1 ] * step };
	}

	if ( input.key === 'Delete' || input.key === 'Backspace' ) {
		return { type: 'delete' };
	}

	if ( key === 'r' ) {
		return { type: 'rotate', by: input.shiftKey ? -15 : 15 };
	}

	return input.key === 'Escape' ? { type: 'deselect' } : null;
}
