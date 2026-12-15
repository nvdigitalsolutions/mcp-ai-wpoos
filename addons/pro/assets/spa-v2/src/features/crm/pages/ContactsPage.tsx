// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview ContactsPage — the CRM contact list (Proposal 195 S1).
 *
 * Search + server-side pagination over `GET /crm/contacts`, with an
 * expandable row for tags and lifecycle detail. The 360° contact page
 * (timeline, attribution) lands in S2; this page is deliberately a list.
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
import { ContactsClient, type CrmContact } from '../api/contacts';
import { CRM_PER_PAGE } from '../api/crmShared';
import { StageBadge } from '../components/StageBadge';
import { formatDate } from '../format';

export function ContactsPage(): JSX.Element {
	const { runtime, loading: bootstrapLoading } = useBootstrap();
	const endpoint = runtime?.endpoints.crm ?? '';
	const nonce = runtime?.nonce ?? '';

	const client = useMemo( () => new ContactsClient( { endpoint, nonce } ), [ endpoint, nonce ] );

	const [ search, setSearch ] = useState( '' );
	const [ appliedSearch, setAppliedSearch ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ perPage, setPerPage ] = useState( CRM_PER_PAGE );
	const [ contacts, setContacts ] = useState< CrmContact[] >( [] );
	const [ total, setTotal ] = useState( 0 );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const [ reloadToken, setReloadToken ] = useState( 0 );
	const [ expandedId, setExpandedId ] = useState< number | null >( null );

	useEffect( () => {
		if ( ! endpoint ) {
			return;
		}
		const controller = new AbortController();
		setLoading( true );
		setError( null );
		client
			.list( { search: appliedSearch, page, perPage, signal: controller.signal } )
			.then( ( envelope ) => {
				setContacts( envelope.items );
				setTotal( envelope.total );
				setLoading( false );
			} )
			.catch( ( err: unknown ) => {
				if ( err instanceof Error && err.name === 'AbortError' ) {
					return;
				}
				setError( err instanceof Error ? err.message : __( 'Failed to load contacts.', 'nvoos-pro-spa' ) );
				setLoading( false );
			} );

		return () => controller.abort();
	}, [ client, endpoint, appliedSearch, page, perPage, reloadToken ] );

	const columns = useMemo< DataTableColumn[] >(
		() => [
			{ key: 'name', label: __( 'Name', 'nvoos-pro-spa' ), width: 'minmax(200px, 1.2fr)' },
			{ key: 'email', label: __( 'Email', 'nvoos-pro-spa' ), width: 'minmax(180px, 1fr)' },
			{ key: 'phone', label: __( 'Phone', 'nvoos-pro-spa' ), width: '150px' },
			{ key: 'stage', label: __( 'Status', 'nvoos-pro-spa' ), width: '130px' },
			{ key: 'score', label: __( 'Score', 'nvoos-pro-spa' ), className: 'nvoos-pro-spa-tools-list__cell--num', width: '90px' },
			{ key: 'owner', label: __( 'Owner', 'nvoos-pro-spa' ), width: '100px' },
		],
		[]
	);

	const rows = useMemo< DataTableRow[] >(
		() =>
			contacts.map( ( contact ) => ( {
				id: contact.id,
				cells: [
					<button
						type="button"
						className="nvoos-pro-spa-tools-list__name nvoos-pro-spa-tools-list__name--button"
						aria-expanded={ expandedId === contact.id }
						onClick={ () =>
							setExpandedId( ( current ) => ( current === contact.id ? null : contact.id ) )
						}
					>
						{ contact.full_name || sprintf(
							/* translators: %d: contact id */
							__( 'Contact #%d', 'nvoos-pro-spa' ),
							contact.id
						) }
					</button>,
					contact.email || '—',
					contact.phone || '—',
					<StageBadge stage={ contact.stage } />,
					Number.isFinite( contact.lead_score ) ? Math.round( contact.lead_score ) : 0,
					contact.owner_id > 0 ? `#${ contact.owner_id }` : '—',
				],
				detail:
					expandedId === contact.id ? (
						<div className="nvoos-pro-spa-crm-detail">
							<dl className="nvoos-pro-spa-crm-detail__grid">
								<dt>{ __( 'Lifecycle', 'nvoos-pro-spa' ) }</dt>
								<dd>{ contact.lifecycle_stage || '—' }</dd>
								<dt>{ __( 'Company', 'nvoos-pro-spa' ) }</dt>
								<dd>{ contact.company || '—' }</dd>
								<dt>{ __( 'Created', 'nvoos-pro-spa' ) }</dt>
								<dd>{ formatDate( contact.created_at ) }</dd>
								<dt>{ __( 'Tags', 'nvoos-pro-spa' ) }</dt>
								<dd>
									{ contact.tags.length > 0
										? contact.tags.map( ( tag ) => (
												<span key={ tag } className="nvoos-pro-spa-tools-list__badge">
													{ tag }
												</span>
										  ) )
										: '—' }
								</dd>
								<dt>{ __( '360° view', 'nvoos-pro-spa' ) }</dt>
								<dd>
									<Link to={ `/crm/contacts/${ contact.id }` }>
										{ __( 'Open contact 360 →', 'nvoos-pro-spa' ) }
									</Link>
								</dd>
							</dl>
						</div>
					) : undefined,
			} ) ),
		[ contacts, expandedId ]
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
				title={ __( 'Contacts unavailable', 'nvoos-pro-spa' ) }
				message={ __( 'The CRM endpoint is not exposed by this site.', 'nvoos-pro-spa' ) }
			/>
		);
	}

	return (
		<section aria-label={ __( 'Contacts', 'nvoos-pro-spa' ) }>
			<form
				className="nvoos-pro-spa-records-search"
				onSubmit={ ( event ) => {
					event.preventDefault();
					setPage( 1 );
					setAppliedSearch( search );
				} }
			>
				<label className="nvoos-pro-spa-records-search__label" htmlFor="crm-contacts-search">
					{ __( 'Search contacts', 'nvoos-pro-spa' ) }
				</label>
				<input
					id="crm-contacts-search"
					type="search"
					className="nvoos-pro-spa-records-search__input"
					value={ search }
					onChange={ ( event ) => setSearch( event.target.value ) }
				/>
				<button type="submit" className="nvoos-pro-spa-page__retry" disabled={ loading }>
					{ loading ? __( 'Loading…', 'nvoos-pro-spa' ) : __( 'Search', 'nvoos-pro-spa' ) }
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
				caption={ __( 'Contacts', 'nvoos-pro-spa' ) }
				busy={ loading }
				empty={ __( 'No contacts found.', 'nvoos-pro-spa' ) }
				footer={
					<Pagination
						page={ page }
						perPage={ perPage }
						total={ total }
						itemLabel={ __( 'contacts', 'nvoos-pro-spa' ) }
						label={ __( 'Contacts pagination', 'nvoos-pro-spa' ) }
						busy={ loading }
						onPageChange={ setPage }
						onPerPageChange={ ( next ) => {
							setPerPage( next );
							setPage( 1 );
						} }
					/>
				}
			/>
		</section>
	);
}
