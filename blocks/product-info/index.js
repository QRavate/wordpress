/* Editor side of the "QRavate product information" block: a choice and a preview rendered by the server. No build step. */
( function ( blocks, element, blockEditor, components, serverSideRender, i18n ) {
	'use strict';
	var el = element.createElement;
	var __ = i18n.__;
	blocks.registerBlockType( 'qravate/product-info', {
		edit: function ( props ) {
			var blockProps = blockEditor.useBlockProps();
			return el(
				'div',
				blockProps,
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Display', 'qravate' ) },
						el( components.SelectControl, {
							label: __( 'Show', 'qravate' ),
							value: props.attributes.display,
							options: [
								{ label: __( 'Link to the e-label', 'qravate' ), value: 'elabel' },
								{ label: __( 'QR code and link to the e-label', 'qravate' ), value: 'qr_elabel' },
							],
							onChange: function ( value ) {
								props.setAttributes( { display: value } );
							},
						} )
					)
				),
				props.context.postId
					? el( serverSideRender, { block: 'qravate/product-info', attributes: props.attributes, urlQueryArgs: { post_id: props.context.postId } } )
					: el( 'p', null, __( 'QRavate: the e-label link and QR code of the product appear here.', 'qravate' ) )
			);
		},
	} );
}( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.serverSideRender, window.wp.i18n ) );
