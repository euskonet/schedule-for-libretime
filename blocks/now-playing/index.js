( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var SSR = wp.serverSideRender;

	wp.blocks.registerBlockType( 'sflt/now-playing', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = function ( key ) {
				return function ( v ) {
					var o = {};
					o[ key ] = v;
					props.setAttributes( o );
				};
			};
			var blockProps = be.useBlockProps();
			if ( a.design === 'pill' ) {
				// The pill itself carries the colours (server render); keep the editor's outer wrapper clear,
				// or it would paint a full-width rectangle behind the pill.
				blockProps = Object.assign( {}, blockProps, {
					className: ( blockProps.className || '' ).replace( /\bhas-[\w-]*(background|text)[\w-]*\b/g, '' ),
					style: Object.assign( {}, blockProps.style, { background: undefined, backgroundColor: undefined, color: undefined } ),
				} );
			}
			return el(
				'div',
				blockProps,
				be.JustifyContentControl &&
					el(
						be.BlockControls,
						{ group: 'block' },
						el( be.JustifyContentControl, {
							allowedControls: [ 'left', 'center', 'right' ],
							value: a.justify,
							onChange: function ( v ) {
								props.setAttributes( { justify: v || 'left' } );
							},
						} )
					),
				el(
					be.InspectorControls,
					null,
					el(
						c.PanelBody,
						{ title: __( 'On air', 'schedule-for-libretime' ) },
						el( c.SelectControl, {
							label: __( 'Design', 'schedule-for-libretime' ),
							value: a.design,
							options: [
								{ label: __( 'Standard', 'schedule-for-libretime' ), value: 'standard' },
								{ label: __( 'Pill', 'schedule-for-libretime' ), value: 'pill' },
							],
							help: a.design === 'pill' ? __( 'Set the pill colours in the block’s Styles tab (background and text).', 'schedule-for-libretime' ) : '',
							onChange: set( 'design' ),
						} ),
						a.design === 'pill' &&
							el( c.SelectControl, {
								label: __( 'Shape', 'schedule-for-libretime' ),
								value: a.shape,
								options: [
									{ label: __( 'Rounded corners', 'schedule-for-libretime' ), value: 'rounded' },
									{ label: __( 'Capsule', 'schedule-for-libretime' ), value: 'capsule' },
								],
								onChange: set( 'shape' ),
							} ),
						el( c.TextControl, {
							label: __( 'Label', 'schedule-for-libretime' ),
							help: __( 'Leave empty to use the text set in Settings → LibreTime Schedule.', 'schedule-for-libretime' ),
							value: a.label,
							onChange: set( 'label' ),
						} ),
						el( c.ToggleControl, { label: __( 'Show current track', 'schedule-for-libretime' ), checked: a.showTrack, onChange: set( 'showTrack' ) } ),
						el( c.ToggleControl, { label: __( 'Show next show', 'schedule-for-libretime' ), checked: a.showNext, onChange: set( 'showNext' ) } ),
						el( c.ToggleControl, { label: __( 'Show image', 'schedule-for-libretime' ), checked: a.showImage, onChange: set( 'showImage' ) } ),
						el( c.ToggleControl, { label: __( 'Show play button', 'schedule-for-libretime' ), checked: a.showPlayer, onChange: set( 'showPlayer' ) } ),
						el( c.RangeControl, {
							label: __( 'Refresh every (seconds, 0 = never)', 'schedule-for-libretime' ),
							value: a.refresh,
							min: 0,
							max: 600,
							step: 15,
							onChange: set( 'refresh' ),
						} )
					)
				),
				el( c.Disabled, null, el( SSR, { block: 'sflt/now-playing', attributes: a } ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
