/**
 * Block editor registration (no build step required).
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var Placeholder = wp.components.Placeholder;
	var ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( 'brainlessitc-request-product-quote-for-woocommerce/quote', {
		edit: function () {
			return el(
				'div',
				useBlockProps(),
				el(
					Placeholder,
					{
						icon: 'clipboard',
						label: __( 'Request a Quote', 'brainlessitc-request-product-quote-for-woocommerce' ),
						instructions: __( 'The customer’s quote list and the request form are displayed here on the storefront.', 'brainlessitc-request-product-quote-for-woocommerce' ),
					}
				)
			);
		},
		save: function () {
			return null;
		},
	} );

	wp.blocks.registerBlockType( 'brainlessitc-request-product-quote-for-woocommerce/quote-link', {
		edit: function ( props ) {
			var attributes = props.attributes;
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Settings', 'brainlessitc-request-product-quote-for-woocommerce' ) },
						el( TextControl, {
							label: __( 'Label', 'brainlessitc-request-product-quote-for-woocommerce' ),
							value: attributes.label,
							placeholder: __( 'Quote', 'brainlessitc-request-product-quote-for-woocommerce' ),
							onChange: function ( value ) {
								props.setAttributes( { label: value } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show item count', 'brainlessitc-request-product-quote-for-woocommerce' ),
							checked: !! attributes.showCount,
							onChange: function ( value ) {
								props.setAttributes( { showCount: value } );
							},
						} )
					)
				),
				el( ServerSideRender, {
					block: 'brainlessitc-request-product-quote-for-woocommerce/quote-link',
					attributes: attributes,
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
