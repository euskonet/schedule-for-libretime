( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var SSR = wp.serverSideRender;

	wp.blocks.registerBlockType( 'sflt/schedule', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = function ( key ) {
				return function ( v ) {
					var o = {};
					o[ key ] = v;
					props.setAttributes( o );
				};
			};
			return el(
				'div',
				be.useBlockProps(),
				el(
					be.InspectorControls,
					null,
					el(
						c.PanelBody,
						{ title: __( 'Schedule', 'schedule-for-libretime' ) },
						el( c.SelectControl, {
							label: __( 'Layout', 'schedule-for-libretime' ),
							value: a.layout,
							options: [
								{ label: __( 'List by day', 'schedule-for-libretime' ), value: 'list' },
								{ label: __( 'Week (columns)', 'schedule-for-libretime' ), value: 'week' },
								{ label: __( 'Next shows', 'schedule-for-libretime' ), value: 'upcoming' },
								{ label: __( 'Timetable (grid)', 'schedule-for-libretime' ), value: 'grid' },
							],
							onChange: set( 'layout' ),
						} ),
						el( c.TextControl, { label: __( 'Title', 'schedule-for-libretime' ), value: a.title, onChange: set( 'title' ) } ),
						a.layout === 'grid' &&
							el( c.ToggleControl, {
								label: __( 'Include next week', 'schedule-for-libretime' ),
								checked: a.weeks !== 1,
								onChange: function ( v ) {
									props.setAttributes( { weeks: v ? 2 : 1 } );
								},
							} ),
						a.layout !== 'upcoming' && a.layout !== 'grid' &&
							el( c.RangeControl, { label: __( 'Days', 'schedule-for-libretime' ), value: a.days, min: 1, max: 14, onChange: set( 'days' ) } ),
						a.layout !== 'grid' && el( c.RangeControl, {
							label: __( 'Maximum shows (0 = no limit)', 'schedule-for-libretime' ),
							value: a.limit,
							min: 0,
							max: 50,
							onChange: set( 'limit' ),
						} ),
						el( c.ToggleControl, { label: __( 'Show end time', 'schedule-for-libretime' ), checked: a.showEnd, onChange: set( 'showEnd' ) } ),
						el( c.ToggleControl, { label: __( 'Show descriptions', 'schedule-for-libretime' ), checked: a.showDescription, onChange: set( 'showDescription' ) } ),
						a.layout !== 'grid' && el( c.ToggleControl, { label: __( 'Show images', 'schedule-for-libretime' ), checked: a.showImages, onChange: set( 'showImages' ) } ),
						a.layout !== 'upcoming' &&
							el( c.ToggleControl, { label: __( 'Show days without shows', 'schedule-for-libretime' ), checked: a.showEmpty, onChange: set( 'showEmpty' ) } ),
						el( c.ToggleControl, { label: __( 'Link to the show website', 'schedule-for-libretime' ), checked: a.link, onChange: set( 'link' ) } )
					)
				),
				el( c.Disabled, null, el( SSR, { block: 'sflt/schedule', attributes: a } ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
