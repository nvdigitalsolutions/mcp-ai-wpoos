// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview TimelineList — the merged contact timeline (Proposal 195 S2).
 *
 * Renders one page of the core `TimelinePage` and appends older pages with an
 * explicit "Load more" button (cursor paging — no infinite scroll). The type,
 * channel and direction filters refetch from the first page; the Campaigns
 * and Notes tabs reuse the component with a fixed type.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { useEffect, useMemo, useState, type JSX } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { TimelineClient, type CrmTimelineEntry } from '../api/timeline';
import { formatDate } from '../format';

const TYPE_OPTIONS = [
	'',
	'email',
	'sms',
	'whatsapp',
	'dm',
	'call',
	'meeting',
	'note',
	'task',
	'sequence',
	'campaign',
	'stage',
	'consent',
	'deal',
] as const;

const CHANNEL_OPTIONS = [ '', 'email', 'sms', 'whatsapp', 'dm' ] as const;

const DIRECTION_OPTIONS = [ 'all', 'inbound', 'outbound', 'internal' ] as const;

export interface TimelineListProps {
	contactId: number;
	endpoint: string;
	nonce: string;
	/** Pin the type filter (Campaigns, Notes tabs). */
	fixedTypes?: string;
	/** Hide the filter row (pinned tabs). */
	showFilters?: boolean;
	emptyLabel?: string;
}

