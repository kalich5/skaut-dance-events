/**
 * Undo/redo: every edit commits a new layout; consecutive edits with the same
 * merge key (e.g. typing into one field) replace the last step instead.
 */
import type { Layout } from './layout';

export const HISTORY_LIMIT = 100;

export interface History {
	past: Layout[];
	present: Layout;
	future: Layout[];
	mergeKey: string | null;
}

export function createHistory( layout: Layout ): History {
	return { past: [], present: layout, future: [], mergeKey: null };
}

export function commit(
	history: History,
	layout: Layout,
	mergeKey: string | null = null
): History {
	if ( layout === history.present ) {
		return history;
	}

	if ( mergeKey !== null && mergeKey === history.mergeKey ) {
		return { ...history, present: layout, future: [] };
	}

	return {
		past: [ ...history.past, history.present ].slice( -HISTORY_LIMIT ),
		present: layout,
		future: [],
		mergeKey,
	};
}

export function undo( history: History ): History {
	const previous = history.past[ history.past.length - 1 ];

	if ( ! previous ) {
		return history;
	}

	return {
		past: history.past.slice( 0, -1 ),
		present: previous,
		future: [ history.present, ...history.future ],
		mergeKey: null,
	};
}

export function redo( history: History ): History {
	const [ next, ...future ] = history.future;

	if ( ! next ) {
		return history;
	}

	return {
		past: [ ...history.past, history.present ],
		present: next,
		future,
		mergeKey: null,
	};
}
