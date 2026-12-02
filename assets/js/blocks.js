/**
 * Registers Alad with the WooCommerce Cart & Checkout blocks.
 * Plain ES5 against the globals WordPress provides, so no build step is needed.
 */
( function () {
	'use strict';

	var el = window.wp.element.createElement;
	var __ = window.wp.i18n.__;
	var decode = window.wp.htmlEntities.decodeEntities;
	var registerPaymentMethod = window.wc.wcBlocksRegistry.registerPaymentMethod;
	var settings = window.wc.wcSettings.getSetting( 'alad_data', {} );

	var title = decode( settings.title || '' ) || __( 'Alad', 'alad-woocommerce' );

	var Content = function () {
		return el( 'p', null, decode( settings.description || '' ) );
	};

	var Label = function ( props ) {
		var PaymentMethodLabel = props.components.PaymentMethodLabel;
		return el(
			'span',
			{ style: { display: 'inline-flex', alignItems: 'center', gap: '8px' } },
			settings.icon ? el( 'img', { src: settings.icon, alt: '', width: 24, height: 24 } ) : null,
			el( PaymentMethodLabel, { text: title } )
		);
	};

	registerPaymentMethod( {
		name: 'alad',
		label: el( Label, null ),
		content: el( Content, null ),
		edit: el( Content, null ),
		canMakePayment: function () {
			return true;
		},
		ariaLabel: title,
		placeOrderButtonLabel: __( 'Continue to Alad', 'alad-woocommerce' ),
		supports: { features: settings.supports || [ 'products' ] },
	} );
} )();
