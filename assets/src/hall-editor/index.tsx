/**
 * Mounts the hall editor on the Edit Hall screen (ADR-0017). The server-rendered
 * preview inside the mount element stays when the editor cannot start.
 */
import { createRoot } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import Editor from './Editor';
import type { Layout } from './layout';

import './editor.scss';

function notice( root: HTMLElement, text: string ): void {
	const paragraph = document.createElement( 'p' );
	paragraph.className = 'description';
	paragraph.textContent = text;
	root.prepend( paragraph );
}

function mount(): void {
	const root = document.getElementById( 'sde-hall-editor' );

	if ( ! root ) {
		return;
	}

	if ( ! window.matchMedia( '(min-width: 782px)' ).matches ) {
		notice(
			root,
			__(
				'The hall editor needs a wider screen. The preview below shows the saved layout.',
				'skaut-dance-events'
			)
		);
		return;
	}

	let layout: Layout;

	try {
		layout = JSON.parse( root.dataset.layout ?? '' ) as Layout;
	} catch {
		notice(
			root,
			__( 'The hall editor could not start.', 'skaut-dance-events' )
		);
		return;
	}

	createRoot( root ).render(
		<Editor
			template={ Number( root.dataset.template ) }
			initialLayout={ layout }
			initialVersion={ Number( root.dataset.version ) }
		/>
	);
}

mount();
