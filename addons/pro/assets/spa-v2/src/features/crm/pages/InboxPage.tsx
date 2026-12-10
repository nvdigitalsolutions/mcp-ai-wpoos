// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview InboxPage — the CRM operator queue (Proposal 195 S3).
 *
 * A conversation list grouped by contact + channel, with an inline thread for
 * the selected conversation. Unread counts come from the same per-user seen
 * state as the workspace badge, so the two can never disagree.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { useEffect, useMemo, useState, type JSX } from 'react';
import { Link } from 'react-router-dom';
import { __, sprintf } from '@wordpress/i18n';
import { useBootstrap } from '../../../hooks/useBootstrap';
import {
	DataTable,
	type DataTableColumn,
	type DataTableRow,
} from '../../../components/shared/DataTable';
import { Pagination } from '../../../components/shared/Pagination';
import { CapabilityNotice } from '../../../components/shared/CapabilityNotice';
import { ConversationsClient, type CrmConversation } from '../api/conversations';
import { formatDate } from '../format';
import { ConversationThread } from '../components/ConversationThread';
import { useCrmStore } from '../store';

const CHANNEL_OPTIONS = [ '', 'email', 'sms', 'whatsapp', 'dm' ] as const;

export function InboxPage(): JSX.Element {
	const { runtime, loading: bootstrapLoading } = useBootstrap();
	const endpoint = runtime?.endpoints.crm ?? '';
	const nonce = runtime?.nonce ?? '';

	const client = useMemo( () => new ConversationsClient( { endpoint, nonce } ), [ endpoint, nonce ] );
	const setBadgeUnread = useCrmStore( ( store ) => store.setUnread );

	const [ search, setSearch ] = useState( '' );
	const [ channel, setChannel ] = useState( '' );
	const [ appliedFilters, setAppliedFilters ] = useState( { search: '', channel: '' } );
	const [ page, setPage ] = useState( 1 );
	const [ perPage, setPerPage ] = useState( 50 );
	const [ conversations, setConversations ] = useState< CrmConversation[] >( [] );
	const [ total, setTotal ] = useState( 0 );
	const [ unread, setUnread ] = useState( 0 );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const [ reloadToken, setReloadToken ] = useState( 0 );
	const [ selected, setSelected ] = useState< CrmConversation | null >( null );

	useEffect( () => {
		if ( ! endpoint ) {
			return;
		}
		const controller = new AbortController();
		setLoading( true );
		setError( null );
		client
			.list( {
				search: appliedFilters.search,
				channel: appliedFilters.channel,
				page,
				perPage,
				signal: controller.signal,
			} )
			.then( ( data ) => {
				setConversations( data.items );
				setTotal( data.total );
				setUnread( data.unread );
				setLoading( false );
			} )
			.catch( ( err: unknown ) => {
				if ( err instanceof Error && err.name === 'AbortError' ) {
					return;
				}
				setError( err instanceof Error ? err.message : __( 'Failed to load the inbox.', 'nvoos-pro-spa' ) );
				setLoading( false );
			} );

		return () => controller.abort();
	}, [ client, endpoint, appliedFilters, page, perPage, reloadToken ] );

	const columns = useMemo< DataTableColumn[] >(
		() => [
			{ key: 'contact', label: __( 'Contact', 'nvoos-pro-spa' ), width: 'minmax(180px, 1fr)' },
			{ key: 'channel', label: __( 'Channel', 'nvoos-pro-spa' ), width: '120px' },
			{ key: 'preview', label: __( 'Last message', 'nvoos-pro-spa' ), className: 'nvoos-pro-spa-tools-list__cell--desc', width: 'minmax(220px, 1.4fr)' },
			{ key: 'when', label: __( 'When', 'nvoos-pro-spa' ), width: '160px' },
		],
		[]
	);

	const rows = useMemo< DataTableRow[] >(
		() =>
			conversations.map( ( conversation ) => ( {
				id: conversation.id,
				cells: [
					<button
						type="button"
						className="nvoos-pro-spa-tools-list__name nvoos-pro-spa-tools-list__name--button"
						aria-expanded={ selected?.id === conversation.id }
						aria-describedby={ conversation.unread ? `crm-unread-${ conversation.id }` : undefined }
						onClick={ () => setSelected( conversation ) }
					>
						{ conversation.contact_name || sprintf(
							/* translators: %d: contact id */
							__( 'Contact #%d', 'nvoos-pro-spa' ),
							conversation.contact_id
						) }
						{ conversation.unread ? (
							<span id={ `crm-unread-${ conversation.id }` } className="nvoos-pro-spa-tools-list__badge">
								{ __( 'Unread', 'nvoos-pro-spa' ) }
							</span>
						) : null }
					</button>,
					conversation.channel,
					conversation.last_subject || conversation.last_message || '—',
					formatDate( conversation.last_at ),
				],
			} ) ),
		[ conversations, selected ]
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
				title={ __( 'Inbox unavailable', 'nvoos-pro-spa' ) }
				message={ __( 'The CRM endpoint is not exposed by this site.', 'nvoos-pro-spa' ) }
			/>
		);
	}

	return (
		<section aria-label={ __( 'Inbox', 'nvoos-pro-spa' ) }>
			<p className="nvoos-pro-spa-page__subtitle" role="status">
				{ sprintf(
					/* translators: %d: unread conversation count */
					__( '%d unread conversations', 'nvoos-pro-spa' ),
					unread
				) }
			</p>

			<form
				className="nvoos-pro-spa-records-search"
				onSubmit={ ( event ) => {
					event.preventDefault();
					setPage( 1 );
					setAppliedFilters( { search, channel } );
				} }
			>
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
				<label className="nvoos-pro-spa-records-search__label" htmlFor="crm-inbox-search">
					{ __( 'Search inbox', 'nvoos-pro-spa' ) }
				</label>
				<input
					id="crm-inbox-search"
					type="search"
					className="nvoos-pro-spa-records-search__input"
					value={ search }
					onChange={ ( event ) => setSearch( event.target.value ) }
				/>
				<button type="submit" className="nvoos-pro-spa-page__retry" disabled={ loading }>
					{ loading ? __( 'Loading…', 'nvoos-pro-spa' ) : __( 'Apply', 'nvoos-pro-spa' ) }
				</button>
			</form>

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
				caption={ __( 'Conversations', 'nvoos-pro-spa' ) }
				busy={ loading }
				empty={ __( 'No conversations found.', 'nvoos-pro-spa' ) }
				footer={
					<Pagination
						page={ page }
						perPage={ perPage }
						total={ total }
						itemLabel={ __( 'conversations', 'nvoos-pro-spa' ) }
						label={ __( 'Inbox pagination', 'nvoos-pro-spa' ) }
						busy={ loading }
						onPageChange={ setPage }
						onPerPageChange={ ( next ) => {
							setPerPage( next );
							setPage( 1 );
						} }
					/>
				}
			/>

			{ selected ? (
				<>
					<ConversationThread
						contactId={ selected.contact_id }
						channel={ selected.channel }
						contactName={ selected.contact_name }
						endpoint={ endpoint }
						nonce={ nonce }
						onSeen={ ( nextUnread ) => {
							setUnread( nextUnread );
							setBadgeUnread( nextUnread );
							setConversations( ( current ) =>
								current.map( ( conversation ) =>
									conversation.id === selected.id
										? { ...conversation, unread: false }
										: conversation
								)
							);
						} }
					/>
					<p>
						<Link to={ `/crm/contacts/${ selected.contact_id }` }>
							{ __( 'Open contact 360 →', 'nvoos-pro-spa' ) }
						</Link>
					</p>
				</>
			) : null }
		</section>
	);
}
