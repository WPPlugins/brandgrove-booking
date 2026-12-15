// BrandGrove Booking block editor UI. No build step: uses the wp.* globals WordPress loads.
// The block is server-rendered (see includes/functions.php), so the saved post only keeps attributes.
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var Placeholder = wp.components.Placeholder;
	wp.blocks.registerBlockType( 'brandgrove/booking', {
		edit: function ( props ) {
			var key = props.attributes.key || '';
			var valid = key === '' || /^bgpk_[a-z0-9]{24}$/.test( key );
			return el( 'div', useBlockProps(),
				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Booking settings', 'brandgrove-booking' ) },
						el( TextControl, {
							label: __( 'Embed key (optional)', 'brandgrove-booking' ),
							help: valid ? __( 'Leave empty to use your connected BrandGrove business.', 'brandgrove-booking' ) : __( 'Embed keys start with bgpk_ followed by 24 letters or numbers.', 'brandgrove-booking' ),
							value: key,
							onChange: function ( v ) { props.setAttributes( { key: v.trim() } ); }
						} ),
						el( TextControl, {
							label: __( 'Starting height in pixels (optional)', 'brandgrove-booking' ),
							type: 'number',
							value: props.attributes.height || '',
							onChange: function ( v ) { props.setAttributes( { height: parseInt( v, 10 ) || 0 } ); }
						} )
					)
				),
				el( Placeholder, { icon: 'calendar-alt', label: __( 'BrandGrove Booking', 'brandgrove-booking' ), instructions: __( 'Visitors will see your booking form here on the published page.', 'brandgrove-booking' ) } )
			);
		},
		save: function () { return null; }
	} );
} )( window.wp );
