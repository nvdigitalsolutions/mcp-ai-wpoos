// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Tiny i18n helper for the Docs Hub SPA.
 *
 * Strings are keyed by their English source text and translated through a
 * localized map built in PHP (`wp_localize_script` → `strings`). When the map
 * is absent (island embeds, tests, untranslated builds) the English source is
 * returned unchanged — no new JS dependency is required.
 *
 * @since 0.6.0
 */

interface HubGlobal {
	strings?: Record< string, string >;
	config?: {
		strings?: Record< string, string >;
	};
}

/**
 * Translate a source string.
 *
 * @param text English source string (also the lookup key).
 * @return string Translated text or the source string.
 */
export function __( text: string ): string {
	const hub = ( window as unknown as { NVOOS_DOCS_HUB?: HubGlobal } ).NVOOS_DOCS_HUB;
	const map = hub?.strings ?? hub?.config?.strings;
	if ( map && typeof map[ text ] === 'string' && map[ text ] !== '' ) {
		return map[ text ];
	}
	return text;
}

/**
 * Format a translated template using %s / %d / %1$s positional placeholders.
 *
 * @param template Template string.
 * @param args     Replacement arguments.
 * @return string Formatted string.
 */
export function format( template: string, ...args: Array< string | number > ): string {
	let sequential = 0;
	return template.replace( /%(\d+)\$[sd]|%[sd]/g, ( match, position: string | undefined ) => {
		const index = position ? parseInt( position, 10 ) - 1 : sequential++;
		if ( index < 0 || index >= args.length ) {
			return match;
		}
		return String( args[ index ] );
	} );
}
