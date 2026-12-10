// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * Pro SPA v2 — CRM display helpers.
 *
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
 * Format a 0–1 probability as a whole percentage.
 *
 * @param probability 0–1 win probability.
 * @return Percentage string.
 */
export function formatProbability( probability: number ): string {
	const clamped = Math.max( 0, Math.min( 1, probability ) );
	return `${ Math.round( clamped * 100 ) }%`;
}
