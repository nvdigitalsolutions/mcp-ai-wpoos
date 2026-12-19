// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview PageMeta — page description, verification badge and reading time.
 *
 * Rendered right below the page's leading H1 when present (injected by
 * ContentArea) so the description reads as a subtitle. The verification
 * badge exposes a human-readable status with an accessible label and a
 * tooltip carrying owner / expiry details.
 *
 * @since 0.6.0
 */

import { __, format } from '../i18n';
import type { VerificationInfo } from '../api/manifest-client';

interface PageMetaProps {
	description?: string;
	verification?: VerificationInfo;
	readingTime?: number;
}

const STATUS_LABELS: Record< string, string > = {
	verified: 'Verified',
	expired: 'Expired',
	outdated: 'Outdated',
	not_verified: 'Not verified',
};

const STATUS_ICONS: Record< string, string > = {
	verified: '✓',
	expired: '⚠',
	outdated: '↻',
	not_verified: '–',
};

function buildTooltip( verification?: VerificationInfo ): string {
	if ( ! verification ) {
		return '';
	}
	const parts: string[] = [];
	if ( verification.owner ) {
		parts.push( format( __( 'Owner: %s' ), verification.owner ) );
	}
	if ( verification.expiresAt ) {
		parts.push( format( __( 'Expires: %s' ), verification.expiresAt ) );
	}
	return parts.join( ' · ' );
}

export default function PageMeta( { description, verification, readingTime }: PageMetaProps ) {
	const status = verification?.status ?? '';
	const label = STATUS_LABELS[ status ];
	const tooltip = buildTooltip( verification );

	if ( ! description && ! label && ! readingTime ) {
		return null;
	}

	return (
		<div className="dh-page-meta">
			{ description && <p className="dh-page-description">{ description }</p> }
			<div className="dh-page-badges">
				{ label && (
					<span
						className={ `dh-verification-badge dh-verification-${ status }` }
						data-status={ status }
						role="status"
						aria-label={ format( __( 'Verification status: %s' ), __( label ) ) }
						title={ tooltip || undefined }
					>
						<span className="dh-verification-icon" aria-hidden="true">
							{ STATUS_ICONS[ status ] ?? '–' }
						</span>
						<span>{ __( label ) }</span>
					</span>
				) }
				{ !! readingTime && readingTime > 0 && (
					<span className="dh-reading-time">
						{ format( __( '%d min read' ), readingTime ) }
					</span>
				) }
			</div>
		</div>
	);
}
