// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview DealsPage — the CRM deal pipeline (Proposal 195 S1).
 *
 * Two views over `GET /crm/deals`: the board (columns per stage) and the
 * list. Stage moves go through `POST /crm/deals/{id}/stage`, which delegates
 * to the canonical Move Deal Stage tool; the board updates optimistically and
 * rolls back on failure.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { useEffect, useMemo, useState, type JSX } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { __, sprintf } from '@wordpress/i18n';
import { useBootstrap } from '../../../hooks/useBootstrap';
import { useUIStore } from '../../../stores/uiStore';
import {
	DataTable,
	type DataTableColumn,
	type DataTableRow,
} from '../../../components/shared/DataTable';
import { Pagination } from '../../../components/shared/Pagination';
import { CapabilityNotice } from '../../../components/shared/CapabilityNotice';
import { DealsClient, type CrmDeal } from '../api/deals';
import { CRM_PER_PAGE, formatMoney } from '../api/crmShared';
import { CRM_STAGES, crmStageLabel } from '../stages';
import { formatDate, formatProbability } from '../format';
import { DealBoard } from '../components/DealBoard';
import { StageBadge } from '../components/StageBadge';

/** The board shows the first 100 deals; the list paginates the rest. */
const BOARD_LIMIT = 100;

type ViewMode = 'board' | 'list';

