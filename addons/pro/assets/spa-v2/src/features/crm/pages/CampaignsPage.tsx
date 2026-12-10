// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview CampaignsPage — campaign list and the create/edit wizard (Proposal 195 S4).
 *
 * The list renders the attention filter and per-campaign counters; the
 * wizard saves drafts and the detail page owns state transitions.
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { useEffect, useMemo, useState, type JSX } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { __ } from '@wordpress/i18n';
import { useBootstrap } from '../../../hooks/useBootstrap';
import { useUIStore } from '../../../stores/uiStore';
import {
	DataTable,
	type DataTableColumn,
	type DataTableRow,
} from '../../../components/shared/DataTable';
import { CapabilityNotice } from '../../../components/shared/CapabilityNotice';
import {
	CampaignsClient,
	campaignFailed,
	campaignMatchesAttention,
	type CrmCampaign,
	type CrmCampaignSavePayload,
} from '../api/campaigns';
import { SegmentsClient, type CrmSegment } from '../api/segments';
import { CampaignWizard } from '../components/CampaignWizard';
import { formatDate } from '../format';

export function CampaignsPage(): JSX.Element {
	const { runtime, loading: bootstrapLoading } = useBootstrap();
	const endpoint = runtime?.endpoints.crm ?? '';
	const nonce = runtime?.nonce ?? '';
	const addToast = useUIStore( ( store ) => store.addToast );

	const campaignsClient = useMemo( () => new CampaignsClient( { endpoint, nonce } ), [ endpoint, nonce ] );
	const segmentsClient = useMemo( () => new SegmentsClient( { endpoint, nonce } ), [ endpoint, nonce ] );

	const [ campaigns, setCampaigns ] = useState< CrmCampaign[] >( [] );
	const [ params, setParams ] = useSearchParams();
	const attention = params.get( 'attention' ) ?? '';
	const visible = useMemo(
		() => campaigns.filter( ( campaign ) => campaignMatchesAttention( campaign, attention ) ),
		[ campaigns, attention ]
	);
	const [ segments, setSegments ] = useState< CrmSegment[] >( [] );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const [ reloadToken, setReloadToken ] = useState( 0 );
	const [ creating, setCreating ] = useState( false );
	const [ saving, setSaving ] = useState( false );

	useEffect( () => {
		if ( ! endpoint ) {
			return;
		}
		const controller = new AbortController();
		setLoading( true );
		setError( null );

		campaignsClient
			.list( controller.signal )
			.then( ( rows ) => {
				setCampaigns( rows );
				setLoading( false );
			} )
			.catch( ( err: unknown ) => {
				if ( err instanceof Error && err.name === 'AbortError' ) {
					return;
				}
				setError( err instanceof Error ? err.message : __( 'Failed to load campaigns.', 'nvoos-pro-spa' ) );
				setLoading( false );
			} );

		segmentsClient
			.list( controller.signal )
			.then( setSegments )
			.catch( () => setSegments( [] ) );

		return () => controller.abort();
	}, [ campaignsClient, segmentsClient, endpoint, reloadToken ] );

	const saveCampaign = ( payload: CrmCampaignSavePayload ): void => {
		setSaving( true );
		campaignsClient
			.save( payload )
			.then( () => {
				setSaving( false );
				setCreating( false );
				addToast( __( 'Campaign saved as a draft.', 'nvoos-pro-spa' ), 'success' );
				setReloadToken( ( token ) => token + 1 );
			} )
			.catch( ( err: unknown ) => {
				setSaving( false );
				addToast(
					err instanceof Error ? err.message : __( 'Failed to save the campaign.', 'nvoos-pro-spa' ),
					'error'
				);
			} );
	};

	const columns = useMemo< DataTableColumn[] >(
		() => [
			{ key: 'name', label: __( 'Campaign', 'nvoos-pro-spa' ), width: 'minmax(180px, 1fr)' },
			{ key: 'status', label: __( 'Status', 'nvoos-pro-spa' ), width: '120px' },
			{ key: 'segment', label: __( 'Segment', 'nvoos-pro-spa' ), width: '160px' },
			{ key: 'channels', label: __( 'Channels', 'nvoos-pro-spa' ), width: '160px' },
			{ key: 'scheduled', label: __( 'Scheduled', 'nvoos-pro-spa' ), width: '160px' },
			{ key: 'failed', label: __( 'Failures', 'nvoos-pro-spa' ), className: 'nvoos-pro-spa-tools-list__cell--num', width: '100px' },
		],
		[]
	);

	const rows = useMemo< DataTableRow[] >(
		() =>
			visible.map( ( campaign ) => ( {
				id: campaign.id,
				cells: [
					<Link className="nvoos-pro-spa-tools-list__name" to={ `/crm/campaigns/${ campaign.id }` }>
						{ campaign.name }
					</Link>,
					<span className="nvoos-pro-spa-tools-list__badge">{ campaign.status }</span>,
					campaign.segment_id || '—',
					campaign.channels.join( ', ' ) || '—',
					campaign.scheduled_at ? formatDate( campaign.scheduled_at ) : '—',
					campaignFailed( campaign ) > 0 ? (
						<span className="nvoos-pro-spa-tools-list__badge">{ campaignFailed( campaign ) }</span>
					) : (
						'—'
					),
				],
			} ) ),
		[ visible ]
	);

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
				title={ __( 'Campaigns unavailable', 'nvoos-pro-spa' ) }
				message={ __( 'The CRM endpoint is not exposed by this site.', 'nvoos-pro-spa' ) }
			/>
		);
	}

	return (
		<section aria-label={ __( 'Campaigns', 'nvoos-pro-spa' ) }>
			{ 'ready' === attention || 'failed' === attention ? (
				<div className="nvoos-pro-spa-crm-banner" role="status">
					<span>
						{ 'failed' === attention
							? __( 'Showing campaigns with failed sends.', 'nvoos-pro-spa' )
							: __( 'Showing campaigns ready to run.', 'nvoos-pro-spa' ) }
					</span>
					<button
						type="button"
						className="nvoos-pro-spa-page__retry"
						onClick={ () => {
							const next = new URLSearchParams( params );
							next.delete( 'attention' );
							setParams( next );
						} }
					>
						{ __( 'Show all campaigns', 'nvoos-pro-spa' ) }
					</button>
				</div>
			) : null }

			<div className="nvoos-pro-spa-crm-toolbar">
				<p className="nvoos-pro-spa-page__subtitle">
					{ __( 'One-off sends to a frozen audience. Scheduling runs server-side.', 'nvoos-pro-spa' ) }
				</p>
				<button
					type="button"
					className="nvoos-pro-spa-page__retry nvoos-pro-spa-page__retry--primary"
					onClick={ () => setCreating( true ) }
					disabled={ creating || segments.length === 0 }
					title={ segments.length === 0 ? __( 'Create a segment first.', 'nvoos-pro-spa' ) : undefined }
				>
					{ __( 'New campaign', 'nvoos-pro-spa' ) }
				</button>
			</div>

			{ segments.length === 0 ? (
				<p className="nvoos-pro-spa-page__subtitle">
					{ __( 'Create a segment before building a campaign.', 'nvoos-pro-spa' ) }
				</p>
			) : null }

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

			<DataTable
				columns={ columns }
				rows={ rows }
				caption={ __( 'Campaigns', 'nvoos-pro-spa' ) }
				busy={ loading }
				empty={
					'' === attention
						? __( 'No campaigns yet.', 'nvoos-pro-spa' )
						: __( 'No campaigns match this view.', 'nvoos-pro-spa' )
				}
			/>

			{ creating ? (
				<CampaignWizard
					segments={ segments }
					busy={ saving }
					onSave={ saveCampaign }
					onCancel={ () => setCreating( false ) }
				/>
			) : null }
		</section>
	);
}
