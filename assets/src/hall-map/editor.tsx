/**
 * The block editor side of the hall map block (ADR-0020): choose the event, see the server-rendered output.
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	registerBlockType,
	type BlockConfiguration,
	type BlockEditProps,
} from '@wordpress/blocks';
import { PanelBody, Placeholder, SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

import metadata from '../../../blocks/hall-map/block.json';

type Attributes = {
	event: number;
};

declare global {
	interface Window {
		sdeHallMapEvents?: Array< { id: number; name: string } >;
	}
}

function EventSelect( {
	attributes,
	setAttributes,
}: BlockEditProps< Attributes > ) {
	return (
		<SelectControl
			__next40pxDefaultSize
			label={ __( 'Event', 'skaut-dance-events' ) }
			value={ String( attributes.event ) }
			options={ [
				{
					value: '0',
					label: __( '— Choose an event —', 'skaut-dance-events' ),
				},
				...( window.sdeHallMapEvents ?? [] ).map( ( event ) => ( {
					value: String( event.id ),
					label: event.name,
				} ) ),
			] }
			onChange={ ( value: string ) =>
				setAttributes( { event: Number( value ) } )
			}
		/>
	);
}

function Edit( props: BlockEditProps< Attributes > ) {
	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Event', 'skaut-dance-events' ) }>
					<EventSelect { ...props } />
				</PanelBody>
			</InspectorControls>
			{ props.attributes.event > 0 ? (
				<ServerSideRender
					block={ metadata.name }
					attributes={ props.attributes }
				/>
			) : (
				<Placeholder
					icon="layout"
					label={ __( 'Hall map', 'skaut-dance-events' ) }
					instructions={ __(
						'Choose the event whose hall is shown. The map is public from the opening of ticket sales.',
						'skaut-dance-events'
					) }
				>
					<EventSelect { ...props } />
				</Placeholder>
			) }
		</div>
	);
}

registerBlockType< Attributes >( metadata.name, {
	...metadata,
	edit: Edit,
	save: () => null,
} as unknown as BlockConfiguration< Attributes > );
