// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview NV oOS Sync — JetFormBuilder action editor.
 *
 * Registers the `nvoos_sync` action panel: a fixed-key field map plus the two
 * sink toggles. Uses a single registration path that prefers the modern
 * window.jfb.actions API and falls back to window.JetFBActions — never both.
 *
 * @package WP_MCP_AI_Pro
 * @since   2.4.0
 */
( function registerNvoosSyncAction( wp, JetFBActions, actionData, jfb ) {
	if ( ! wp ) {
		return;
	}

	const hasModernAction =
		jfb && jfb.actions && typeof jfb.actions.registerAction === 'function';
	const hasLegacyAction =
		JetFBActions && typeof JetFBActions.addAction === 'function';

	if ( ! hasModernAction && ! hasLegacyAction ) {
		return;
	}

	const legacyAddAction = hasLegacyAction
		? JetFBActions.addAction.bind( JetFBActions )
		: function () {};

	const { Fragment, createElement } = wp.element;
	const { __ } = wp.i18n;
	const { SelectControl, ToggleControl, Notice } = wp.components;

	const registerAction = function ( type, component, config ) {
		if ( hasModernAction ) {
			jfb.actions.registerAction(
				Object.assign( {}, config, { type: type, edit: component } )
			);
			return;
		}
		legacyAddAction( type, component, config );
	};

	const useFields = jfb && jfb.blocksToActions && jfb.blocksToActions.useFields;

	function NvoosSyncEdit( props ) {
		const settings = props.settings || {};
		const onChangeSetting = props.onChangeSetting;
		const fieldMap = settings.fields_map || {};
		const definitions = ( actionData && actionData.field_map ) || [];

		// Hook — must be called during render, not at module scope.
		const fieldOptions = useFields
			? useFields( {
					withInner: false,
					placeholder: __( '— Not mapped —', 'mcp-ai-wpoos-pro' ),
			  } )
			: [];

		const updateField = function ( key, value ) {
			const next = Object.assign( {}, fieldMap );
			next[ key ] = value;
			onChangeSetting( 'fields_map', next );
		};

		const rows = definitions.map( function ( definition ) {
			return createElement( SelectControl, {
				key: definition.key,
				label: definition.required
					? definition.label + ' *'
					: definition.label,
				value: fieldMap[ definition.key ] || '',
				options: fieldOptions,
				onChange: function ( value ) {
					updateField( definition.key, value );
				},
			} );
		} );

		return createElement(
			Fragment,
			null,
			createElement(
				Notice,
				{ status: 'info', isDismissible: false },
				__(
					'Runs in addition to the form’s own actions. Bookings and enquiries still complete if NV oOS is unavailable.',
					'mcp-ai-wpoos-pro'
				)
			),
			rows,
			createElement( ToggleControl, {
				label: __( 'Create a CRM lead', 'mcp-ai-wpoos-pro' ),
				help: __(
					'Mirrors the submission into the CRM inbound pipeline. Requires the CRM Toolkit.',
					'mcp-ai-wpoos-pro'
				),
				checked: settings.create_lead !== false,
				onChange: function ( value ) {
					onChangeSetting( 'create_lead', value );
				},
			} ),
			createElement( ToggleControl, {
				label: __( 'Fire the NV oOS submission hook', 'mcp-ai-wpoos-pro' ),
				help: __(
					'Notifies other NV oOS listeners (notifications, analytics, site MCP).',
					'mcp-ai-wpoos-pro'
				),
				checked: settings.fire_hook !== false,
				onChange: function ( value ) {
					onChangeSetting( 'fire_hook', value );
				},
			} )
		);
	}

	registerAction( 'nvoos_sync', NvoosSyncEdit, {
		category: 'communication',
		docHref:
			'https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/alpha-working/docs/project/proposals/184-crocoblock-suite-integration-plan.md',
	} );
} )(
	window.wp || false,
	window.JetFBActions || false,
	window.NVOOS_Sync_Data || {},
	window.jfb || {}
);
