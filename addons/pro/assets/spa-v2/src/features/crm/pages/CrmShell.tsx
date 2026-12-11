// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview CrmShell — the CRM workspace frame (Proposal 195 S1).
 *
 * One header, one tab strip and an outlet for the Contacts, Companies, Deals
 * and Records surfaces. The shell owns the capability gate: when the server
 * reports no CRM endpoint, every child surface renders the shared
 * CapabilityNotice instead of firing requests at a missing route.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import type { JSX } from 'react';
import { useEffect } from 'react';
import { NavLink, Outlet } from 'react-router-dom';
import { __ } from '@wordpress/i18n';
import { useBootstrap } from '../../../hooks/useBootstrap';
import { CapabilityNotice } from '../../../components/shared/CapabilityNotice';
import { ConversationsClient } from '../api/conversations';
import { useCrmStore } from '../store';

interface CrmTab {
	to: string;
	label: string;
	end?: boolean;
}

const CRM_TABS: CrmTab[] = [
	{ to: '/crm', label: __( 'Home', 'nvoos-pro-spa' ), end: true },
	{ to: '/crm/contacts', label: __( 'Contacts', 'nvoos-pro-spa' ) },
	{ to: '/crm/companies', label: __( 'Companies', 'nvoos-pro-spa' ) },
	{ to: '/crm/deals', label: __( 'Deals', 'nvoos-pro-spa' ) },
	{ to: '/crm/inbox', label: __( 'Inbox', 'nvoos-pro-spa' ) },
	{ to: '/crm/segments', label: __( 'Segments', 'nvoos-pro-spa' ) },
	{ to: '/crm/campaigns', label: __( 'Campaigns', 'nvoos-pro-spa' ) },
	{ to: '/crm/insights', label: __( 'Insights', 'nvoos-pro-spa' ) },
	{ to: '/crm/records', label: __( 'Records', 'nvoos-pro-spa' ) },
	{ to: '/crm/workspace', label: __( 'Workspace', 'nvoos-pro-spa' ) },
];

/**
 * Render the CRM workspace frame.
 */
export function CrmShell(): JSX.Element {
	const { runtime, loading } = useBootstrap();
	const unread = useCrmStore( ( store ) => store.unread );
	const setUnread = useCrmStore( ( store ) => store.setUnread );

	const endpoint = runtime?.endpoints.crm ?? '';

	// Seed the Inbox tab badge from the one unread source (S3).
	useEffect( () => {
		if ( ! endpoint ) {
			return;
		}
		const controller = new AbortController();
		new ConversationsClient( { endpoint, nonce: runtime?.nonce ?? '' } )
			.unread( controller.signal )
			.then( setUnread )
			.catch( () => {
				// The badge is decorative; a failure must not block the shell.
			} );

		return () => controller.abort();
	}, [ endpoint, runtime?.nonce, setUnread ] );

	if ( loading ) {
		return (
			<div className="nvoos-pro-spa-page nvoos-pro-spa-page--loading" aria-busy="true">
				<h2 className="nvoos-pro-spa-page__title">{ __( 'CRM', 'nvoos-pro-spa' ) }</h2>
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
				<h2 className="nvoos-pro-spa-page__title">{ __( 'CRM', 'nvoos-pro-spa' ) }</h2>
				<p className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--error">
					{ __( 'Runtime configuration not available. Please reload the page.', 'nvoos-pro-spa' ) }
				</p>
			</div>
		);
	}

	return (
		<div className="nvoos-pro-spa-page nvoos-pro-spa-tools-page">
			<header className="nvoos-pro-spa-tools-page__header">
				<h2 className="nvoos-pro-spa-page__title">{ __( 'CRM', 'nvoos-pro-spa' ) }</h2>
				<p className="nvoos-pro-spa-page__subtitle">
					{ __( 'The cockpit, contacts, companies, deals, campaigns and insights.', 'nvoos-pro-spa' ) }
				</p>
			</header>

			{ endpoint ? (
				<>
					<nav className="nvoos-pro-spa-crm-tabs" aria-label={ __( 'CRM sections', 'nvoos-pro-spa' ) }>
						{ CRM_TABS.map( ( tab ) => (
							<NavLink
								key={ tab.to }
								to={ tab.to }
								end={ tab.end }
								className={ ( { isActive } ) =>
									[ 'nvoos-pro-spa-crm-tabs__link', isActive ? 'nvoos-pro-spa-crm-tabs__link--active' : '' ]
										.filter( Boolean )
										.join( ' ' )
								}
							>
								{ tab.label }
								{ '/crm/inbox' === tab.to && unread > 0 ? (
									<span className="nvoos-pro-spa-tools-list__badge">{ unread }</span>
								) : null }
							</NavLink>
						) ) }
					</nav>
					<Outlet />
				</>
			) : (
				<CapabilityNotice
					title={ __( 'CRM unavailable', 'nvoos-pro-spa' ) }
					message={ __(
						'The CRM toolkit is not enabled on this site, so the contact, company and deal surfaces have nothing to read.',
						'nvoos-pro-spa'
					) }
					hint={ __(
						'Enable the CRM Toolkit in NV oOS → Settings → Pro Toolkits.',
						'nvoos-pro-spa'
					) }
				/>
			) }
		</div>
	);
}
