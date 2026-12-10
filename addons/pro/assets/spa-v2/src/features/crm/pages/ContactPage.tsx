// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview ContactPage — the Contact 360 surface (Proposal 195 S2).
 *
 * One page answers origin, history and open work: a merged timeline, the
 * contact details, linked deals, campaign touches, first/last attribution and
 * the note history. Tabs follow the WAI-ARIA Tabs pattern with arrow-key
 * navigation; each panel reuses a shared list component so the empty, error
 * and paging states stay consistent.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { useEffect, useMemo, useState, type JSX, type KeyboardEvent } from 'react';
import { Link, useParams } from 'react-router-dom';
import { __, sprintf } from '@wordpress/i18n';
import { useBootstrap } from '../../../hooks/useBootstrap';
import {
	DataTable,
	type DataTableColumn,
	type DataTableRow,
} from '../../../components/shared/DataTable';
import { CapabilityNotice } from '../../../components/shared/CapabilityNotice';
import { ContactsClient, type CrmContact } from '../api/contacts';
import { DealsClient, type CrmDeal } from '../api/deals';
import { AttributionClient, type CrmAttribution, type CrmAttributionTouch } from '../api/attribution';
import { formatMoney } from '../api/crmShared';
import { formatDate, formatProbability } from '../format';
import { TimelineList } from '../components/TimelineList';
import { StageBadge } from '../components/StageBadge';

type TabId = 'timeline' | 'details' | 'deals' | 'campaigns' | 'attribution' | 'notes';

const TABS: { id: TabId; label: string }[] = [
	{ id: 'timeline', label: __( 'Timeline', 'nvoos-pro-spa' ) },
	{ id: 'details', label: __( 'Details', 'nvoos-pro-spa' ) },
	{ id: 'deals', label: __( 'Deals', 'nvoos-pro-spa' ) },
	{ id: 'campaigns', label: __( 'Campaigns', 'nvoos-pro-spa' ) },
	{ id: 'attribution', label: __( 'Attribution', 'nvoos-pro-spa' ) },
	{ id: 'notes', label: __( 'Notes', 'nvoos-pro-spa' ) },
];

function TouchCard( { title, touch }: { title: string; touch: CrmAttributionTouch | null } ): JSX.Element {
	if ( ! touch ) {
		return (
			<section aria-label={ title }>
				<h4>{ title }</h4>
				<p className="nvoos-pro-spa-page__subtitle">
					{ __( 'No touch captured yet.', 'nvoos-pro-spa' ) }
				</p>
			</section>
		);
	}

	return (
		<section aria-label={ title }>
			<h4>{ title }</h4>
			<dl className="nvoos-pro-spa-crm-detail__grid">
				<dt>{ __( 'Captured', 'nvoos-pro-spa' ) }</dt>
				<dd>{ formatDate( touch.captured_at ) }</dd>
				<dt>{ __( 'Landing URL', 'nvoos-pro-spa' ) }</dt>
				<dd>{ touch.landing_url || '—' }</dd>
				<dt>{ __( 'Referrer', 'nvoos-pro-spa' ) }</dt>
				<dd>{ touch.referrer || '—' }</dd>
				<dt>{ __( 'Source / medium', 'nvoos-pro-spa' ) }</dt>
				<dd>{ [ touch.utm_source || touch.source, touch.utm_medium || touch.medium ].filter( Boolean ).join( ' / ' ) || '—' }</dd>
				<dt>{ __( 'Campaign', 'nvoos-pro-spa' ) }</dt>
				<dd>{ touch.utm_campaign || touch.campaign_id || '—' }</dd>
				<dt>{ __( 'Content / term', 'nvoos-pro-spa' ) }</dt>
				<dd>{ [ touch.utm_content, touch.utm_term ].filter( Boolean ).join( ' / ' ) || '—' }</dd>
			</dl>
		</section>
	);
}

