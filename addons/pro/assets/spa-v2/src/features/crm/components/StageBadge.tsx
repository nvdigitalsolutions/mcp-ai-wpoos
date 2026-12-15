// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview StageBadge — the pipeline-stage chip used across the CRM surfaces.
 *
 * WCAG 1.4.1: the chip always carries the stage's text label; the glyph and
 * colour are additive, never the only signal. The stage is also exposed via
 * `data-stage` so the stylesheet can tint it without the markup hardcoding
 * colours.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import type { JSX } from 'react';
import { crmStageLabel, isLostStage, isWonStage } from '../stages';

export interface StageBadgeProps {
	/** Stage slug (e.g. "proposal"). */
	stage: string;
	/** Extra class names. */
	className?: string;
}

/**
 * Render one stage chip.
 */
export function StageBadge( { stage, className }: StageBadgeProps ): JSX.Element {
	const glyph = isWonStage( stage ) ? '\u2713' : isLostStage( stage ) ? '\u2715' : '\u25CF';

	return (
		<span
			className={ [ 'nvoos-pro-spa-tools-list__badge', 'nvoos-pro-spa-crm-stage', className ]
				.filter( Boolean )
				.join( ' ' ) }
			data-stage={ stage }
		>
			<span className="nvoos-pro-spa-crm-stage__glyph" aria-hidden="true">
				{ glyph }
			</span>
			{ crmStageLabel( stage ) }
		</span>
	);
}