export function TimelineList( {
	contactId,
	endpoint,
	nonce,
	fixedTypes,
	showFilters = false,
	emptyLabel,
}: TimelineListProps ): JSX.Element {
	const client = useMemo( () => new TimelineClient( { endpoint, nonce } ), [ endpoint, nonce ] );

	const [ entries, setEntries ] = useState< CrmTimelineEntry[] >( [] );
	const [ nextCursor, setNextCursor ] = useState< string | null >( null );
	const [ typeFilter, setTypeFilter ] = useState( '' );
	const [ channel, setChannel ] = useState( '' );
	const [ direction, setDirection ] = useState( 'all' );
	const [ loading, setLoading ] = useState( false );
	const [ loadingMore, setLoadingMore ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const [ sourceErrors, setSourceErrors ] = useState< Record< string, string > >( {} );
	const [ reloadToken, setReloadToken ] = useState( 0 );

	const effectiveTypes = fixedTypes ?? typeFilter;

	useEffect( () => {
		if ( ! endpoint || contactId <= 0 ) {
			return;
		}
		const controller = new AbortController();
		setLoading( true );
		setError( null );
		client
			.get( contactId, {
				types: effectiveTypes,
				channels: channel,
				direction,
				limit: 50,
				signal: controller.signal,
			} )
			.then( ( page ) => {
				setEntries( page.entries );
				setNextCursor( page.next_cursor );
				setSourceErrors( page.source_errors );
				setLoading( false );
			} )
			.catch( ( err: unknown ) => {
				if ( err instanceof Error && err.name === 'AbortError' ) {
					return;
				}
				setError( err instanceof Error ? err.message : __( 'Failed to load the timeline.', 'nvoos-pro-spa' ) );
				setLoading( false );
			} );

		return () => controller.abort();
	}, [ client, endpoint, contactId, effectiveTypes, channel, direction, reloadToken ] );

	const loadMore = (): void => {
		if ( ! nextCursor || loadingMore ) {
			return;
		}
		setLoadingMore( true );
		client
			.get( contactId, {
				types: effectiveTypes,
				channels: channel,
				direction,
				cursor: nextCursor,
				limit: 50,
			} )
			.then( ( page ) => {
				setEntries( ( current ) => [ ...current, ...page.entries ] );
				setNextCursor( page.next_cursor );
				setSourceErrors( page.source_errors );
				setLoadingMore( false );
			} )
			.catch( ( err: unknown ) => {
				setError( err instanceof Error ? err.message : __( 'Failed to load more timeline entries.', 'nvoos-pro-spa' ) );
				setLoadingMore( false );
			} );
	};

	const sourceErrorList = Object.entries( sourceErrors );

	return (
		<section aria-label={ __( 'Contact timeline', 'nvoos-pro-spa' ) }>
			{ showFilters ? (
				<div className="nvoos-pro-spa-crm-timeline__filters">
					<label className="nvoos-pro-spa-records-search__label">
						{ __( 'Type', 'nvoos-pro-spa' ) }
						{ ' ' }
						<select
							className="nvoos-pro-spa-records-search__input"
							value={ typeFilter }
							onChange={ ( event ) => setTypeFilter( event.target.value ) }
						>
							{ TYPE_OPTIONS.map( ( type ) => (
								<option key={ type } value={ type }>
									{ type === '' ? __( 'All types', 'nvoos-pro-spa' ) : type }
								</option>
							) ) }
						</select>
					</label>
					<label className="nvoos-pro-spa-records-search__label">
						{ __( 'Channel', 'nvoos-pro-spa' ) }
						{ ' ' }
						<select
							className="nvoos-pro-spa-records-search__input"
							value={ channel }
							onChange={ ( event ) => setChannel( event.target.value ) }
						>
							{ CHANNEL_OPTIONS.map( ( option ) => (
								<option key={ option } value={ option }>
									{ option === '' ? __( 'All channels', 'nvoos-pro-spa' ) : option }
								</option>
							) ) }
						</select>
					</label>
					<label className="nvoos-pro-spa-records-search__label">
						{ __( 'Direction', 'nvoos-pro-spa' ) }
						{ ' ' }
						<select
							className="nvoos-pro-spa-records-search__input"
							value={ direction }
							onChange={ ( event ) => setDirection( event.target.value ) }
						>
							{ DIRECTION_OPTIONS.map( ( option ) => (
								<option key={ option } value={ option }>
									{ option }
								</option>
							) ) }
						</select>
					</label>
				</div>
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

			{ sourceErrorList.length > 0 ? (
				<p className="nvoos-pro-spa-page__subtitle">
					{ sprintf(
						/* translators: %s: comma-separated source names */
						__( 'Some timeline sources failed: %s', 'nvoos-pro-spa' ),
						sourceErrorList.map( ( [ source ] ) => source ).join( ', ' )
					) }
				</p>
			) : null }

			{ loading && entries.length === 0 ? (
				<p className="nvoos-pro-spa-tools-page__empty" role="status">
					{ __( 'Loading the timeline…', 'nvoos-pro-spa' ) }
				</p>
			) : entries.length === 0 ? (
				<p className="nvoos-pro-spa-tools-page__empty" role="status">
					{ emptyLabel ?? __( 'No history recorded yet.', 'nvoos-pro-spa' ) }
				</p>
			) : (
				<ol className="nvoos-pro-spa-crm-timeline">
					{ entries.map( ( entry ) => (
						<li key={ `${ entry.source }-${ entry.id }` } className="nvoos-pro-spa-crm-timeline__entry">
							<div className="nvoos-pro-spa-crm-timeline__head">
								<span className="nvoos-pro-spa-tools-list__badge">{ entry.type }</span>
								<span className="nvoos-pro-spa-crm-timeline__summary">
									{ entry.summary || __( '(no summary)', 'nvoos-pro-spa' ) }
								</span>
								<span className="nvoos-pro-spa-crm-timeline__at">{ formatDate( entry.occurred_at ) }</span>
							</div>
							{ entry.body_excerpt ? (
								<p className="nvoos-pro-spa-crm-timeline__body">{ entry.body_excerpt }</p>
							) : null }
							<p className="nvoos-pro-spa-crm-timeline__meta">
								{ [ entry.direction, entry.channel, entry.source ].filter( Boolean ).join( ' · ' ) }
							</p>
						</li>
					) ) }
				</ol>
			) }

			{ nextCursor && ! loading ? (
				<button
					type="button"
					className="nvoos-pro-spa-page__retry"
					disabled={ loadingMore }
					onClick={ loadMore }
				>
					{ loadingMore ? __( 'Loading…', 'nvoos-pro-spa' ) : __( 'Load more', 'nvoos-pro-spa' ) }
				</button>
			) : null }
		</section>
	);
}
