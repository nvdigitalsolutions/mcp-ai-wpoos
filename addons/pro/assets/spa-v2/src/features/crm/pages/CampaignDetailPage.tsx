// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview CampaignDetailPage — one campaign, its legal transitions and its results
 * (Proposal 195 S4).
 *
 * Scheduling is disabled with the server's reason when the campaign runner is
 * absent, because a scheduled campaign would never execute.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { useEffect, useMemo, useState, type JSX } from 'react';
import { Link, useParams } from 'react-router-dom';
import { __, sprintf } from '@wordpress/i18n';
import { useBootstrap } from '../../../hooks/useBootstrap';
import { useUIStore } from '../../../stores/uiStore';
import { CapabilityNotice } from '../../../components/shared/CapabilityNotice';
import {
	CampaignsClient,
	CAMPAIGN_TRANSITIONS,
	type CrmCampaign,
	type CrmCampaignCapabilities,
	type CrmCampaignResults,
} from '../api/campaigns';
import { CampaignResults } from '../components/CampaignResults';
import { formatDate } from '../format';

const ACTION_LABELS: Record< string, string > = {
	scheduled: __( 'Schedule', 'nvoos-pro-spa' ),
	running: __( 'Start', 'nvoos-pro-spa' ),
	paused: __( 'Pause', 'nvoos-pro-spa' ),
	completed: __( 'Complete', 'nvoos-pro-spa' ),
	cancelled: __( 'Cancel', 'nvoos-pro-spa' ),
};

export function CampaignDetailPage(): JSX.Element {
	const { id } = useParams< { id: string } >();
	const campaignId = id ?? '';

	const { runtime, loading: bootstrapLoading } = useBootstrap();
	const endpoint = runtime?.endpoints.crm ?? '';
	const nonce = runtime?.nonce ?? '';
	const addToast = useUIStore( ( store ) => store.addToast );

	const client = useMemo( () => new CampaignsClient( { endpoint, nonce } ), [ endpoint, nonce ] );

	const [ campaign, setCampaign ] = useState< CrmCampaign | null >( null );
	const [ results, setResults ] = useState< CrmCampaignResults | null >( null );
	const [ capabilities, setCapabilities ] = useState< CrmCampaignCapabilities | null >( null );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const [ transitioning, setTransitioning ] = useState< string | null >( null );
	const [ reloadToken, setReloadToken ] = useState( 0 );

	useEffect( () => {
		if ( ! endpoint || '' === campaignId ) {
			return;
		}
		const controller = new AbortController();
		setLoading( true );
		setError( null );

		client
			.get( campaignId, controller.signal )
			.then( ( row ) => {
				if ( ! row ) {
					setError( __( 'Campaign not found.', 'nvoos-pro-spa' ) );
				}
				setCampaign( row );
				setLoading( false );
			} )
			.catch( ( err: unknown ) => {
				if ( err instanceof Error && err.name === 'AbortError' ) {
					return;
				}
				setError( err instanceof Error ? err.message : __( 'Failed to load the campaign.', 'nvoos-pro-spa' ) );
				setLoading( false );
			} );

		client
			.performance( campaignId, { includeSnapshot: true, signal: controller.signal } )
			.then( setResults )
			.catch( () => setResults( null ) );

		client
			.capabilities( controller.signal )
			.then( setCapabilities )
			.catch( () => setCapabilities( null ) );

		return () => controller.abort();
	}, [ client, endpoint, campaignId, reloadToken ] );

	const transitions = campaign ? CAMPAIGN_TRANSITIONS[ campaign.status ] ?? [] : [];

	const move = ( to: string ): void => {
		if ( ! campaign ) {
			return;
		}
		setTransitioning( to );
		client
			.transition( campaign.id, to )
			.then( ( updated ) => {
				setCampaign( updated );
				setTransitioning( null );
				addToast(
					sprintf(
						/* translators: %s: campaign state */
						__( 'Campaign is now %s.', 'nvoos-pro-spa' ),
						updated.status
					),
					'success'
				);
				setReloadToken( ( token ) => token + 1 );
			} )
			.catch( ( err: unknown ) => {
				setTransitioning( null );
				addToast(
					err instanceof Error ? err.message : __( 'Failed to move the campaign.', 'nvoos-pro-spa' ),
					'error'
				);
			} );
	};

	const schedulingBlocked = capabilities ? ! capabilities.scheduling : false;

	if ( bootstrapLoading ) {
		return (
			<p className="nvoos-pro-spa-tools-page__empty" role="status">
				{ __( 'Loading…', 'nvoos-pro-spa' ) }
			</p>
		);
	}

	if ( ! endpoint ) {
		return (
			<CapabilityNotice
				title={ __( 'Campaign unavailable', 'nvoos-pro-spa' ) }
				message={ __( 'The CRM endpoint is not exposed by this site.', 'nvoos-pro-spa' ) }
			/>
		);
	}

	return (
		<section aria-label={ __( 'Campaign detail', 'nvoos-pro-spa' ) }>
			<p>
				<Link to="/crm/campaigns">{ __( '← Back to campaigns', 'nvoos-pro-spa' ) }</Link>
			</p>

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

			{ loading && ! campaign ? (
				<p className="nvoos-pro-spa-tools-page__empty" role="status">
					{ __( 'Loading the campaign…', 'nvoos-pro-spa' ) }
				</p>
			) : null }

			{ campaign ? (
				<>
					<header className="nvoos-pro-spa-crm-detail__header">
						<h3 className="nvoos-pro-spa-crm-detail__title">{ campaign.name }</h3>
						<span className="nvoos-pro-spa-tools-list__badge">{ campaign.status }</span>
					</header>

					<dl className="nvoos-pro-spa-crm-detail__grid">
						<dt>{ __( 'Segment', 'nvoos-pro-spa' ) }</dt>
						<dd>{ campaign.segment_id || '—' }</dd>
						<dt>{ __( 'Channels', 'nvoos-pro-spa' ) }</dt>
						<dd>{ campaign.channels.join( ', ' ) || '—' }</dd>
						<dt>{ __( 'Subject', 'nvoos-pro-spa' ) }</dt>
						<dd>{ campaign.subject || '—' }</dd>
						<dt>{ __( 'Scheduled', 'nvoos-pro-spa' ) }</dt>
						<dd>{ campaign.scheduled_at ? formatDate( campaign.scheduled_at ) : '—' }</dd>
					</dl>

					{ campaign.body ? <p className="nvoos-pro-spa-crm-thread__body">{ campaign.body }</p> : null }

					<div className="nvoos-pro-spa-crm-actions">
						{ transitions.map( ( to ) => {
							const blocked = 'scheduled' === to && schedulingBlocked;

							return (
								<button
									key={ to }
									type="button"
									className="nvoos-pro-spa-page__retry"
									disabled={ blocked || transitioning !== null }
									title={ blocked && capabilities ? capabilities.reason : undefined }
									onClick={ () => move( to ) }
								>
									{ transitioning === to
										? __( 'Working…', 'nvoos-pro-spa' )
										: ACTION_LABELS[ to ] ?? to }
								</button>
							);
						} ) }
					</div>

					{ schedulingBlocked && capabilities ? (
						<p className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--warning" role="status">
							{ capabilities.reason || __( 'Scheduling is unavailable on this site.', 'nvoos-pro-spa' ) }
						</p>
					) : null }

					<h4>{ __( 'Results', 'nvoos-pro-spa' ) }</h4>
					<CampaignResults results={ results } />
				</>
			) : null }
		</section>
	);
}
