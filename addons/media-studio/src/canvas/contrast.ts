// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Client-side WCAG contrast audit for Brand Lock.
 *
 * The server re-runs the audit at export time; this mirror keeps the canvas responsive without an API round-trip.
 */

import type { BrandAudit, CanvasDocument, ContrastResult } from './document';

function parseHex( value: string ): [ number, number, number ] | null {
	const match = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec( value.trim() );

	if ( ! match ) {
		return null;
	}

	let hex = match[ 1 ];

	if ( hex.length === 3 ) {
		hex = hex[ 0 ] + hex[ 0 ] + hex[ 1 ] + hex[ 1 ] + hex[ 2 ] + hex[ 2 ];
	}

	return [
		parseInt( hex.slice( 0, 2 ), 16 ),
		parseInt( hex.slice( 2, 4 ), 16 ),
		parseInt( hex.slice( 4, 6 ), 16 ),
	];
}

function luminance( rgb: [ number, number, number ] ): number {
	const channels = rgb.map( ( channel ) => {
		const value = channel / 255;

		return value <= 0.03928 ? value / 12.92 : Math.pow( ( value + 0.055 ) / 1.055, 2.4 );
	} );

	return 0.2126 * channels[ 0 ] + 0.7152 * channels[ 1 ] + 0.0722 * channels[ 2 ];
}

export function contrastRatio( foreground: string, background: string ): number | null {
	const fg = parseHex( foreground );
	const bg = parseHex( background );

	if ( ! fg || ! bg ) {
		return null;
	}

	const l1 = luminance( fg );
	const l2 = luminance( bg );
	const lighter = Math.max( l1, l2 );
	const darker = Math.min( l1, l2 );

	return ( lighter + 0.05 ) / ( darker + 0.05 );
}

export function auditDocument( document: CanvasDocument ): BrandAudit {
	const defaultBackground = document.canvas.background === 'opaque' ? '#ffffff' : '';
	const results: ContrastResult[] = [];

	document.layers.forEach( ( layer ) => {
		if ( layer.type !== 'text' || ! layer.text ) {
			return;
		}

		const background = layer.text.background || defaultBackground;
		const ratio = background ? contrastRatio( layer.text.color, background ) : null;
		const large = layer.text.size >= 24;
		const threshold = large ? 3 : 4.5;
		const status = ratio === null ? 'unknown' : ratio >= threshold ? 'pass' : 'fail';

		results.push( {
			layer_id: layer.id,
			name: layer.name,
			color: layer.text.color,
			background,
			ratio: ratio === null ? null : Math.round( ratio * 100 ) / 100,
			threshold,
			large,
			status,
		} );
	} );

	return {
		available: true,
		results,
		failures: results.filter( ( result ) => result.status === 'fail' ).length,
		checked: results.length,
	};
}
