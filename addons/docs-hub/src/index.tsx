// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Entry point — mounts the Docs Hub SPA into all matching root elements.
 *
 * The shortcode / block render a `<div class="nvoos-docs-hub-root" data-config="...">`.
 * This script finds all such elements and mounts a React root into each one.
 *
 * @since 1.0.0
 */

import { createRoot } from 'react-dom/client';
import App from './App';
import { AssistantStandalone } from './components/AssistantPanel';
import './styles/main.css';

// TypeScript: declare process.env for esbuild define replacement.
// esbuild replaces process.env.NODE_ENV with "production" in prod builds.
declare const process: { env: { NODE_ENV: string } };

// Load @axe-core/react in development builds for live accessibility audit output.
// esbuild replaces process.env.NODE_ENV with "production" in prod builds,
// making this block dead code that is eliminated by tree-shaking.
if ( process.env.NODE_ENV !== 'production' ) {
	Promise.all( [
		import( 'react' ),
		import( 'react-dom' ),
		import( '@axe-core/react' ),
	] ).then( ( [ React, ReactDOM, axe ] ) => {
		axe.default( React, ReactDOM, 1000 );
	} ).catch( () => { /* axe unavailable */ } );
}

function asString( value: unknown ): string | undefined {
	return typeof value === 'string' ? value : undefined;
}

function asStringMap( value: unknown ): Record<string, string> | undefined {
	if ( ! value || typeof value !== 'object' ) {
		return undefined;
	}
	const out: Record<string, string> = {};
	Object.entries( value as Record<string, unknown> ).forEach( ( [ key, item ] ) => {
		if ( typeof item === 'string' ) {
			out[ key ] = item;
		}
	} );
	return out;
}

function asStringArray( value: unknown ): string[] | undefined {
	if ( ! Array.isArray( value ) ) {
		return undefined;
	}
	return value.filter( ( item ): item is string => typeof item === 'string' );
}

function asRouterMode( value: unknown ): 'hash' | 'memory' | 'browser' | undefined {
	return value === 'hash' || value === 'memory' || value === 'browser' ? value : undefined;
}

/**
 * Normalize the optional brand identity object (0.17.0).
 *
 * Only string fields are kept; an absent or malformed object yields
 * undefined so the SPA falls back to its built-in "Docs" brand.
 */
function asBrand( value: unknown ): Record< string, string > | undefined {
	if ( ! value || typeof value !== 'object' ) {
		return undefined;
	}
	const source = value as Record< string, unknown >;
	const out: Record< string, string > = {};
	( [ 'name', 'tagline', 'logo_url', 'logo_dark_url', 'favicon_url', 'accent' ] as const ).forEach( ( key ) => {
		const item = source[ key ];
		if ( typeof item === 'string' && item.trim() !== '' ) {
			out[ key ] = item.trim();
		}
	} );
	return Object.keys( out ).length ? out : undefined;
}

/**
 * Normalize the raw `data-config` JSON into the shape `window.NVOOS_DOCS_HUB.config`
 * expects. Unknown keys are dropped; scalar fields are type-checked so malformed
 * markup can never crash the app.
 */
