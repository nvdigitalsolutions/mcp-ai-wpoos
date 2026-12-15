// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview CompaniesPage — the CRM company list (Proposal 195 S1).
 *
 * Search + server-side pagination over `GET /crm/companies`, with an
 * expandable row for address, size and the company website.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { useEffect, useMemo, useState, type JSX } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { useBootstrap } from '../../../hooks/useBootstrap';
import {
	DataTable,
	type DataTableColumn,
	type DataTableRow,
} from '../../../components/shared/DataTable';
import { Pagination } from '../../../components/shared/Pagination';
import { CapabilityNotice } from '../../../components/shared/CapabilityNotice';
import { CompaniesClient, type CrmCompany } from '../api/companies';
import { CRM_PER_PAGE } from '../api/crmShared';
import { formatDate } from '../format';

export function CompaniesPage(): JSX.Element {
	const { runtime, loading: bootstrapLoading } = useBootstrap();
	const endpoint = runtime?.endpoints.crm ?? '';
	const nonce = runtime?.nonce ?? '';

	const client = useMemo( () => new CompaniesClient( { endpoint, nonce } ), [ endpoint, nonce ] );

	const [ search, setSearch ] = useState( '' );
	const [ appliedSearch, setAppliedSearch ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ perPage, setPerPage ] = useState( CRM_PER_PAGE );
	const [ companies, setCompanies ] = useState< CrmCompany[] >( [] );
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
				setCompanies( envelope.items );
				setTotal( envelope.total );
				setLoading( false );
			} )
			.catch( ( err: unknown ) => {
				if ( err instanceof Error && err.name === 'AbortError' ) {
					return;
				}
				setError( err instanceof Error ? err.message : __( 'Failed to load companies.', 'nvoos-pro-spa' ) );
				setLoading( false );
			} );

		return () => controller.abort();
	}, [ client, endpoint, appliedSearch, page, perPage, reloadToken ] );

	const columns = useMemo< DataTableColumn[] >(
		() => [
			{ key: 'name', label: __( 'Company', 'nvoos-pro-spa' ), width: 'minmax(200px, 1.2fr)' },
			{ key: 'industry', label: __( 'Industry', 'nvoos-pro-spa' ), width: '160px' },
			{ key: 'website', label: __( 'Website', 'nvoos-pro-spa' ), width: 'minmax(180px, 1fr)' },
			{ key: 'contacts', label: __( 'Contacts', 'nvoos-pro-spa' ), className: 'nvoos-pro-spa-tools-list__cell--num', width: '100px' },
			{ key: 'status', label: __( 'Status', 'nvoos-pro-spa' ), width: '130px' },
		],
		[]
	);

	const rows = useMemo< DataTableRow[] >(
		() =>
			companies.map( ( company ) => ( {
				id: company.id,
				cells: [
					<button
						type="button"
						className="nvoos-pro-spa-tools-list__name nvoos-pro-spa-tools-list__name--button"
						aria-expanded={ expandedId === company.id }
						onClick={ () =>
							setExpandedId( ( current ) => ( current === company.id ? null : company.id ) )
						}
					>
						{ company.name || sprintf(
							/* translators: %d: company id */
							__( 'Company #%d', 'nvoos-pro-spa' ),
							company.id
						) }
					</button>,
					company.industry || '—',
					company.website ? (
						<a href={ company.website } target="_blank" rel="noreferrer noopener">
							{ company.website }
						</a>
					) : (
						'—'
					),
					company.contact_count,
					<span className="nvoos-pro-spa-tools-list__badge">
						{ company.target_status || '—' }
					</span>,
				],
				detail:
					expandedId === company.id ? (
						<div className="nvoos-pro-spa-crm-detail">
							<dl className="nvoos-pro-spa-crm-detail__grid">
								<dt>{ __( 'Phone', 'nvoos-pro-spa' ) }</dt>
								<dd>{ company.phone || '—' }</dd>
								<dt>{ __( 'Size', 'nvoos-pro-spa' ) }</dt>
								<dd>{ company.size || '—' }</dd>
								<dt>{ __( 'Location', 'nvoos-pro-spa' ) }</dt>
								<dd>
									{ [ company.city, company.state, company.country ].filter( Boolean ).join( ', ' ) ||
										'—' }
								</dd>
								<dt>{ __( 'Created', 'nvoos-pro-spa' ) }</dt>
								<dd>{ formatDate( company.created_at ) }</dd>
							</dl>
						</div>
					) : undefined,
			} ) ),
		[ companies, expandedId ]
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
				title={ __( 'Companies unavailable', 'nvoos-pro-spa' ) }
				message={ __( 'The CRM endpoint is not exposed by this site.', 'nvoos-pro-spa' ) }
			/>
		);
	}

	return (
		<section aria-label={ __( 'Companies', 'nvoos-pro-spa' ) }>
			<form
				className="nvoos-pro-spa-records-search"
				onSubmit={ ( event ) => {
					event.preventDefault();
					setPage( 1 );
					setAppliedSearch( search );
				} }
			>
				<label className="nvoos-pro-spa-records-search__label" htmlFor="crm-companies-search">
					{ __( 'Search companies', 'nvoos-pro-spa' ) }
				</label>
				<input
					id="crm-companies-search"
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
				caption={ __( 'Companies', 'nvoos-pro-spa' ) }
				busy={ loading }
				empty={ __( 'No companies found.', 'nvoos-pro-spa' ) }
				footer={
					<Pagination
						page={ page }
						perPage={ perPage }
						total={ total }
						itemLabel={ __( 'companies', 'nvoos-pro-spa' ) }
						label={ __( 'Companies pagination', 'nvoos-pro-spa' ) }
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
