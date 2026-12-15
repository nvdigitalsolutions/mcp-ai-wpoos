// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview AudiencePreview — a segment's cached count and sample (S4).
 *
 * `scanned` and `truncated` are always rendered: a capped scan reports a
 * lower-bound count, and the operator must be able to tell the difference.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import type { JSX } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { CrmSegmentPreview } from '../api/segments';
import { formatDate } from '../format';

function sampleLabel( item: unknown ): string {
	if ( item && typeof item === 'object' ) {
		const row = item as Record< string, unknown >;

		return String( row.name ?? row.title ?? row.id ?? JSON.stringify( row ) );
	}

	return String( item );
}

export interface AudiencePreviewProps {
	preview: CrmSegmentPreview | null;
	loading?: boolean;
	error?: string | null;
}

export function AudiencePreview( { preview, loading, error }: AudiencePreviewProps ): JSX.Element {
	if ( loading ) {
		return (
			<p className="nvoos-pro-spa-tools-page__empty" role="status">
				{ __( 'Counting the audience…', 'nvoos-pro-spa' ) }
			</p>
		);
	}

	if ( error ) {
		return (
			<p className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--error" role="alert">
				{ error }
			</p>
		);
	}

	if ( ! preview ) {
		return (
			<p className="nvoos-pro-spa-tools-page__empty" role="status">
				{ __( 'Choose a saved segment to preview its audience.', 'nvoos-pro-spa' ) }
			</p>
		);
	}

	return (
		<section className="nvoos-pro-spa-crm-preview" aria-label={ __( 'Audience preview', 'nvoos-pro-spa' ) }>
			<p className="nvoos-pro-spa-crm-preview__count">
				{ sprintf(
					/* translators: %d: matching contact count */
					__( '%d matching contacts', 'nvoos-pro-spa' ),
					preview.count
				) }
			</p>
			<p className="nvoos-pro-spa-page__subtitle">
				{ sprintf(
					/* translators: %d: contacts scanned */
					__( 'Scanned %d contacts', 'nvoos-pro-spa' ),
					preview.scanned
				) }
				{ preview.taken_at ? ` · ${ formatDate( preview.taken_at ) }` : '' }
			</p>
			{ preview.truncated ? (
				<p className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--warning" role="status">
					{ __( 'The scan was capped, so the count is a lower bound.', 'nvoos-pro-spa' ) }
				</p>
			) : null }
			{ preview.sample.length > 0 ? (
				<ul className="nvoos-pro-spa-crm-preview__sample">
					{ preview.sample.map( ( item, index ) => (
						<li key={ index }>{ sampleLabel( item ) }</li>
					) ) }
				</ul>
			) : null }
		</section>
	);
}