function normalizeConfig( raw: Record<string, unknown> ) {
	return {
		section: asString( raw.section ),
		theme: asString( raw.theme ),
		search: asString( raw.search ),
		sidebar: asString( raw.sidebar ),
		home: asString( raw.home ),
		api_url: asString( raw.api_url ),
		layout: asString( raw.layout ),
		layout_height: asString( raw.layout_height ),
		top_offset: asString( raw.top_offset ),
		theme_source: asString( raw.theme_source ),
		fullscreen: asString( raw.fullscreen ),
		enabled: typeof raw.enabled === 'boolean' ? raw.enabled : undefined,
		mcp_enabled: typeof raw.mcp_enabled === 'boolean' ? raw.mcp_enabled : undefined,
		llms_enabled: typeof raw.llms_enabled === 'boolean' ? raw.llms_enabled : undefined,
		markdown_enabled: typeof raw.markdown_enabled === 'boolean' ? raw.markdown_enabled : undefined,
		analytics_enabled: typeof raw.analytics_enabled === 'boolean' ? raw.analytics_enabled : undefined,
		feedback_enabled: typeof raw.feedback_enabled === 'boolean' ? raw.feedback_enabled : undefined,
		feedback_types: asStringArray( raw.feedback_types ),
		feedback_collect_email:
			typeof raw.feedback_collect_email === 'boolean' ? raw.feedback_collect_email : undefined,
		search_page_enabled:
			typeof raw.search_page_enabled === 'boolean' ? raw.search_page_enabled : undefined,
		search_max_results:
			typeof raw.search_max_results === 'number' ? raw.search_max_results : undefined,
		assistant_enabled:
			typeof raw.assistant_enabled === 'boolean' ? raw.assistant_enabled : undefined,
		assistant_starters: asStringArray( raw.assistant_starters ),
		assistant_support_email: asString( raw.assistant_support_email ),
		assistant_support_url: asString( raw.assistant_support_url ),
		editor_enabled: typeof raw.editor_enabled === 'boolean' ? raw.editor_enabled : undefined,
		can_edit: typeof raw.can_edit === 'boolean' ? raw.can_edit : undefined,
		editor_url_template: asString( raw.editor_url_template ),
		mcp_url: asString( raw.mcp_url ),
		llms_url: asString( raw.llms_url ),
		markdown_base_url: asString( raw.markdown_base_url ),
		router: asRouterMode( raw.router ),
		route_base_path: asString( raw.route_base_path ),
		route_base_url: asString( raw.route_base_url ),
		asset_base_url: asString( raw.asset_base_url ),
		initial_route: asString( raw.initial_route ),
		brand: asBrand( raw.brand ),
		strings: asStringMap( raw.strings ),
	};
}

function mount() {
	// Host apps (e.g. the NV oOS Pro SPA docs island) mount explicitly via
	// mountDocsHub() and set this flag in their injected config so the
	// auto-scan never races the host's own container.
	if ( window.NVOOS_DOCS_HUB?.config?.defer_mount ) {
		return;
	}

	const containers = document.querySelectorAll<HTMLElement>(
		'.nvoos-docs-hub-root[data-config], .nvoos-docs-hub-assistant-root[data-config]'
	);

	containers.forEach( ( container ) => {
		// Parse config from data attribute and merge into the global.
		try {
			const rawConfig = container.dataset.config ?? '{}';
			const config = JSON.parse( rawConfig ) as Record<string, unknown>;

			// Expose config on window so API client / App can read it.
			if ( ! window.NVOOS_DOCS_HUB ) {
				// wp_localize_script should have set this; create a fallback
				// using the api_url baked into the data-config attribute by
				// the PHP shortcode. This ensures the correct REST base URL
				// is used even on sites with a custom REST prefix.
				const strings = asStringMap( config.strings );
				window.NVOOS_DOCS_HUB = {
					apiUrl: asString( config.api_url ) ?? `${ window.location.origin }/wp-json/nvoos-docs/v1`,
					nonce: asString( config.nonce ) ?? '',
					config: normalizeConfig( config ),
					strings,
				};
			}
		} catch {
			// Invalid JSON in data-config — proceed with defaults.
		}

		const root = createRoot( container );
		if ( container.classList.contains( 'nvoos-docs-hub-assistant-root' ) ) {
			// Standalone assistant mount ([nvoos_docs_assistant] / nvoos/docs-assistant).
			root.render( <AssistantStandalone showStarters={ container.dataset.showStarters !== 'false' } /> );
		} else {
			root.render( <App /> );
		}
	} );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', mount );
} else {
	mount();
}

/**
 * Mount the Docs Hub SPA into a host-provided container element.
 *
 * Imperative island API for host apps (the NV oOS Pro SPA embeds the built
 * bundle this way): the host owns the container's lifecycle and calls the
 * returned `unmount` before removing it. The host must inject
 * `window.NVOOS_DOCS_HUB` (apiUrl + nonce + config) before mounting.
 *
 * @param container Root element the app renders into.
 * @return Handle with `unmount` for React root teardown.
 */
export function mountDocsHub( container: HTMLElement ): { unmount: () => void } {
	const root = createRoot( container );
	root.render( <App /> );
	return {
		unmount: () => root.unmount(),
	};
}

// Expose the island API on the global for host apps. The built bundle is a
// plain IIFE with no module system, so this explicit assignment is the only
// reliable hand-off (the esbuild `globalName` option is intentionally not
// used — host apps read `window.NVoosDocsHub` directly).
( globalThis as unknown as { NVoosDocsHub?: unknown } ).NVoosDocsHub = { mountDocsHub };
