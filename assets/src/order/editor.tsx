/**
 * The block editor side of the guest order block (ADR-0031): a placeholder, the order shows only from a link.
 */
import { useBlockProps } from '@wordpress/block-editor';
import { registerBlockType, type BlockConfiguration } from '@wordpress/blocks';
import { Placeholder } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import metadata from '../../../blocks/order/block.json';

function Edit() {
	return (
		<div { ...useBlockProps() }>
			<Placeholder
				icon="tickets-alt"
				label={ __( 'Order', 'skaut-dance-events' ) }
				instructions={ __(
					'Customers see their order here when they open the link from their order email. Choose this page as the order page in the plugin settings.',
					'skaut-dance-events'
				) }
			/>
		</div>
	);
}

registerBlockType( metadata.name, {
	...metadata,
	edit: Edit,
	save: () => null,
} as unknown as BlockConfiguration );
