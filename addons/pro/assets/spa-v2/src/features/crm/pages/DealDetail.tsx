// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview DealDetail — one deal's record and stage history (Proposal 195 S1).
 *
 * The write control is the same "Move to…" select as the board, so the
 * keyboard path is identical on both surfaces.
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
import { DealsClient, type CrmDeal } from '../api/deals';
import { formatMoney } from '../api/crmShared';
import { CRM_STAGES, crmStageLabel } from '../stages';
import { formatDate, formatProbability } from '../format';
import { StageBadge } from '../components/StageBadge';

export function DealDetail(): JSX.Element {
	const { id } = useParams< { id: string } >();
	const dealId = Number.parseInt( id ?? '', 10 );

	const { runtime, loading: bootstrapLoading } = useBootstrap();
	const endpoint = runtime?.endpoints.crm ?? '';
	const nonce = runtime?.nonce ?? '';
	const addToast = useUIStore( ( store ) => store.addToast );

	const client = useMemo( () => new DealsClient( { endpoint, nonce } ), [ endpoint, nonce ] );

	const [ deal, setDeal ] = useState< CrmDeal | null >( null );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const [ reloadToken, setReloadToken ] = useState( 0 );
	const [ moving, setMoving ] = useState( false );

	useEffect( () => {
		if ( ! endpoint || ! Number.isFinite( dealId ) || dealId <= 0 ) {
			return;
		}
		const controller = new AbortController();
		setLoading( true );
		setError( null );
		client
			.get( dealId, controller.signal )
			.then( ( row ) => {
				if ( ! row ) {
					setError( __( 'Deal not found.', 'nvoos-pro-spa' ) );
				}
				setDeal( row );
				setLoading( false );
			} )
			.catch( ( err: unknown ) => {
				if ( err instanceof Error && err.name === 'AbortError' ) {
					return;
				}
				setError( err instanceof Error ? err.message : __( 'Failed to load the deal.', 'nvoos-pro-spa' ) );
				setLoading( false );
			} );

		return () => controller.abort();
	}, [ client, endpoint, dealId, reloadToken ] );

	const moveDeal = ( stage: string ): void => {
		if ( ! deal || deal.stage === stage || moving ) {
			return;
		}
		setMoving( true );
		client
			.moveStage( deal.id, stage )
			.then( ( updated ) => {
				setDeal( updated );
				setMoving( false );
				addToast(
					sprintf(
						/* translators: %s: stage label */
						__( 'Deal moved to %s.', 'nvoos-pro-spa' ),
						crmStageLabel( updated.stage )
					),
					'success'
				);
			} )
			.catch( ( err: unknown ) => {
				setMoving( false );
				addToast(
					err instanceof Error ? err.message : __( 'Failed to move the deal.', 'nvoos-pro-spa' ),
					'error'
				);
			} );
	};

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
				title={ __( 'Deal unavailable', 'nvoos-pro-spa' ) }
				message={ __( 'The CRM endpoint is not exposed by this site.', 'nvoos-pro-spa' ) }
			/>
		);
	}

	if ( ! Number.isFinite( dealId ) || dealId <= 0 ) {
		return (
			<CapabilityNotice
				title={ __( 'Deal not found', 'nvoos-pro-spa' ) }
				message={ __( 'The requested deal id is not valid.', 'nvoos-pro-spa' ) }
			/>
		);
	}

	return (
		<section aria-label={ __( 'Deal detail', 'nvoos-pro-spa' ) }>
			<p>
				<Link to="/crm/deals">{ __( '← Back to deals', 'nvoos-pro-spa' ) }</Link>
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

			{ loading && ! deal ? (
				<p className="nvoos-pro-spa-tools-page__empty" role="status">
					{ __( 'Loading the deal…', 'nvoos-pro-spa' ) }
				</p>
			) : null }

			{ deal ? (
				<>
					<div className="nvoos-pro-spa-crm-detail__header">
						<h3 className="nvoos-pro-spa-crm-detail__title">
							{ deal.title || sprintf(
								/* translators: %d: deal id */
								__( 'Deal #%d', 'nvoos-pro-spa' ),
								deal.id
							) }
						</h3>
						<StageBadge stage={ deal.stage } />
					</div>

					<dl className="nvoos-pro-spa-crm-detail__grid">
						<dt>{ __( 'Amount', 'nvoos-pro-spa' ) }</dt>
						<dd>{ formatMoney( deal.amount, deal.currency ) }</dd>
						<dt>{ __( 'Probability', 'nvoos-pro-spa' ) }</dt>
						<dd>{ formatProbability( deal.probability ) }</dd>
						<dt>{ __( 'Expected close', 'nvoos-pro-spa' ) }</dt>
						<dd>{ formatDate( deal.close_date ) }</dd>
						<dt>{ __( 'Contact', 'nvoos-pro-spa' ) }</dt>
						<dd>
							{ deal.lead_id > 0 ? (
								<Link to={ `/crm/contacts/${ deal.lead_id }` }>#{ deal.lead_id }</Link>
							) : (
								'—'
							) }
						</dd>
						<dt>{ __( 'Owner', 'nvoos-pro-spa' ) }</dt>
						<dd>{ deal.owner_id > 0 ? `#${ deal.owner_id }` : '—' }</dd>
						<dt>{ __( 'Loss reason', 'nvoos-pro-spa' ) }</dt>
						<dd>{ deal.lost_reason || '—' }</dd>
					</dl>

					<label className="nvoos-pro-spa-crm-board__move" htmlFor="crm-deal-move">
						{ __( 'Move to stage', 'nvoos-pro-spa' ) }
					</label>
					<select
						id="crm-deal-move"
						className="nvoos-pro-spa-crm-board__select"
						value={ deal.stage }
						disabled={ moving }
						onChange={ ( event ) => moveDeal( event.target.value ) }
					>
						{ CRM_STAGES.map( ( stage ) => (
							<option key={ stage.slug } value={ stage.slug } disabled={ stage.slug === deal.stage }>
								{ stage.label }
							</option>
						) ) }
					</select>

					{ deal.notes ? (
						<>
							<h4>{ __( 'Notes', 'nvoos-pro-spa' ) }</h4>
							<p>{ deal.notes }</p>
						</>
					) : null }

					<h4>{ __( 'Stage history', 'nvoos-pro-spa' ) }</h4>
					{ deal.stage_history && deal.stage_history.length > 0 ? (
						<ol className="nvoos-pro-spa-crm-history">
							{ deal.stage_history.map( ( entry, index ) => (
								<li key={ `${ entry.at }-${ index }` } className="nvoos-pro-spa-crm-history__entry">
									<span className="nvoos-pro-spa-crm-history__at">{ formatDate( entry.at ) }</span>
									<span>
										{ crmStageLabel( entry.from || 'prospecting' ) }
										{ ' \u2192 ' }
										{ crmStageLabel( entry.to ) }
									</span>
									<span className="nvoos-pro-spa-tools-list__badge">{ entry.source }</span>
								</li>
							) ) }
						</ol>
					) : (
						<p className="nvoos-pro-spa-page__subtitle">
							{ __( 'No stage moves recorded yet.', 'nvoos-pro-spa' ) }
						</p>
					) }
				</>
			) : null }
		</section>
	);
}
