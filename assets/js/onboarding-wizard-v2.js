// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview NV oOS Onboarding Wizard V2.
 *
 * Six-step flow: Site Brief, recommendation, connection, review and consent,
 * verification, and first win.
 *
 * @package WP_MCP_AI
 * @since   1.2.34
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */
(function ( $ ) {
	'use strict';

	const cfg = window.wpMcpAiOnboardingV2;
	if ( ! cfg ) {
		return;
	}

	const $root = $( '.wp-mcp-ai-wizard-v2' );
	if ( ! $root.length ) {
		return;
	}

	let pollTimer = null;
	let nextUrl = '';

	/**
	 * Send an onboarding AJAX request.
	 *
	 * @param {string} action Action name without the wp_ajax_ prefix.
	 * @param {Object} data   Additional data.
	 * @returns {jqXHR}
	 */
	function post( action, data ) {
		return $.post(
			cfg.ajaxUrl,
			$.extend(
				{
					action: action,
					nonce: cfg.nonce,
				},
				data || {}
			)
		);
	}

	/**
	 * Set a status message inside a container.
	 *
	 * @param {jQuery} $container Container.
	 * @param {string} message    Message.
	 * @param {string} type       error|success|''.
	 */
	function setStatus( $container, message, type ) {
		const $status = $container.find( '[data-role="status"]' ).first();
		if ( ! $status.length ) {
			return;
		}

		$status
			.text( message || '' )
			.removeClass( 'is-error is-success' )
			.addClass( type ? 'is-' + type : '' );
	}

	/**
	 * Extract a human error message from an AJAX response.
	 *
	 * @param {Object} response Response.
	 * @returns {string}
	 */
	function errorMessage( response ) {
		if ( response && response.data && response.data.message ) {
			return response.data.message;
		}
		return cfg.i18n.failed;
	}

	/**
	 * Disable or enable a button.
	 *
	 * @param {jQuery} $button Button.
	 * @param {boolean} disabled Whether to disable.
	 */
	function setBusy( $button, disabled ) {
		$button.prop( 'disabled', disabled );
	}

	// -------------------------------------------------------------------------
	// Step 1: Site Brief
	// -------------------------------------------------------------------------

	$( '#wp-mcp-ai-v2-brief-form .wp-mcp-ai-v2-goal input' ).on( 'change', function () {
		const $checked = $( '#wp-mcp-ai-v2-brief-form .wp-mcp-ai-v2-goal input:checked' );
		if ( $checked.length > 2 ) {
			$( this ).prop( 'checked', false );
			setStatus( $( this ).closest( 'form' ), 'Choose at most two goals.', 'error' );
			return;
		}

		$( '#wp-mcp-ai-v2-brief-form .wp-mcp-ai-v2-goal' ).each( function () {
			$( this ).toggleClass( 'is-selected', $( this ).find( 'input' ).is( ':checked' ) );
		} );
	} );

	$( '#wp-mcp-ai-v2-brief-form' ).on( 'submit', function ( event ) {
		event.preventDefault();

		const $form = $( this );
		const $button = $form.find( 'button[type="submit"]' );
		const goals = $form.find( 'input[name="goals[]"]:checked' ).map( function () {
			return this.value;
		} ).get();

		setBusy( $button, true );
		setStatus( $form, cfg.i18n.analyzing );

		post( 'wp_mcp_ai_onboarding_profile', {
			site_url: $form.find( 'input[name="site_url"]' ).val(),
			goals: goals,
			description: $form.find( 'textarea[name="description"]' ).val(),
			brand_voice: $form.find( 'select[name="brand_voice"]' ).val(),
			external_consent: $form.find( 'input[name="external_consent"]' ).is( ':checked' ) ? 1 : 0,
		} )
			.done( function ( response ) {
				if ( response && response.success && response.data.next_url ) {
					window.location.href = response.data.next_url;
					return;
				}
				setStatus( $form, errorMessage( response ), 'error' );
			} )
			.fail( function () {
				setStatus( $form, cfg.i18n.failed, 'error' );
			} )
			.always( function () {
				setBusy( $button, false );
			} );
	} );

	// -------------------------------------------------------------------------
	// Step 2: Recommendation
	// -------------------------------------------------------------------------

	$( '#wp-mcp-ai-v2-blueprint-form input[name="blueprint"]' ).on( 'change', function () {
		$( '#wp-mcp-ai-v2-blueprint-form .wp-mcp-ai-v2-blueprint' ).each( function () {
			$( this ).toggleClass( 'is-selected', $( this ).find( 'input[name="blueprint"]' ).is( ':checked' ) );
		} );
	} );

	$( '#wp-mcp-ai-v2-blueprint-form' ).on( 'submit', function ( event ) {
		event.preventDefault();

		const $form = $( this );
		const $button = $form.find( 'button[type="submit"]' );
		const presets = $form.find( 'input[name="presets[]"]:checked' ).map( function () {
			return this.value;
		} ).get();

		setBusy( $button, true );
		setStatus( $form, cfg.i18n.saving );

		post( 'wp_mcp_ai_onboarding_select_blueprint', {
			blueprint: $form.find( 'input[name="blueprint"]:checked' ).val(),
			presets: presets,
		} )
			.done( function ( response ) {
				if ( response && response.success && response.data.next_url ) {
					window.location.href = response.data.next_url;
					return;
				}
				setStatus( $form, errorMessage( response ), 'error' );
			} )
			.fail( function () {
				setStatus( $form, cfg.i18n.failed, 'error' );
			} )
			.always( function () {
				setBusy( $button, false );
			} );
	} );

	// -------------------------------------------------------------------------
	// Step 3: Connection
	// -------------------------------------------------------------------------

	const $connectionStep = $( '.wp-mcp-ai-v2-step' ).has( '.wp-mcp-ai-v2-connection-grid' );

	$( 'input[name="connection_mode"]' ).on( 'change', function () {
		const value = $( this ).val();
		$( '[data-mode-card]' ).each( function () {
			$( this ).toggleClass( 'is-selected', $( this ).data( 'mode-card' ) === value );
		} );
		$( this ).closest( '.wp-mcp-ai-v2-choice-card' ).addClass( 'is-selected' );
	} );

	/**
	 * Show the fields for the selected provider.
	 */
	function updateProviderFields() {
		const provider = $( '#wp-mcp-ai-v2-provider' ).val();
		const isLocal = provider === 'ollama' || provider === 'lm_studio';
		const isCloudflare = provider === 'cloudflare';

		$( '[data-role="endpoint-field"]' ).toggle( isLocal );
		$( '[data-role="account-field"]' ).toggle( isCloudflare );
		$( '[data-role="key-field"]' ).toggle( ! isLocal || provider === 'lm_studio' );

		if ( provider === 'ollama' ) {
			$( '#wp-mcp-ai-v2-provider-endpoint' ).val( cfg.ollamaUrl || 'http://localhost:11434' );
		} else if ( provider === 'lm_studio' ) {
			$( '#wp-mcp-ai-v2-provider-endpoint' ).val( cfg.lmStudioUrl || 'http://localhost:1234' );
		}
	}

	$( '#wp-mcp-ai-v2-provider' ).on( 'change', updateProviderFields );
	updateProviderFields();

	/**
	 * Render a capability list.
	 *
	 * @param {Object} capabilities Capability map.
	 * @param {string} message      Message.
	 */
	function renderCapabilities( capabilities, message ) {
		const $target = $( '[data-role="capabilities"]' );
		const labels = {
			chat: 'Chat',
			tool_calling: 'Tool calling',
			embeddings: 'Embeddings',
			vision: 'Vision',
			image_generation: 'Image generation',
			speech: 'Speech',
		};

		$target.empty();

		Object.keys( labels ).forEach( function ( key ) {
			if ( ! Object.prototype.hasOwnProperty.call( capabilities || {}, key ) ) {
				return;
			}

			const value = capabilities[ key ];
			let state = 'is-warn';
			let icon = '?';
			if ( value === true ) {
				state = 'is-ok';
				icon = '✓';
			} else if ( value === false ) {
				state = 'is-fail';
				icon = '✗';
			}

			$target.append(
				$( '<span class="wp-mcp-ai-v2-capability"></span>' )
					.addClass( state )
					.text( icon + ' ' + labels[ key ] )
			);
		} );

		if ( message ) {
			$target.append( $( '<p class="description"></p>' ).text( message ) );
		}
	}

	/**
	 * Enable the connection continue action.
	 *
	 * @param {string} url Next step URL.
	 */
	function enableConnectionContinue( url ) {
		nextUrl = url || '';
		const $button = $( '.wp-mcp-ai-v2-connection-continue' );
		$button.prop( 'disabled', ! nextUrl );
	}

	$( '.wp-mcp-ai-v2-cloud-start' ).on( 'click', function () {
		const $button = $( this );
		const tier = $( '#wp-mcp-ai-v2-cloud-tier' ).val();

		setBusy( $button, true );
		setStatus( $connectionStep, cfg.i18n.connecting );

		post( 'wp_mcp_ai_onboarding_cloud_start', { tier: tier } )
			.done( function ( response ) {
				if ( ! response || ! response.success ) {
					setStatus( $connectionStep, errorMessage( response ), 'error' );
					return;
				}

				const data = response.data;
				$( '[data-role="device-panel"]' ).prop( 'hidden', false );
				$( '[data-role="device-code"]' ).text( data.user_code );
				$( '[data-role="device-link"]' ).attr( 'href', data.verification_uri );
				$( '[data-role="device-status"]' ).text( cfg.i18n.pending );
				setStatus( $connectionStep, cfg.i18n.pending );

				const interval = Math.max( 3, parseInt( data.interval, 10 ) || 5 ) * 1000;

				const poll = function () {
					post( 'wp_mcp_ai_onboarding_cloud_poll', { poll_id: data.poll_id } )
						.done( function ( result ) {
							if ( ! result || ! result.success ) {
								$( '[data-role="device-status"]' ).text( errorMessage( result ) );
								setStatus( $connectionStep, errorMessage( result ), 'error' );
								return;
							}

							if ( result.data.status === 'pending' ) {
								pollTimer = window.setTimeout( poll, interval );
								return;
							}

							$( '[data-role="device-status"]' ).text( cfg.i18n.connected );
							setStatus( $connectionStep, cfg.i18n.connected, 'success' );
							enableConnectionContinue( result.data.next_url );
						} )
						.fail( function () {
							setStatus( $connectionStep, cfg.i18n.failed, 'error' );
						} );
				};

				if ( pollTimer ) {
					window.clearTimeout( pollTimer );
				}
				pollTimer = window.setTimeout( poll, interval );
			} )
			.fail( function () {
				setStatus( $connectionStep, cfg.i18n.failed, 'error' );
			} )
			.always( function () {
				setBusy( $button, false );
			} );
	} );

	$( '.wp-mcp-ai-v2-cloud-key-connect' ).on( 'click', function () {
		const $button = $( this );
		const key = $( '#wp-mcp-ai-v2-cloud-key' ).val();

		if ( ! key ) {
			setStatus( $connectionStep, cfg.i18n.noKey, 'error' );
			return;
		}

		setBusy( $button, true );
		setStatus( $connectionStep, cfg.i18n.connecting );

		post( 'wp_mcp_ai_onboarding_cloud_key', { key: key } )
			.done( function ( response ) {
				if ( ! response || ! response.success ) {
					setStatus( $connectionStep, errorMessage( response ), 'error' );
					return;
				}

				setStatus( $connectionStep, cfg.i18n.connected, 'success' );
				enableConnectionContinue( response.data.next_url );
			} )
			.fail( function () {
				setStatus( $connectionStep, cfg.i18n.failed, 'error' );
			} )
			.always( function () {
				setBusy( $button, false );
			} );
	} );

	$( '.wp-mcp-ai-v2-probe' ).on( 'click', function () {
		const $button = $( this );
		const provider = $( '#wp-mcp-ai-v2-provider' ).val();
		const key = $( '#wp-mcp-ai-v2-provider-key' ).val();
		const endpoint = $( '#wp-mcp-ai-v2-provider-endpoint' ).val();
		const account = $( '#wp-mcp-ai-v2-cloudflare-account' ).val();
		const isLocal = provider === 'ollama' || provider === 'lm_studio';
		const extra = {};

		if ( ! isLocal && ! key ) {
			setStatus( $connectionStep, cfg.i18n.noKey, 'error' );
			return;
		}

		if ( provider === 'ollama' ) {
			extra.ollama_url = endpoint;
		} else if ( provider === 'lm_studio' ) {
			extra.lm_studio_url = endpoint;
		} else if ( provider === 'cloudflare' ) {
			extra.cloudflare_account_id = account;
		}

		setBusy( $button, true );
		setStatus( $connectionStep, cfg.i18n.connecting );

		$.post( cfg.ajaxUrl, {
			action: 'wp_mcp_ai_wizard_save_step',
			step: 2,
			provider: provider,
			api_key: key,
			nonce: cfg.saveNonce,
			extra: extra,
		} ).always( function () {
			post( 'wp_mcp_ai_onboarding_probe', { provider: provider } )
				.done( function ( response ) {
					if ( ! response || ! response.success ) {
						setStatus( $connectionStep, errorMessage( response ), 'error' );
						return;
					}

					const result = response.data;
					renderCapabilities( result.capabilities, result.message );

					if ( result.status === 'failed' ) {
						setStatus( $connectionStep, result.message || cfg.i18n.failed, 'error' );
						return;
					}

					setStatus( $connectionStep, cfg.i18n.connected, 'success' );
					enableConnectionContinue( result.next_url );
				} )
				.fail( function () {
					setStatus( $connectionStep, cfg.i18n.failed, 'error' );
				} )
				.always( function () {
					setBusy( $button, false );
				} );
		} );
	} );

	$( '.wp-mcp-ai-v2-connection-continue' ).on( 'click', function () {
		if ( nextUrl ) {
			window.location.href = nextUrl;
		}
	} );

	// -------------------------------------------------------------------------
	// Step 4: Apply and consent
	// -------------------------------------------------------------------------

	$( '#wp-mcp-ai-v2-apply-form' ).on( 'submit', function ( event ) {
		event.preventDefault();

		const $form = $( this );
		const $button = $form.find( 'button[type="submit"]' );
		const cap = parseFloat( $form.find( 'input[name="cap_monthly"]' ).val() );

		if ( ! $form.find( 'input[name="consent"]' ).is( ':checked' ) ) {
			setStatus( $form, 'Accept the estimated cost to continue.', 'error' );
			return;
		}

		if ( ! cap || cap <= 0 ) {
			setStatus( $form, 'Set a monthly cap greater than zero.', 'error' );
			return;
		}

		setBusy( $button, true );
		setStatus( $form, cfg.i18n.saving );

		post( 'wp_mcp_ai_onboarding_apply', {
			cap_monthly: cap,
			consent: 1,
			provider: $form.find( 'input[name="provider"]' ).val(),
			mode: $form.find( 'input[name="mode"]' ).val(),
		} )
			.done( function ( response ) {
				if ( response && response.success && response.data.next_url ) {
					window.location.href = response.data.next_url;
					return;
				}
				setStatus( $form, errorMessage( response ), 'error' );
			} )
			.fail( function () {
				setStatus( $form, cfg.i18n.failed, 'error' );
			} )
			.always( function () {
				setBusy( $button, false );
			} );
	} );

	// -------------------------------------------------------------------------
	// Step 5: Verify
	// -------------------------------------------------------------------------

	const $verifyStep = $( '.wp-mcp-ai-v2-step' ).has( '.wp-mcp-ai-v2-verify-list' );

	/**
	 * Update a pillar row.
	 *
	 * @param {string} pillar Pillar slug.
	 * @param {Object} data   Pillar result.
	 */
	function updatePillar( pillar, data ) {
		const $row = $( '.wp-mcp-ai-v2-pillar[data-pillar="' + pillar + '"]' );
		const status = data && data.status ? data.status : 'warning';
		const message = data && data.message ? data.message : '';

		$row.attr( 'data-status', status );
		$row.find( '[data-role="pillar-status"]' ).text( status );
		$row.find( '[data-role="pillar-message"]' ).text( message || cfg.i18n.checking );

		const $icon = $row.find( '.wp-mcp-ai-v2-pillar-icon' );
		$icon.removeClass( 'dashicons-yes-alt dashicons-warning dashicons-marker dashicons-update' );
		if ( status === 'verified' ) {
			$icon.addClass( 'dashicons-yes-alt' );
		} else if ( status === 'failed' ) {
			$icon.addClass( 'dashicons-warning' );
		} else if ( status === 'checking' ) {
			$icon.addClass( 'dashicons-update' );
		} else {
			$icon.addClass( 'dashicons-marker' );
		}
	}

	/**
	 * Show or hide the continue action based on blocking pillars.
	 *
	 * @param {string[]} blocking Blocking pillar slugs.
	 */
	function updateContinue( blocking ) {
		const overridden = $( '#wp-mcp-ai-v2-override' ).is( ':checked' );
		const $continue = $( '.wp-mcp-ai-v2-continue-launch' );

		if ( ( ! blocking || ! blocking.length ) || overridden ) {
			$continue.show();
		} else {
			$continue.hide();
			setStatus( $verifyStep, cfg.i18n.overrideNeeded, 'error' );
		}
	}

	$( '#wp-mcp-ai-v2-override' ).on( 'change', function () {
		if ( $( this ).is( ':checked' ) ) {
			$( '.wp-mcp-ai-v2-continue-launch' ).show();
		}
	} );

	/**
	 * Run all pillar checks sequentially.
	 */
	function runChecks() {
		const pillars = Object.keys( cfg.pillars || {} );
		const $button = $( '.wp-mcp-ai-v2-run-checks' );
		let index = 0;
		let blocking = [];

		if ( ! pillars.length ) {
			return;
		}

		setBusy( $button, true );
		setStatus( $verifyStep, cfg.i18n.checking );

		const next = function () {
			if ( index >= pillars.length ) {
				updateContinue( blocking );
				if ( ! blocking.length ) {
					setStatus( $verifyStep, 'All critical checks passed.', 'success' );
				}
				setBusy( $button, false );
				return;
			}

			const pillar = pillars[ index++ ];
			updatePillar( pillar, { status: 'checking', message: cfg.i18n.checking } );

			post( 'wp_mcp_ai_onboarding_verify', { pillar: pillar } )
				.done( function ( response ) {
					if ( response && response.success ) {
						const result = response.data.results.pillars[ pillar ];
						updatePillar( pillar, result );
						if ( response.data.blocking ) {
							blocking = response.data.blocking;
						}
					} else {
						updatePillar( pillar, { status: 'failed', message: errorMessage( response ) } );
					}
				} )
				.fail( function () {
					updatePillar( pillar, { status: 'failed', message: cfg.i18n.failed } );
				} )
				.always( next );
		};

		next();
	}

	$( '.wp-mcp-ai-v2-run-checks' ).on( 'click', runChecks );

	// Run once automatically when the verification step opens.
	if ( $verifyStep.length ) {
		window.setTimeout( runChecks, 350 );
	}

	// -------------------------------------------------------------------------
	// Step 6: Launch
	// -------------------------------------------------------------------------

	$( '.wp-mcp-ai-v2-first-win-complete' ).on( 'click', function () {
		const $button = $( this );
		const $step = $button.closest( '.wp-mcp-ai-v2-step' );

		setBusy( $button, true );
		setStatus( $step, cfg.i18n.saving );

		post( 'wp_mcp_ai_onboarding_first_win', {} )
			.done( function ( response ) {
				if ( response && response.success ) {
					setStatus( $step, response.data.message || cfg.i18n.connected, 'success' );
				} else {
					setStatus( $step, errorMessage( response ), 'error' );
				}
			} )
			.fail( function () {
				setStatus( $step, cfg.i18n.failed, 'error' );
			} )
			.always( function () {
				setBusy( $button, false );
			} );
	} );

	// -------------------------------------------------------------------------
	// Start over
	// -------------------------------------------------------------------------

	$( '.wp-mcp-ai-v2-start-over' ).on( 'click', function () {
		if ( ! window.confirm( cfg.i18n.confirmStartOver ) ) {
			return;
		}

		const $button = $( this );
		setBusy( $button, true );

		post( 'wp_mcp_ai_onboarding_rollback', {} )
			.done( function ( response ) {
				if ( response && response.success && response.data.next_url ) {
					window.location.href = response.data.next_url;
				}
			} )
			.always( function () {
				setBusy( $button, false );
			} );
	} );
}( jQuery ));
