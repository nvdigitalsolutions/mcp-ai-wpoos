// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview NV oOS Reservation — JetFormBuilder action editor.
 *
 * Registers the `nvoos_reservation` action panel: a fixed-key field map for
 * the date/slot/party/guest fields. Uses a single registration path that
 * prefers the modern window.jfb.actions API and falls back to
 * window.JetFBActions — never both.
 *
 * @package WP_MCP_AI_Pro
 * @since   2.4.0
 */
( function registerNvoosReservationAction( wp, JetFBActions, actionData, jfb ) {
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
	const { SelectControl, Notice } = wp.components;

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

	function NvoosReservationEdit( props ) {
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
					'Creates the reservation through NV oOS. A sold-out slot or invalid details abort the submission so the guest sees the reason.',
					'mcp-ai-wpoos-pro'
				)
			),
			rows
		);
	}

	registerAction( 'nvoos_reservation', NvoosReservationEdit, {
		category: 'communication',
		docHref:
			'https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/alpha-working/docs/project/proposals/183-appointments-and-fnb-reservations-proposal.md',
	} );
} )(
	window.wp || false,
	window.JetFBActions || false,
	window.NVOOS_Reservation_Data || {},
	window.jfb || {}
);