export function DealsPage(): JSX.Element {
	const { runtime, loading: bootstrapLoading } = useBootstrap();
	const endpoint = runtime?.endpoints.crm ?? '';
	const nonce = runtime?.nonce ?? '';
	const addToast = useUIStore( ( store ) => store.addToast );

	const client = useMemo( () => new DealsClient( { endpoint, nonce } ), [ endpoint, nonce ] );

	const [ view, setView ] = useState< ViewMode >( 'board' );
	const [ params, setParams ] = useSearchParams();
	const dealFilter = params.get( 'view' ) ?? '';
	const staleDays = Math.max( 1, Number( params.get( 'stale_days' ) ?? 14 ) || 14 );
	const [ search, setSearch ] = useState( '' );
	const [ appliedSearch, setAppliedSearch ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ perPage, setPerPage ] = useState( CRM_PER_PAGE );
	const [ deals, setDeals ] = useState< CrmDeal[] >( [] );
	const [ total, setTotal ] = useState( 0 );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const [ reloadToken, setReloadToken ] = useState( 0 );
	const [ movingId, setMovingId ] = useState< number | null >( null );
	const [ announcement, setAnnouncement ] = useState( '' );
	const [ pipelineStages, setPipelineStages ] = useState< string[] >( [] );

	const effectivePerPage = view === 'board' ? BOARD_LIMIT : perPage;
	const effectivePage = view === 'board' ? 1 : page;

	// A filtered view is a new list; never keep the old page number.
	useEffect( () => {
		setPage( 1 );
	}, [ dealFilter, staleDays ] );

	useEffect( () => {
		if ( ! endpoint ) {
			return;
		}
		const controller = new AbortController();
		setLoading( true );
		setError( null );
		client
			.list( {
				search: appliedSearch,
				page: effectivePage,
				perPage: effectivePerPage,
				view: 'open' === dealFilter || 'stale' === dealFilter ? dealFilter : undefined,
				staleDays: 'stale' === dealFilter ? staleDays : undefined,
				signal: controller.signal,
			} )
			.then( ( envelope ) => {
				setDeals( envelope.items );
				setTotal( envelope.total );
				setLoading( false );
			} )
			.catch( ( err: unknown ) => {
				if ( err instanceof Error && err.name === 'AbortError' ) {
					return;
				}
				setError( err instanceof Error ? err.message : __( 'Failed to load deals.', 'nvoos-pro-spa' ) );
				setLoading( false );
			} );

		return () => controller.abort();
	}, [ client, endpoint, appliedSearch, effectivePage, effectivePerPage, reloadToken, dealFilter, staleDays ] );

	// The server owns the stage catalogue; the static table is the fallback
	// so the board labels never wait on a second request.
	useEffect( () => {
		if ( ! endpoint ) {
			return;
		}
		const controller = new AbortController();
		client
			.pipeline( controller.signal )
			.then( ( rows ) => {
				const stageSlugs = rows.map( ( row ) => row.stage ).filter( Boolean );
				if ( stageSlugs.length > 0 ) {
					setPipelineStages( stageSlugs );
				}
			} )
			.catch( () => {
				// The static catalogue already rendered; nothing to do.
			} );

		return () => controller.abort();
	}, [ client, endpoint, reloadToken ] );

	const stages = useMemo( () => {
		const base = pipelineStages.length > 0 ? pipelineStages : CRM_STAGES.map( ( stage ) => stage.slug );
		const extras = deals
			.map( ( deal ) => deal.stage )
			.filter( ( stage ) => stage !== '' && ! base.includes( stage ) );

		return [ ...base, ...Array.from( new Set( extras ) ) ];
	}, [ pipelineStages, deals ] );

	const moveDeal = ( dealId: number, stage: string ): void => {
		const previous = deals.find( ( deal ) => deal.id === dealId );
		if ( !previous || previous.stage === stage ) {
			return;
		}

		setMovingId( dealId );
		setDeals( ( current ) =>
			current.map( ( deal ) => ( deal.id === dealId ? { ...deal, stage } : deal ) )
		);

		client
			.moveStage( dealId, stage )
			.then( ( updated ) => {
				setDeals( ( current ) =>
					current.map( ( deal ) => ( deal.id === dealId ? updated : deal ) )
				);
				setMovingId( null );
				setAnnouncement(
					sprintf(
						/* translators: %1$s: deal title, %2$s: stage label */
						__( '%1$s moved to %2$s.', 'nvoos-pro-spa' ),
						updated.title,
						crmStageLabel( updated.stage )
					)
				);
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
				// Roll the optimistic move back so the board never shows a
				// stage the server rejected.
				setDeals( ( current ) =>
					current.map( ( deal ) => ( deal.id === dealId ? previous : deal ) )
				);
				setMovingId( null );
				addToast(
					err instanceof Error ? err.message : __( 'Failed to move the deal.', 'nvoos-pro-spa' ),
					'error'
				);
			} );
	};

	const columns = useMemo< DataTableColumn[] >(
		() => [
			{ key: 'title', label: __( 'Deal', 'nvoos-pro-spa' ), width: 'minmax(200px, 1.2fr)' },
			{ key: 'amount', label: __( 'Amount', 'nvoos-pro-spa' ), className: 'nvoos-pro-spa-tools-list__cell--num', width: '130px' },
			{ key: 'stage', label: __( 'Stage', 'nvoos-pro-spa' ), width: '160px' },
			{ key: 'probability', label: __( 'Probability', 'nvoos-pro-spa' ), className: 'nvoos-pro-spa-tools-list__cell--num', width: '110px' },
			{ key: 'close', label: __( 'Close date', 'nvoos-pro-spa' ), width: '150px' },
		],
		[]
	);

	const rows = useMemo< DataTableRow[] >(
		() =>
			deals.map( ( deal ) => ( {
				id: deal.id,
				cells: [
					<Link className="nvoos-pro-spa-tools-list__name" to={ `/crm/deals/${ deal.id }` }>
						{ deal.title || sprintf(
							/* translators: %d: deal id */
							__( 'Deal #%d', 'nvoos-pro-spa' ),
							deal.id
						) }
					</Link>,
					formatMoney( deal.amount, deal.currency ),
					<StageBadge stage={ deal.stage } />,
					formatProbability( deal.probability ),
					formatDate( deal.close_date ),
				],
			} ) ),
		[ deals ]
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
				title={ __( 'Deals unavailable', 'nvoos-pro-spa' ) }
				message={ __( 'The CRM endpoint is not exposed by this site.', 'nvoos-pro-spa' ) }
			/>
		);
	}

	return (
		<section aria-label={ __( 'Deals', 'nvoos-pro-spa' ) }>
			{ 'open' === dealFilter || 'stale' === dealFilter ? (
				<div className="nvoos-pro-spa-crm-banner" role="status">
					<span>
						{ 'open' === dealFilter
							? __( 'Showing open deals only.', 'nvoos-pro-spa' )
							: sprintf(
									/* translators: %d: days without a stage change. */
									__( 'Showing deals unchanged for %d+ days.', 'nvoos-pro-spa' ),
									staleDays
							  ) }
					</span>
					<button
						type="button"
						className="nvoos-pro-spa-page__retry"
						onClick={ () => {
							const next = new URLSearchParams( params );
							next.delete( 'view' );
							next.delete( 'stale_days' );
							setParams( next );
						} }
					>
						{ __( 'Show all deals', 'nvoos-pro-spa' ) }
					</button>
				</div>
			) : null }

			<div className="nvoos-pro-spa-crm-toolbar">
				<form
					className="nvoos-pro-spa-records-search"
					onSubmit={ ( event ) => {
						event.preventDefault();
						setPage( 1 );
						setAppliedSearch( search );
					} }
				>
					<label className="nvoos-pro-spa-records-search__label" htmlFor="crm-deals-search">
						{ __( 'Search deals', 'nvoos-pro-spa' ) }
					</label>
					<input
						id="crm-deals-search"
						type="search"
						className="nvoos-pro-spa-records-search__input"
						value={ search }
						onChange={ ( event ) => setSearch( event.target.value ) }
					/>
					<button type="submit" className="nvoos-pro-spa-page__retry" disabled={ loading }>
						{ loading ? __( 'Loading…', 'nvoos-pro-spa' ) : __( 'Search', 'nvoos-pro-spa' ) }
					</button>
				</form>

				<div className="nvoos-pro-spa-crm-viewtoggle" role="group" aria-label={ __( 'Deal view', 'nvoos-pro-spa' ) }>
					<button
						type="button"
						className="nvoos-pro-spa-page__retry"
						aria-pressed={ view === 'board' }
						onClick={ () => setView( 'board' ) }
					>
						{ __( 'Board', 'nvoos-pro-spa' ) }
					</button>
					<button
						type="button"
						className="nvoos-pro-spa-page__retry"
						aria-pressed={ view === 'list' }
						onClick={ () => setView( 'list' ) }
					>
						{ __( 'List', 'nvoos-pro-spa' ) }
					</button>
				</div>
			</div>

			<p className="nvoos-pro-spa-sr-only" role="status" aria-live="polite">
				{ announcement }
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

			{ view === 'board' ? (
				<>
					{ loading && deals.length === 0 ? (
						<p className="nvoos-pro-spa-tools-page__empty" role="status">
							{ __( 'Loading deals…', 'nvoos-pro-spa' ) }
						</p>
					) : (
						<DealBoard
							stages={ stages }
							deals={ deals }
							busyDealId={ movingId }
							onMove={ moveDeal }
						/>
					) }
					{ total > deals.length ? (
						<p className="nvoos-pro-spa-page__subtitle">
							{ sprintf(
								/* translators: %1$d: deals on the board, %2$d: total deals */
								__( 'Showing the first %1$d of %2$d deals. Switch to the list for the rest.', 'nvoos-pro-spa' ),
								deals.length,
								total
							) }
						</p>
					) : null }
				</>
			) : (
				<DataTable
					columns={ columns }
					rows={ rows }
					caption={ __( 'Deals', 'nvoos-pro-spa' ) }
					busy={ loading }
					empty={ __( 'No deals found.', 'nvoos-pro-spa' ) }
					footer={
						<Pagination
							page={ page }
							perPage={ perPage }
							total={ total }
							itemLabel={ __( 'deals', 'nvoos-pro-spa' ) }
							label={ __( 'Deals pagination', 'nvoos-pro-spa' ) }
							busy={ loading }
							onPageChange={ setPage }
							onPerPageChange={ ( next ) => {
								setPerPage( next );
								setPage( 1 );
							} }
						/>
					}
				/>
			) }
		</section>
	);
}