export function ContactPage(): JSX.Element {
	const { id } = useParams< { id: string } >();
	const contactId = Number.parseInt( id ?? '', 10 );

	const { runtime, loading: bootstrapLoading } = useBootstrap();
	const endpoint = runtime?.endpoints.crm ?? '';
	const nonce = runtime?.nonce ?? '';

	const contactsClient = useMemo( () => new ContactsClient( { endpoint, nonce } ), [ endpoint, nonce ] );
	const dealsClient = useMemo( () => new DealsClient( { endpoint, nonce } ), [ endpoint, nonce ] );
	const attributionClient = useMemo( () => new AttributionClient( { endpoint, nonce } ), [ endpoint, nonce ] );

	const [ contact, setContact ] = useState< CrmContact | null >( null );
	const [ deals, setDeals ] = useState< CrmDeal[] >( [] );
	const [ attribution, setAttribution ] = useState< CrmAttribution | null >( null );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const [ tab, setTab ] = useState< TabId >( 'timeline' );
	const [ reloadToken, setReloadToken ] = useState( 0 );

	useEffect( () => {
		if ( ! endpoint || ! Number.isFinite( contactId ) || contactId <= 0 ) {
			return;
		}
		const controller = new AbortController();
		setLoading( true );
		setError( null );

		contactsClient
			.get( contactId, controller.signal )
			.then( ( row ) => {
				if ( ! row ) {
					setError( __( 'Contact not found.', 'nvoos-pro-spa' ) );
				}
				setContact( row );
				setLoading( false );
			} )
			.catch( ( err: unknown ) => {
				if ( err instanceof Error && err.name === 'AbortError' ) {
					return;
				}
				setError( err instanceof Error ? err.message : __( 'Failed to load the contact.', 'nvoos-pro-spa' ) );
				setLoading( false );
			} );

		// The tabs degrade independently: a missing deal or attribution source
		// must not take the contact header down with it.
		dealsClient
			.listForContact( contactId, controller.signal )
			.then( setDeals )
			.catch( () => setDeals( [] ) );

		attributionClient
			.get( contactId, controller.signal )
			.then( setAttribution )
			.catch( () => setAttribution( null ) );

		return () => controller.abort();
	}, [ contactsClient, dealsClient, attributionClient, endpoint, contactId, reloadToken ] );

	const onTabKeyDown = ( event: KeyboardEvent< HTMLButtonElement >, currentIndex: number ): void => {
		let nextIndex: number | null = null;

		if ( 'ArrowRight' === event.key ) {
			nextIndex = ( currentIndex + 1 ) % TABS.length;
		} else if ( 'ArrowLeft' === event.key ) {
			nextIndex = ( currentIndex - 1 + TABS.length ) % TABS.length;
		} else if ( 'Home' === event.key ) {
			nextIndex = 0;
		} else if ( 'End' === event.key ) {
			nextIndex = TABS.length - 1;
		}

		if ( null === nextIndex ) {
			return;
		}

		event.preventDefault();
		const nextTab = TABS[ nextIndex ];
		setTab( nextTab.id );
		document.getElementById( `crm-contact-tab-${ nextTab.id }` )?.focus();
	};

	const dealColumns = useMemo< DataTableColumn[] >(
		() => [
			{ key: 'deal', label: __( 'Deal', 'nvoos-pro-spa' ), width: 'minmax(200px, 1.2fr)' },
			{ key: 'amount', label: __( 'Amount', 'nvoos-pro-spa' ), className: 'nvoos-pro-spa-tools-list__cell--num', width: '130px' },
			{ key: 'stage', label: __( 'Stage', 'nvoos-pro-spa' ), width: '160px' },
			{ key: 'probability', label: __( 'Probability', 'nvoos-pro-spa' ), className: 'nvoos-pro-spa-tools-list__cell--num', width: '110px' },
		],
		[]
	);

	const dealRows = useMemo< DataTableRow[] >(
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
				title={ __( 'Contact unavailable', 'nvoos-pro-spa' ) }
				message={ __( 'The CRM endpoint is not exposed by this site.', 'nvoos-pro-spa' ) }
			/>
		);
	}

	if ( ! Number.isFinite( contactId ) || contactId <= 0 ) {
		return (
			<CapabilityNotice
				title={ __( 'Contact not found', 'nvoos-pro-spa' ) }
				message={ __( 'The requested contact id is not valid.', 'nvoos-pro-spa' ) }
			/>
		);
	}

	return (
		<section aria-label={ __( 'Contact detail', 'nvoos-pro-spa' ) }>
			<p>
				<Link to="/crm/contacts">{ __( '← Back to contacts', 'nvoos-pro-spa' ) }</Link>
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

			<header className="nvoos-pro-spa-crm-detail__header">
				<h3 className="nvoos-pro-spa-crm-detail__title">
					{ contact?.full_name || sprintf(
						/* translators: %d: contact id */
						__( 'Contact #%d', 'nvoos-pro-spa' ),
						contactId
					) }
				</h3>
				{ contact ? <StageBadge stage={ contact.stage } /> : null }
				{ loading && ! contact ? (
					<span className="nvoos-pro-spa-page__subtitle" role="status">
						{ __( 'Loading…', 'nvoos-pro-spa' ) }
					</span>
				) : null }
			</header>

			<div className="nvoos-pro-spa-crm-tabs" role="tablist" aria-label={ __( 'Contact sections', 'nvoos-pro-spa' ) }>
				{ TABS.map( ( item, index ) => (
					<button
						key={ item.id }
						id={ `crm-contact-tab-${ item.id }` }
						type="button"
						role="tab"
						aria-selected={ tab === item.id }
						aria-controls={ `crm-contact-panel-${ item.id }` }
						tabIndex={ tab === item.id ? 0 : -1 }
						className={ [
							'nvoos-pro-spa-crm-tabs__link',
							tab === item.id ? 'nvoos-pro-spa-crm-tabs__link--active' : '',
						]
							.filter( Boolean )
							.join( ' ' ) }
						onClick={ () => setTab( item.id ) }
						onKeyDown={ ( event ) => onTabKeyDown( event, index ) }
					>
						{ item.label }
					</button>
				) ) }
			</div>

			<div
				role="tabpanel"
				id={ `crm-contact-panel-${ tab }` }
				aria-labelledby={ `crm-contact-tab-${ tab }` }
				tabIndex={ 0 }
			>
				{ tab === 'timeline' ? (
					<TimelineList contactId={ contactId } endpoint={ endpoint } nonce={ nonce } showFilters />
				) : null }

				{ tab === 'details' && contact ? (
					<dl className="nvoos-pro-spa-crm-detail__grid">
						<dt>{ __( 'Email', 'nvoos-pro-spa' ) }</dt>
						<dd>{ contact.email || '—' }</dd>
						<dt>{ __( 'Phone', 'nvoos-pro-spa' ) }</dt>
						<dd>{ contact.phone || '—' }</dd>
						<dt>{ __( 'Company', 'nvoos-pro-spa' ) }</dt>
						<dd>{ contact.company || '—' }</dd>
						<dt>{ __( 'Lifecycle', 'nvoos-pro-spa' ) }</dt>
						<dd>{ contact.lifecycle_stage || '—' }</dd>
						<dt>{ __( 'Lead score', 'nvoos-pro-spa' ) }</dt>
						<dd>{ Math.round( contact.lead_score ) }</dd>
						<dt>{ __( 'Owner', 'nvoos-pro-spa' ) }</dt>
						<dd>{ contact.owner_id > 0 ? `#${ contact.owner_id }` : '—' }</dd>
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
					</dl>
				) : null }

				{ tab === 'deals' ? (
					<DataTable
						columns={ dealColumns }
						rows={ dealRows }
						caption={ __( 'Contact deals', 'nvoos-pro-spa' ) }
						empty={ __( 'No deals linked to this contact.', 'nvoos-pro-spa' ) }
					/>
				) : null }

				{ tab === 'campaigns' ? (
					<TimelineList
						contactId={ contactId }
						endpoint={ endpoint }
						nonce={ nonce }
						fixedTypes="campaign"
						emptyLabel={ __( 'No campaign touches recorded yet.', 'nvoos-pro-spa' ) }
					/>
				) : null }

				{ tab === 'attribution' ? (
					attribution ? (
						<>
							<TouchCard title={ __( 'First touch', 'nvoos-pro-spa' ) } touch={ attribution.first } />
							<TouchCard title={ __( 'Last touch', 'nvoos-pro-spa' ) } touch={ attribution.last } />
						</>
					) : (
						<p className="nvoos-pro-spa-tools-page__empty" role="status">
							{ __( 'No attribution captured yet.', 'nvoos-pro-spa' ) }
						</p>
					)
				) : null }

				{ tab === 'notes' ? (
					<TimelineList
						contactId={ contactId }
						endpoint={ endpoint }
						nonce={ nonce }
						fixedTypes="note"
						emptyLabel={ __( 'No notes recorded yet.', 'nvoos-pro-spa' ) }
					/>
				) : null }
			</div>
		</section>
	);
}
