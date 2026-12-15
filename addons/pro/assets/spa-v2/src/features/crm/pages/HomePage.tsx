// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview HomePage — the CRM cockpit (Proposal 195 S6).
 *
 * Opens on what needs attention: unread conversations, tasks due, campaigns to
 * run, failed sends, stalled deals and open pipeline, then the detail lists
 * behind each card. One request backs the whole page.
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
import { OverviewCards } from '../components/OverviewCards';
import { formatDate, formatNumber } from '../format';
import { useCrmStore } from '../store';
import '../crm.css';

export function HomePage(): JSX.Element {
	const { runtime, loading } = useBootstrap();
	const endpoint = runtime?.endpoints.crm ?? '';
	const nonce = runtime?.nonce ?? '';
	const setUnread = useCrmStore( ( store ) => store.setUnread );

	const client = useMemo( () => new OverviewClient( { endpoint, nonce } ), [ endpoint, nonce ] );

	const [ overview, setOverview ] = useState< CrmOverview | null >( null );
	const [ loadingOverview, setLoadingOverview ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const [ reloadToken, setReloadToken ] = useState( 0 );

	useEffect( () => {
		if ( ! endpoint ) {
			return;
		}

		const controller = new AbortController();
		setLoadingOverview( true );
		setError( null );

		client
			.get( controller.signal )
			.then( ( data ) => {
				setOverview( data );
				setUnread( data.unread );
				setLoadingOverview( false );
			} )
			.catch( ( err: unknown ) => {
				if ( err instanceof Error && err.name === 'AbortError' ) {
					return;
				}

				setError( err instanceof Error ? err.message : __( 'Failed to load the CRM overview.', 'nvoos-pro-spa' ) );
				setLoadingOverview( false );
			} );

		return () => controller.abort();
	}, [ client, endpoint, reloadToken, setUnread ] );

	if ( loading ) {
		return (
			<div className="nvoos-pro-spa-page nvoos-pro-spa-page--loading" aria-busy="true">
				<h2 className="nvoos-pro-spa-page__title">{ __( 'CRM home', 'nvoos-pro-spa' ) }</h2>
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
				<h2 className="nvoos-pro-spa-page__title">{ __( 'CRM home', 'nvoos-pro-spa' ) }</h2>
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
				message={ __(
					'The CRM toolkit is not enabled on this site, so the cockpit has nothing to summarize.',
					'nvoos-pro-spa'
				) }
				hint={ __( 'Enable the CRM Toolkit in NV oOS → Settings → Pro Toolkits.', 'nvoos-pro-spa' ) }
			/>
		);
	}

	return (
		<>
			<header className="nvoos-pro-spa-tools-page__header">
				<div>
					<h2 className="nvoos-pro-spa-page__title">{ __( 'CRM home', 'nvoos-pro-spa' ) }</h2>
					<p className="nvoos-pro-spa-page__subtitle">
						{ __( 'What needs attention right now.', 'nvoos-pro-spa' ) }
					</p>
				</div>
				<Link className="nvoos-pro-spa-page__retry" to="/crm/insights">
					{ __( 'View insights', 'nvoos-pro-spa' ) }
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

			{ loadingOverview && ! overview ? (
				<div className="nvoos-pro-spa-page__loader" role="status" aria-busy="true">
					<span className="nvoos-pro-spa-page__spinner" />
					{ __( 'Loading…', 'nvoos-pro-spa' ) }
				</div>
			) : null }

			{ overview ? (
				<>
					<OverviewCards
						overview={ overview }
						onShowTasks={ () => {
							document
								.getElementById( 'crm-due-tasks' )
								?.scrollIntoView( { behavior: 'smooth', block: 'start' } );
						} }
					/>

					<section
						id="crm-due-tasks"
						className="nvoos-pro-spa-crm-section"
						aria-labelledby="crm-due-tasks-title"
					>
						<h3 id="crm-due-tasks-title" className="nvoos-pro-spa-crm-section__title">
							{ __( 'Due tasks', 'nvoos-pro-spa' ) }
						</h3>
						{ overview.tasks.items.length > 0 ? (
							<ul className="nvoos-pro-spa-crm-list">
								{ overview.tasks.items.map( ( task ) => (
									<li key={ task.id } className="nvoos-pro-spa-crm-list__item">
										<span>
											{ task.contact_id > 0 ? (
												<Link to={ `/crm/contacts/${ task.contact_id }` }>
													{ task.title }
												</Link>
											) : (
												task.title
											) }
										</span>
										<span className="nvoos-pro-spa-crm-list__meta">
											{ task.overdue
												? sprintf(
														/* translators: %s: due date. */
														__( 'Overdue — %s', 'nvoos-pro-spa' ),
														task.due
												  )
												: sprintf(
														/* translators: %s: due date. */
														__( 'Due %s', 'nvoos-pro-spa' ),
														task.due
												  ) }
										</span>
									</li>
								) ) }
							</ul>
						) : (
							<p className="nvoos-pro-spa-crm-section__empty">
								{ __( 'No tasks are due in this window.', 'nvoos-pro-spa' ) }
							</p>
						) }
					</section>

					<section className="nvoos-pro-spa-crm-section" aria-labelledby="crm-attention-title">
						<h3 id="crm-attention-title" className="nvoos-pro-spa-crm-section__title">
							{ __( 'Campaigns needing attention', 'nvoos-pro-spa' ) }
						</h3>
						{ overview.campaigns.attention.length > 0 ? (
							<ul className="nvoos-pro-spa-crm-list">
								{ overview.campaigns.attention.map( ( campaign ) => (
									<li key={ campaign.id } className="nvoos-pro-spa-crm-list__item">
										<Link to={ `/crm/campaigns/${ campaign.id }` }>{ campaign.name }</Link>
										<span className="nvoos-pro-spa-crm-list__meta">
											{ sprintf(
												/* translators: 1: campaign status, 2: failed count. */
												__( '%1$s · %2$d failed', 'nvoos-pro-spa' ),
												campaign.status,
												campaign.failed
											) }
										</span>
									</li>
								) ) }
							</ul>
						) : (
							<p className="nvoos-pro-spa-crm-section__empty">
								{ __( 'No campaign failures recorded.', 'nvoos-pro-spa' ) }
							</p>
						) }
					</section>

					<section className="nvoos-pro-spa-crm-section" aria-labelledby="crm-stalled-title">
						<h3 id="crm-stalled-title" className="nvoos-pro-spa-crm-section__title">
							{ __( 'Stalled deals', 'nvoos-pro-spa' ) }
						</h3>
						{ overview.deals.stale_items.length > 0 ? (
							<ul className="nvoos-pro-spa-crm-list">
								{ overview.deals.stale_items.map( ( deal ) => (
									<li key={ deal.id } className="nvoos-pro-spa-crm-list__item">
										<Link to={ `/crm/deals/${ deal.id }` }>{ deal.title }</Link>
										<span className="nvoos-pro-spa-crm-list__meta">
											{ sprintf(
												/* translators: 1: stage, 2: days unchanged, 3: amount. */
												__( '%1$s · %2$d days · %3$s', 'nvoos-pro-spa' ),
												deal.stage,
												deal.unchanged_for_days,
												formatNumber( deal.amount )
											) }
										</span>
									</li>
								) ) }
							</ul>
						) : (
							<p className="nvoos-pro-spa-crm-section__empty">
								{ __( 'Every open deal has moved recently.', 'nvoos-pro-spa' ) }
							</p>
						) }
					</section>

					<section className="nvoos-pro-spa-crm-section" aria-labelledby="crm-recent-title">
						<h3 id="crm-recent-title" className="nvoos-pro-spa-crm-section__title">
							{ __( 'Recent activity', 'nvoos-pro-spa' ) }
						</h3>
						{ overview.recent.length > 0 ? (
							<ul className="nvoos-pro-spa-crm-list">
								{ overview.recent.map( ( entry ) => (
									<li key={ entry.id } className="nvoos-pro-spa-crm-list__item">
										<span>
											{ entry.contact_id > 0 ? (
												<Link to={ `/crm/contacts/${ entry.contact_id }` }>
													{ entry.summary || entry.contact_name }
												</Link>
											) : (
												entry.summary
											) }
											{ entry.contact_id > 0 && entry.contact_name ? (
												<span className="nvoos-pro-spa-crm-list__meta">
													{ ' · ' }
													{ entry.contact_name }
												</span>
											) : null }
										</span>
										<span className="nvoos-pro-spa-crm-list__meta">
											{ entry.type } · { formatDate( entry.occurred_at ) }
										</span>
									</li>
								) ) }
							</ul>
						) : (
							<p className="nvoos-pro-spa-crm-section__empty">
								{ __( 'No CRM activity yet.', 'nvoos-pro-spa' ) }
							</p>
						) }
					</section>
				</>
			) : null }
		</>
	);
}
