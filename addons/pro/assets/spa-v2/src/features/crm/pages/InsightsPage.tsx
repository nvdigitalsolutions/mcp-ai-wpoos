// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview InsightsPage — CRM pipeline and campaign results (Proposal 195 S6).
 *
 * The deeper view behind the home cards: per-stage counts, stored value and
 * weighted value, plus every campaign's delivery counters. The stage rows come
 * from the same aggregate the home cards use, so the two screens reconcile.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { useEffect, useMemo, useState, type JSX } from 'react';
import { Link } from 'react-router-dom';
import { __, sprintf } from '@wordpress/i18n';
import { useBootstrap } from '../../../hooks/useBootstrap';
import { CapabilityNotice } from '../../../components/shared/CapabilityNotice';
import { OverviewClient, type CrmOverview } from '../api/overview';
import {
	CampaignsClient,
	campaignCounter,
	type CrmCampaign,
} from '../api/campaigns';
import { formatNumber } from '../format';
import { crmStageLabel } from '../stages';
import '../crm.css';

export function InsightsPage(): JSX.Element {
	const { runtime, loading } = useBootstrap();
	const endpoint = runtime?.endpoints.crm ?? '';
	const nonce = runtime?.nonce ?? '';

	const overviewClient = useMemo( () => new OverviewClient( { endpoint, nonce } ), [ endpoint, nonce ] );
	const campaignsClient = useMemo( () => new CampaignsClient( { endpoint, nonce } ), [ endpoint, nonce ] );

	const [ overview, setOverview ] = useState< CrmOverview | null >( null );
	const [ campaigns, setCampaigns ] = useState< CrmCampaign[] >( [] );
	const [ loadingData, setLoadingData ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const [ reloadToken, setReloadToken ] = useState( 0 );

	useEffect( () => {
		if ( ! endpoint ) {
			return;
		}

		const controller = new AbortController();
		setLoadingData( true );
		setError( null );

		Promise.all( [
			overviewClient.get( controller.signal ),
			campaignsClient.list( controller.signal ),
		] )
			.then( ( [ aggregate, rows ] ) => {
				setOverview( aggregate );
				setCampaigns( rows );
				setLoadingData( false );
			} )
			.catch( ( err: unknown ) => {
				if ( err instanceof Error && err.name === 'AbortError' ) {
					return;
				}

				setError( err instanceof Error ? err.message : __( 'Failed to load insights.', 'nvoos-pro-spa' ) );
				setLoadingData( false );
			} );

		return () => controller.abort();
	}, [ overviewClient, campaignsClient, endpoint, reloadToken ] );

	if ( loading ) {
		return (
			<div className="nvoos-pro-spa-page nvoos-pro-spa-page--loading" aria-busy="true">
				<h2 className="nvoos-pro-spa-page__title">{ __( 'CRM insights', 'nvoos-pro-spa' ) }</h2>
				<div className="nvoos-pro-spa-page__loader" role="status">
					<span className="nvoos-pro-spa-page__spinner" />
					{ __( 'Loading…', 'nvoos-pro-spa' ) }
				</div>
			</div>
		);
	}

	if ( ! runtime ) {
		return (
			<div className="nvoos-pro-spa-page nvoos-pro-spa-page--error" role="alert">
				<h2 className="nvoos-pro-spa-page__title">{ __( 'CRM insights', 'nvoos-pro-spa' ) }</h2>
				<p className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--error">
					{ __( 'Runtime configuration not available. Please reload the page.', 'nvoos-pro-spa' ) }
				</p>
			</div>
		);
	}

	if ( ! endpoint ) {
		return (
			<CapabilityNotice
				title={ __( 'CRM unavailable', 'nvoos-pro-spa' ) }
				message={ __( 'The CRM toolkit is not enabled on this site, so there are no insights to show.', 'nvoos-pro-spa' ) }
				hint={ __( 'Enable the CRM Toolkit in NV oOS → Settings → Pro Toolkits.', 'nvoos-pro-spa' ) }
			/>
		);
	}

	const won = overview?.pipeline.find( ( row ) => 'closed_won' === row.stage );
	const lost = overview?.pipeline.find( ( row ) => 'closed_lost' === row.stage );

	return (
		<>
			<header className="nvoos-pro-spa-tools-page__header">
				<div>
					<h2 className="nvoos-pro-spa-page__title">{ __( 'CRM insights', 'nvoos-pro-spa' ) }</h2>
					<p className="nvoos-pro-spa-page__subtitle">
						{ overview
							? sprintf(
									/* translators: 1: open deals, 2: stale deals, 3: days. */
									__( '%1$d open deals · %2$d stalled for %3$d+ days', 'nvoos-pro-spa' ),
									overview.deals.open,
									overview.deals.stale,
									overview.stale_days
							  )
							: __( 'Pipeline and campaign results.', 'nvoos-pro-spa' ) }
					</p>
				</div>
				<Link className="nvoos-pro-spa-page__retry" to="/crm">
					{ __( 'Back to home', 'nvoos-pro-spa' ) }
				</Link>
			</header>

			{ error ? (
				<div className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--error" role="alert">
					<p>{ error }</p>
					<button
						type="button"
						className="nvoos-pro-spa-page__retry"
						onClick={ () => setReloadToken( ( token ) => token + 1 ) }
					>
						{ __( 'Retry', 'nvoos-pro-spa' ) }
					</button>
				</div>
			) : null }

			{ loadingData && ! overview ? (
				<div className="nvoos-pro-spa-page__loader" role="status" aria-busy="true">
					<span className="nvoos-pro-spa-page__spinner" />
					{ __( 'Loading…', 'nvoos-pro-spa' ) }
				</div>
			) : null }

			{ overview ? (
				<>
					<div className="nvoos-pro-spa-crm-home__cards">
						<div className="nvoos-pro-spa-crm-card">
							<span className="nvoos-pro-spa-crm-card__label">
								{ __( 'Open pipeline', 'nvoos-pro-spa' ) }
							</span>
							<strong className="nvoos-pro-spa-crm-card__value">
								{ formatNumber( overview.deals.pipeline_value ) }
							</strong>
							<span className="nvoos-pro-spa-crm-card__hint">
								{ sprintf(
									/* translators: %s: weighted value. */
									__( 'Weighted %s', 'nvoos-pro-spa' ),
									formatNumber( overview.deals.weighted_value )
								) }
							</span>
						</div>
						<div className="nvoos-pro-spa-crm-card">
							<span className="nvoos-pro-spa-crm-card__label">
								{ __( 'Open deals', 'nvoos-pro-spa' ) }
							</span>
							<strong className="nvoos-pro-spa-crm-card__value">
								{ formatNumber( overview.deals.open ) }
							</strong>
							<span className="nvoos-pro-spa-crm-card__hint">
								{ sprintf(
									/* translators: %d: stale deal count. */
									__( '%d stalled', 'nvoos-pro-spa' ),
									overview.deals.stale
								) }
							</span>
						</div>
						<div className="nvoos-pro-spa-crm-card">
							<span className="nvoos-pro-spa-crm-card__label">
								{ __( 'Closed won', 'nvoos-pro-spa' ) }
							</span>
							<strong className="nvoos-pro-spa-crm-card__value">
								{ formatNumber( won?.value ?? 0 ) }
							</strong>
							<span className="nvoos-pro-spa-crm-card__hint">
								{ sprintf(
									/* translators: %d: won deal count. */
									__( '%d deals', 'nvoos-pro-spa' ),
									won?.count ?? 0
								) }
							</span>
						</div>
						<div className="nvoos-pro-spa-crm-card">
							<span className="nvoos-pro-spa-crm-card__label">
								{ __( 'Closed lost', 'nvoos-pro-spa' ) }
							</span>
							<strong className="nvoos-pro-spa-crm-card__value">
								{ formatNumber( lost?.value ?? 0 ) }
							</strong>
							<span className="nvoos-pro-spa-crm-card__hint">
								{ sprintf(
									/* translators: %d: lost deal count. */
									__( '%d deals', 'nvoos-pro-spa' ),
									lost?.count ?? 0
								) }
							</span>
						</div>
					</div>

					<section className="nvoos-pro-spa-crm-section" aria-labelledby="crm-stage-title">
						<h3 id="crm-stage-title" className="nvoos-pro-spa-crm-section__title">
							{ __( 'Pipeline by stage', 'nvoos-pro-spa' ) }
						</h3>
						<table className="nvoos-pro-spa-crm-table">
							<caption>
								{ __(
									'Amounts are summed as stored; no currency conversion is applied.',
									'nvoos-pro-spa'
								) }
							</caption>
							<thead>
								<tr>
									<th scope="col">{ __( 'Stage', 'nvoos-pro-spa' ) }</th>
									<th scope="col" className="nvoos-pro-spa-crm-table__num">
										{ __( 'Deals', 'nvoos-pro-spa' ) }
									</th>
									<th scope="col" className="nvoos-pro-spa-crm-table__num">
										{ __( 'Value', 'nvoos-pro-spa' ) }
									</th>
									<th scope="col" className="nvoos-pro-spa-crm-table__num">
										{ __( 'Weighted', 'nvoos-pro-spa' ) }
									</th>
								</tr>
							</thead>
							<tbody>
								{ overview.pipeline.map( ( row ) => (
									<tr key={ row.stage }>
										<th scope="row">{ crmStageLabel( row.stage ) }</th>
										<td className="nvoos-pro-spa-crm-table__num">
											{ formatNumber( row.count ) }
										</td>
										<td className="nvoos-pro-spa-crm-table__num">
											{ formatNumber( row.value ) }
										</td>
										<td className="nvoos-pro-spa-crm-table__num">
											{ formatNumber( row.weighted ) }
										</td>
									</tr>
								) ) }
							</tbody>
						</table>
					</section>

					<section className="nvoos-pro-spa-crm-section" aria-labelledby="crm-campaign-title">
						<h3 id="crm-campaign-title" className="nvoos-pro-spa-crm-section__title">
							{ __( 'Campaign results', 'nvoos-pro-spa' ) }
						</h3>
						{ campaigns.length > 0 ? (
							<table className="nvoos-pro-spa-crm-table">
								<thead>
									<tr>
										<th scope="col">{ __( 'Campaign', 'nvoos-pro-spa' ) }</th>
										<th scope="col">{ __( 'Status', 'nvoos-pro-spa' ) }</th>
										<th scope="col" className="nvoos-pro-spa-crm-table__num">
											{ __( 'Sent', 'nvoos-pro-spa' ) }
										</th>
										<th scope="col" className="nvoos-pro-spa-crm-table__num">
											{ __( 'Failed', 'nvoos-pro-spa' ) }
										</th>
										<th scope="col" className="nvoos-pro-spa-crm-table__num">
											{ __( 'Skipped', 'nvoos-pro-spa' ) }
										</th>
										<th scope="col" className="nvoos-pro-spa-crm-table__num">
											{ __( 'Deferred', 'nvoos-pro-spa' ) }
										</th>
									</tr>
								</thead>
								<tbody>
									{ campaigns.map( ( campaign ) => (
										<tr key={ campaign.id }>
											<th scope="row">
												<Link to={ `/crm/campaigns/${ campaign.id }` }>
													{ campaign.name }
												</Link>
											</th>
											<td>{ campaign.status }</td>
											<td className="nvoos-pro-spa-crm-table__num">
												{ formatNumber( campaignCounter( campaign, 'sent' ) ) }
											</td>
											<td className="nvoos-pro-spa-crm-table__num">
												{ formatNumber( campaignCounter( campaign, 'failed' ) ) }
											</td>
											<td className="nvoos-pro-spa-crm-table__num">
												{ formatNumber( campaignCounter( campaign, 'skipped' ) ) }
											</td>
											<td className="nvoos-pro-spa-crm-table__num">
												{ formatNumber( campaignCounter( campaign, 'deferred' ) ) }
											</td>
										</tr>
									) ) }
								</tbody>
							</table>
						) : (
							<p className="nvoos-pro-spa-crm-section__empty">
								{ __( 'No campaigns yet.', 'nvoos-pro-spa' ) }
							</p>
						) }
					</section>
				</>
			) : null }
		</>
	);
}
