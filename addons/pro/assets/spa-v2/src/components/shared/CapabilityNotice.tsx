// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview CapabilityNotice — shared "surface unavailable" panel.
 *
 * Every console page that depends on a server capability or feature flag
 * renders one of these instead of firing requests at an endpoint that does
 * not exist. It explains what is missing and, where known, how to turn it on,
 * so a disabled toolkit never looks like a broken page.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import type { JSX, ReactNode } from 'react';

export interface CapabilityNoticeProps {
	/** Short heading (e.g. "CRM unavailable"). */
	title: string;
	/** What is missing, in one or two sentences. */
	message: string;
	/** Optional next step (e.g. the settings path). */
	hint?: ReactNode;
	/** Extra class names for the section. */
	className?: string;
}

/**
 * Render the shared unavailable-state panel.
 */
export function CapabilityNotice( {
	title,
	message,
	hint,
	className,
}: CapabilityNoticeProps ): JSX.Element {
	return (
		<section
			className={ [ 'nvoos-pro-spa-capability-notice', className ]
				.filter( Boolean )
				.join( ' ' ) }
			aria-labelledby="nvoos-pro-spa-capability-notice-title"
		>
			<span className="nvoos-pro-spa-capability-notice__icon" aria-hidden="true">
				{ '\u26A0' }
			</span>
			<h3
				id="nvoos-pro-spa-capability-notice-title"
				className="nvoos-pro-spa-capability-notice__title"
			>
				{ title }
			</h3>
			<p className="nvoos-pro-spa-capability-notice__message">{ message }</p>
			{ hint ? <p className="nvoos-pro-spa-capability-notice__hint">{ hint }</p> : null }
		</section>
	);
}
