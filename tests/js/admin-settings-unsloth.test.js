// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Jest coverage for the Unsloth admin settings handlers in admin-settings.js.
 *
 * Verifies AJAX payloads, API-key redaction, error display and model selection.
 *
 * @package WP_MCP_AI
 */

const fs = require( 'fs' );
const path = require( 'path' );

describe( 'Admin settings Unsloth handlers', () => {
	let $;
	let ajaxMock;
	let ajaxRequests;

	class JQueryCollection {
		constructor( nodes ) {
			this.nodes = nodes || [];
			this.length = this.nodes.length;
			this.nodes.forEach( ( node, index ) => {
				this[ index ] = node;
			} );
		}

		each( callback ) {
			this.nodes.forEach( ( node, index ) => {
				callback.call( node, index, node );
			} );
			return this;
		}

		on( eventName, selectorOrHandler, maybeHandler ) {
			if ( typeof selectorOrHandler === 'string' ) {
				document.__delegatedHandlers = document.__delegatedHandlers || [];
				document.__delegatedHandlers.push( {
					selector: selectorOrHandler,
					event: eventName,
					handler: maybeHandler,
				} );
				return this;
			}
			this.nodes.forEach( ( node ) => {
				node.__handlers = node.__handlers || {};
				node.__handlers[ eventName ] = node.__handlers[ eventName ] || [];
				node.__handlers[ eventName ].push( selectorOrHandler );
			} );
			return this;
		}

		val( value ) {
			if ( value !== undefined ) {
				this.nodes.forEach( ( node ) => {
					node.value = value;
				} );
				return this;
			}
			return this.length ? this.nodes[ 0 ].value : undefined;
		}

		prop( name, value ) {
			if ( value === undefined ) {
				return this.length ? this.nodes[ 0 ][ name ] : undefined;
			}
			this.nodes.forEach( ( node ) => {
				node[ name ] = value;
			} );
			return this;
		}

		attr( name, value ) {
			if ( value !== undefined ) {
				this.nodes.forEach( ( node ) => {
					node.setAttribute( name, value );
				} );
				return this;
			}
			return this.length ? this.nodes[ 0 ].getAttribute( name ) : undefined;
		}

		data( name ) {
			if ( ! this.length ) {
				return undefined;
			}
			const value = this.nodes[ 0 ].getAttribute( 'data-' + name );
			return value === null ? undefined : value;
		}

		text( value ) {
			if ( value !== undefined ) {
				this.nodes.forEach( ( node ) => {
					node.textContent = value;
				} );
				return this;
			}
			return this.nodes.map( ( node ) => node.textContent ).join( '' );
		}

		html( value ) {
			if ( value !== undefined ) {
				this.nodes.forEach( ( node ) => {
					node.innerHTML = value;
				} );
				return this;
			}
			return this.length ? this.nodes[ 0 ].innerHTML : '';
		}

		empty() {
			this.nodes.forEach( ( node ) => {
				node.innerHTML = '';
			} );
			return this;
		}

		append( ...items ) {
			this.nodes.forEach( ( node ) => {
				items.forEach( ( item ) => {
					if ( item instanceof JQueryCollection ) {
						item.nodes.forEach( ( child ) => node.appendChild( child ) );
					} else if ( item && item.nodeType ) {
						node.appendChild( item );
					} else {
						node.insertAdjacentHTML( 'beforeend', String( item ) );
					}
				} );
			} );
			return this;
		}

		prepend( ...items ) {
			this.nodes.forEach( ( node ) => {
				items.forEach( ( item ) => {
					if ( item instanceof JQueryCollection ) {
						item.nodes.slice().reverse().forEach( ( child ) => node.insertBefore( child, node.firstChild ) );
					} else if ( item && item.nodeType ) {
						node.insertBefore( item, node.firstChild );
					} else {
						node.insertAdjacentHTML( 'afterbegin', String( item ) );
					}
				} );
			} );
			return this;
		}

		find( selector ) {
			const found = [];
			this.nodes.forEach( ( node ) => {
				if ( node.querySelectorAll ) {
					found.push( ...Array.from( node.querySelectorAll( selector ) ) );
				}
			} );
			return new JQueryCollection( found );
		}

		closest( selector ) {
			if ( ! this.length ) {
				return new JQueryCollection( [] );
			}
			const closest = this.nodes[ 0 ].closest( selector );
			return new JQueryCollection( closest ? [ closest ] : [] );
		}

		filter( selector ) {
			if ( typeof selector === 'function' ) {
				return new JQueryCollection( this.nodes.filter( ( node, index ) => selector.call( node, node, index ) ) );
			}
			return new JQueryCollection( this.nodes.filter( ( node ) => node.matches( selector ) ) );
		}

		hasClass( className ) {
			return this.nodes.some( ( node ) => node.classList.contains( className ) );
		}

		addClass( className ) {
			this.nodes.forEach( ( node ) => node.classList.add( className ) );
			return this;
		}

		removeClass( className ) {
			this.nodes.forEach( ( node ) => node.classList.remove( className ) );
			return this;
		}

		show() {
			return this;
		}

		hide() {
			return this;
		}

		sortable() {
			return this;
		}

		first() {
			return new JQueryCollection( this.nodes.slice( 0, 1 ) );
		}
	}

	function createJQuery() {
		const jq = jest.fn( ( selector ) => {
			if ( selector instanceof JQueryCollection ) {
				return selector;
			}
			if ( typeof selector === 'function' ) {
				selector();
				return new JQueryCollection( [] );
			}
			if ( selector && selector.nodeType ) {
				return new JQueryCollection( [ selector ] );
			}
			if ( typeof selector === 'string' ) {
				return new JQueryCollection( Array.from( document.querySelectorAll( selector ) ) );
			}
			return new JQueryCollection( [] );
		} );

		jq.wpMcpAiAjax = ( settings, handlers ) => {
			ajaxRequests.push( { settings, handlers } );
			return {};
		};

		return jq;
	}

	function clickElement( element ) {
		const handlers = ( element.__handlers && element.__handlers.click ) || [];
		handlers.forEach( ( handler ) => {
			handler.call( element, { preventDefault: jest.fn() } );
		} );
	}

	function clickDelegate( selectorClass, element ) {
		const delegated = ( document.__delegatedHandlers || [] ).find( ( entry ) => entry.selector.split( ',' ).map( ( s ) => s.trim() ).includes( selectorClass ) );
		if ( ! delegated ) {
			throw new Error( 'No delegated handler for ' + selectorClass );
		}
		delegated.handler.call( element, { preventDefault: jest.fn() } );
	}

	beforeEach( () => {
		document.body.innerHTML = `
			<input name="wp_mcp_ai_settings[unsloth_endpoint_url]" value="http://127.0.0.1:8888" />
			<input type="password" name="wp_mcp_ai_settings[unsloth_api_key]" value="" />
			<input name="wp_mcp_ai_settings[unsloth_model]" value="" />
			<button type="button" id="wp-mcp-ai-test-unsloth-connection">Test Connection</button>
			<span id="wp-mcp-ai-unsloth-test-result"></span>
			<button type="button" id="wp-mcp-ai-fetch-unsloth-models">Fetch Models</button>
			<div id="wp-mcp-ai-unsloth-models-list"></div>
		`;

		document.__delegatedHandlers = [];
		ajaxRequests = [];

		$ = createJQuery();
		ajaxMock = jest.fn();
		$.ajax = ajaxMock;

		global.jQuery = $;
		global.$ = $;
		global.wpMcpAiAdmin = {
			ajaxUrl: '/wp-admin/admin-ajax.php',
			nonce: 'settings-nonce',
			i18n: {},
		};

		const source = fs.readFileSync( path.join( __dirname, '../../assets/js/admin-settings.js' ), 'utf8' );
		eval( source );
	} );

	afterEach( () => {
		jest.clearAllMocks();
		delete global.jQuery;
		delete global.$;
		delete global.wpMcpAiAdmin;
		delete document.__delegatedHandlers;
	} );

	it( 'posts the Unsloth test action with endpoint and omits an empty API key', () => {
		const button = document.getElementById( 'wp-mcp-ai-test-unsloth-connection' );
		clickElement( button );

		expect( ajaxRequests ).toHaveLength( 1 );
		const { settings, handlers } = ajaxRequests[ 0 ];
		expect( settings.url ).toBe( '/wp-admin/admin-ajax.php' );
		expect( settings.type ).toBe( 'POST' );
		expect( settings.data ).toEqual( {
			action: 'wp_mcp_ai_test_unsloth_connection',
			nonce: 'settings-nonce',
			endpoint_url: 'http://127.0.0.1:8888',
		} );
		expect( 'api_key' in settings.data ).toBe( false );

		handlers.success( {
			success: true,
			data: { message: 'Successfully connected to Unsloth!', model_count: 2, models: [ 'a', 'b' ], has_key: true },
		} );
		handlers.complete();

		const result = document.getElementById( 'wp-mcp-ai-unsloth-test-result' );
		expect( result.textContent ).toContain( 'Successfully connected to Unsloth!' );
		expect( result.textContent ).toContain( '2 models available' );
		expect( button.disabled ).toBe( false );
	} );

	it( 'sends a provided API key but never renders it in the result', () => {
		const key = 'sk-unsloth-test-secret-12345';
		document.querySelector( 'input[name="wp_mcp_ai_settings[unsloth_api_key]"]' ).value = key;

		clickElement( document.getElementById( 'wp-mcp-ai-test-unsloth-connection' ) );

		expect( ajaxRequests[ 0 ].settings.data.api_key ).toBe( key );

		ajaxRequests[ 0 ].handlers.success( {
			success: true,
			data: { message: 'Successfully connected to Unsloth!', model_count: 1, has_key: true },
		} );

		const result = document.getElementById( 'wp-mcp-ai-unsloth-test-result' );
		expect( result.textContent ).not.toContain( key );
		expect( result.innerHTML ).not.toContain( key );
	} );

	it( 'does not send the masked placeholder as an API key', () => {
		document.querySelector( 'input[name="wp_mcp_ai_settings[unsloth_api_key]"]' ).value = '**************';

		clickElement( document.getElementById( 'wp-mcp-ai-test-unsloth-connection' ) );

		expect( 'api_key' in ajaxRequests[ 0 ].settings.data ).toBe( false );
	} );

	it( 'shows the error message from a failed test response', () => {
		clickElement( document.getElementById( 'wp-mcp-ai-test-unsloth-connection' ) );

		ajaxRequests[ 0 ].handlers.success( {
			success: false,
			data: { message: 'Unsloth rejected the API key.', code: 'unauthorized' },
		} );

		const result = document.getElementById( 'wp-mcp-ai-unsloth-test-result' );
		expect( result.textContent ).toContain( 'Unsloth rejected the API key.' );
	} );

	it( 'fetches models, renders them as text, and lets a model be selected', () => {
		clickElement( document.getElementById( 'wp-mcp-ai-fetch-unsloth-models' ) );

		expect( ajaxRequests ).toHaveLength( 1 );
		expect( ajaxRequests[ 0 ].settings.data.action ).toBe( 'wp_mcp_ai_fetch_unsloth_models' );

		const modelId = 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL<img src=x onerror=alert(1)>';
		ajaxRequests[ 0 ].handlers.success( {
			success: true,
			data: { models: [ modelId, 'gemma-4-26B-A4B-it-GGUF' ], loaded_models: [] },
		} );
		ajaxRequests[ 0 ].handlers.complete();

		const list = document.getElementById( 'wp-mcp-ai-unsloth-models-list' );
		const links = list.querySelectorAll( '.wp-mcp-ai-select-unsloth-model' );
		expect( links ).toHaveLength( 2 );
		expect( links[ 0 ].textContent ).toBe( modelId );
		expect( list.querySelector( 'img' ) ).toBeNull();

		clickDelegate( '.wp-mcp-ai-select-unsloth-model', links[ 0 ] );

		expect( document.querySelector( 'input[name="wp_mcp_ai_settings[unsloth_model]"]' ).value ).toBe( modelId );
		expect( list.textContent ).toContain( 'Selected: ' + modelId );
	} );

	it( 'shows an error message when fetching models fails', () => {
		clickElement( document.getElementById( 'wp-mcp-ai-fetch-unsloth-models' ) );

		ajaxRequests[ 0 ].handlers.success( {
			success: false,
			data: { message: 'Could not reach Unsloth.' },
		} );

		expect( document.getElementById( 'wp-mcp-ai-unsloth-models-list' ).textContent ).toContain( 'Could not reach Unsloth.' );
	} );
} );
