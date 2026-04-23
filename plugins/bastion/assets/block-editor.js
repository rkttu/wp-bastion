( function( wp ) {
	var registerPlugin = wp.plugins.registerPlugin;
	var PluginDocumentSettingPanel = wp.editor.PluginDocumentSettingPanel || wp.editPost.PluginDocumentSettingPanel;
	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useSelect = wp.data.useSelect;
	var useDispatch = wp.data.useDispatch;
	var CheckboxControl = wp.components.CheckboxControl;
	var __ = wp.i18n.__;

	/**
	 * Bastion External Visibility Panel
	 */
	function BastionExternalPanel() {
		var meta = useSelect( function( select ) {
			return select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
		}, [] );
		var editPost = useDispatch( 'core/editor' ).editPost;

		var isExternal = meta._bastion_external_public === '1';

		return el(
			PluginDocumentSettingPanel,
			{
				name: 'bastion-external-visibility',
				title: __( 'Bastion External Visibility', 'bastion' ),
				className: 'bastion-external-panel',
			},
			el( CheckboxControl, {
				label: __( 'Publish externally (bypass all IP restrictions)', 'bastion' ),
				help: __( 'When checked, this post is visible to all visitors regardless of IP address.', 'bastion' ),
				checked: isExternal,
				onChange: function( checked ) {
					editPost( {
						meta: { _bastion_external_public: checked ? '1' : '' },
					} );
				},
			} )
		);
	}

	/**
	 * Bastion Zone Assignment Panel
	 */
	function BastionZonePanel() {
		var zones = ( window.bastionData && window.bastionData.zones ) || [];
		var postType = useSelect( function( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		var taxonomyTerms = useSelect( function( select ) {
			return select( 'core/editor' ).getEditedPostAttribute( 'bastion_zone' ) || [];
		}, [] );

		var editPost = useDispatch( 'core/editor' ).editPost;

		if ( zones.length === 0 ) {
			return el(
				PluginDocumentSettingPanel,
				{
					name: 'bastion-zones',
					title: __( 'Bastion Zones', 'bastion' ),
					className: 'bastion-zones-panel',
				},
				el( 'p', { className: 'description' }, __( 'No zones defined. All posts will be blocked for external visitors.', 'bastion' ) )
			);
		}

		return el(
			PluginDocumentSettingPanel,
			{
				name: 'bastion-zones',
				title: __( 'Bastion Zones', 'bastion' ),
				className: 'bastion-zones-panel',
			},
			el( 'p', { className: 'description' },
				__( 'Select zones to restrict access. Leave empty to allow all zones.', 'bastion' )
			),
			zones.map( function( zone ) {
				var isChecked = taxonomyTerms.indexOf( zone.slug ) !== -1;
				return el( CheckboxControl, {
					key: zone.slug,
					label: zone.name,
					checked: isChecked,
					onChange: function( checked ) {
						var newTerms;
						if ( checked ) {
							newTerms = taxonomyTerms.concat( [ zone.slug ] );
						} else {
							newTerms = taxonomyTerms.filter( function( s ) { return s !== zone.slug; } );
						}
						editPost( { bastion_zone: newTerms } );
					},
				} );
			} )
		);
	}

	/**
	 * Combined Panel Component
	 */
	function BastionPanel() {
		var postType = useSelect( function( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		var supportedTypes = ( window.bastionData && window.bastionData.postTypes ) || [ 'post', 'page' ];
		if ( supportedTypes.indexOf( postType ) === -1 ) {
			return null;
		}

		return el(
			wp.element.Fragment,
			null,
			el( BastionExternalPanel ),
			el( BastionZonePanel )
		);
	}

	registerPlugin( 'bastion', {
		render: BastionPanel,
		icon: 'shield',
	} );
} )( window.wp );
