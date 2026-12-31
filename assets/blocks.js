( function ( registry, settings, element, entities ) {
	const data = settings.getPaymentMethodData( 'paymish', {} );
	const title = entities.decodeEntities( data.title || 'Paymish' );
	const Description = () => entities.decodeEntities( data.description || '' );

	registry.registerPaymentMethod( {
		name: 'paymish',
		label: element.createElement( 'span', null, title ),
		ariaLabel: title,
		content: element.createElement( Description ),
		edit: element.createElement( Description ),
		canMakePayment: () => true,
		placeOrderButtonLabel: data.button,
		supports: { features: data.supports || [ 'products' ] },
	} );
} )( window.wc.wcBlocksRegistry, window.wc.wcSettings, window.wp.element, window.wp.htmlEntities );
