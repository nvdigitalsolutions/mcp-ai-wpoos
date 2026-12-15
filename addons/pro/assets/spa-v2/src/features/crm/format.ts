// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pro SPA v2 — CRM display helpers.
 *
 * Shared by the CRM pages so dates, numbers and amounts format the same way
 * on every surface.
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

/**
 * Format an ISO date for display; unparseable values stay raw and empty
 * values render an em dash.
 *
 * @param iso ISO timestamp from the REST envelope (GMT).
 * @return Display string.
 */
export function formatDate( iso: string ): string {
	if ( ! iso ) {
		return '\u2014';
	}
	const parsed = new Date( iso.replace( ' ', 'T' ) + ( iso.includes( 'T' ) ? '' : 'Z' ) );
	if ( Number.isNaN( parsed.getTime() ) ) {
		return iso;
	}
	return parsed.toLocaleString();
}

/**
 * Format a plain amount with thousands separators and up to two decimals.
 *
 * CRM aggregates sum deal amounts as stored; the estate may hold more than one
 * currency, so the overview deliberately does not stamp a symbol on a total.
 *
 * @param value Amount.
 * @return Display string.
 */
export function formatNumber( value: number ): string {
	if ( ! Number.isFinite( value ) ) {
		return '\u2014';
	}

	return new Intl.NumberFormat( undefined, { maximumFractionDigits: 2 } ).format( value );
}

/**
 * Format a 0–1 probability as a whole percentage.
 *
 * @param probability 0–1 win probability.
 * @return Percentage string.
 */
export function formatProbability( probability: number ): string {
	const clamped = Math.max( 0, Math.min( 1, probability ) );
	return `${ Math.round( clamped * 100 ) }%`;
}
