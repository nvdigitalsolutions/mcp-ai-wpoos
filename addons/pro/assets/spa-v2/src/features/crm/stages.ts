// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pro SPA v2 — CRM pipeline stage catalogue.
 *
 * Mirrors the server's `WP_MCP_AI_CRM_Pipeline_Stages` order and labels.
 * The REST controller exposes the ordered stage list in `GET /crm/pipeline`;
 * this table is the offline fallback so the board and filters never depend on
 * a successful network call to render their control labels.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { __ } from '@wordpress/i18n';

export interface CrmStage {
	slug: string;
	label: string;
}

/** Ordered pipeline stages (server default). */
export const CRM_STAGES: CrmStage[] = [
	{ slug: 'prospecting', label: __( 'Prospecting', 'nvoos-pro-spa' ) },
	{ slug: 'qualification', label: __( 'Qualification', 'nvoos-pro-spa' ) },
	{ slug: 'needs_analysis', label: __( 'Needs analysis', 'nvoos-pro-spa' ) },
	{ slug: 'value_proposition', label: __( 'Value proposition', 'nvoos-pro-spa' ) },
	{ slug: 'decision_makers', label: __( 'Decision makers', 'nvoos-pro-spa' ) },
	{ slug: 'perception_analysis', label: __( 'Perception analysis', 'nvoos-pro-spa' ) },
	{ slug: 'proposal', label: __( 'Proposal', 'nvoos-pro-spa' ) },
	{ slug: 'negotiation', label: __( 'Negotiation', 'nvoos-pro-spa' ) },
	{ slug: 'closed_won', label: __( 'Closed won', 'nvoos-pro-spa' ) },
	{ slug: 'closed_lost', label: __( 'Closed lost', 'nvoos-pro-spa' ) },
];

const STAGE_BY_SLUG = new Map( CRM_STAGES.map( ( stage ) => [ stage.slug, stage ] ) );

/** Human label for a stage slug (falls back to a title-cased slug). */
export function crmStageLabel( slug: string ): string {
	const known = STAGE_BY_SLUG.get( slug );
	if ( known ) {
		return known.label;
	}

	return slug
		.split( '_' )
		.filter( Boolean )
		.map( ( part ) => part.charAt( 0 ).toUpperCase() + part.slice( 1 ) )
		.join( ' ' );
}

/** Whether a stage is a won outcome. */
export function isWonStage( slug: string ): boolean {
	return 'closed_won' === slug;
}

/** Whether a stage is a lost outcome. */
export function isLostStage( slug: string ): boolean {
	return 'closed_lost' === slug;
}

/** Whether a stage is still open (not a terminal outcome). */
export function isOpenStage( slug: string ): boolean {
	return ! isWonStage( slug ) && ! isLostStage( slug );
}
