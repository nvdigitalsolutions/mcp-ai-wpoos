// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview CampaignResults — a campaign's delivery counters and audience snapshot.
 *
 * Read-only: sent, failed and skipped totals plus the frozen audience
 * snapshot the send ran against.
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import type { JSX } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { CrmCampaignResults } from '../api/campaigns';
import { formatDate } from '../format';

export interface CampaignResultsProps {
	results: CrmCampaignResults | null;
	loading?: boolean;
	error?: string | null;
}

export function CampaignResults( { results, loading, error }: CampaignResultsProps ): JSX.Element {
	if ( loading ) {
		return (
			<p className="nvoos-pro-spa-tools-page__empty" role="status">
				{ __( 'Loading the results…', 'nvoos-pro-spa' ) }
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

	if ( ! results ) {
		return (
			<p className="nvoos-pro-spa-tools-page__empty" role="status">
				{ __( 'No results yet.', 'nvoos-pro-spa' ) }
			</p>
		);
	}

	const { performance, snapshot } = results;

	return (
		<section className="nvoos-pro-spa-crm-results" aria-label={ __( 'Campaign results', 'nvoos-pro-spa' ) }>
			<dl className="nvoos-pro-spa-crm-detail__grid">
				<dt>{ __( 'Sent', 'nvoos-pro-spa' ) }</dt>
				<dd>{ performance.sent }</dd>
				<dt>{ __( 'Failed', 'nvoos-pro-spa' ) }</dt>
				<dd>{ performance.failed }</dd>
				<dt>{ __( 'Skipped', 'nvoos-pro-spa' ) }</dt>
				<dd>{ performance.skipped }</dd>
				<dt>{ __( 'Deferred', 'nvoos-pro-spa' ) }</dt>
				<dd>{ performance.deferred }</dd>
				<dt>{ __( 'Audience', 'nvoos-pro-spa' ) }</dt>
				<dd>{ performance.audience_count }</dd>
				<dt>{ __( 'Last run', 'nvoos-pro-spa' ) }</dt>
				<dd>{ performance.last_run_at ? formatDate( performance.last_run_at ) : '—' }</dd>
			</dl>

			{ Object.keys( performance.by_channel ).length > 0 ? (
				<>
					<h4>{ __( 'By channel', 'nvoos-pro-spa' ) }</h4>
					<ul className="nvoos-pro-spa-crm-results__channels">
						{ Object.entries( performance.by_channel ).map( ( [ channel, count ] ) => (
							<li key={ channel }>
								{ sprintf(
									/* translators: %1$s: channel, %2$d: sent count */
									__( '%1$s: %2$d', 'nvoos-pro-spa' ),
									channel,
									count
								) }
							</li>
						) ) }
					</ul>
				</>
			) : null }

			{ snapshot ? (
				<>
					<h4>{ __( 'Audience snapshot', 'nvoos-pro-spa' ) }</h4>
					<p className="nvoos-pro-spa-page__subtitle">
						{ sprintf(
							/* translators: %1$d: snapshot count, %2$d: contacts scanned */
							__( '%1$d contacts frozen after scanning %2$d', 'nvoos-pro-spa' ),
							snapshot.count,
							snapshot.scanned
						) }
					</p>
					{ snapshot.truncated ? (
						<p className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--warning" role="status">
							{ __( 'The frozen audience was capped by the scan bound.', 'nvoos-pro-spa' ) }
						</p>
					) : null }
				</>
			) : null }
		</section>
	);
}
