// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * CrmShell — the CRM workspace frame (Proposal 195 S1).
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
import { NavLink, Outlet } from 'react-router-dom';
import { __ } from '@wordpress/i18n';
import { useBootstrap } from '../../../hooks/useBootstrap';
import { CapabilityNotice } from '../../../components/shared/CapabilityNotice';

interface CrmTab {
	to: string;
	label: string;
	end?: boolean;
}

const CRM_TABS: CrmTab[] = [
	{ to: '/crm', label: __( 'Contacts', 'nvoos-pro-spa' ), end: true },
	{ to: '/crm/companies', label: __( 'Companies', 'nvoos-pro-spa' ) },
	{ to: '/crm/deals', label: __( 'Deals', 'nvoos-pro-spa' ) },
	{ to: '/crm/records', label: __( 'Records', 'nvoos-pro-spa' ) },
];

/**
 * Render the CRM workspace frame.
 */
export function CrmShell(): JSX.Element {
	const { runtime, loading } = useBootstrap();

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

	const endpoint = runtime.endpoints.crm;

	return (
		<div className="nvoos-pro-spa-page nvoos-pro-spa-tools-page">
			<header className="nvoos-pro-spa-tools-page__header">
				<h2 className="nvoos-pro-spa-page__title">{ __( 'CRM', 'nvoos-pro-spa' ) }</h2>
				<p className="nvoos-pro-spa-page__subtitle">
					{ __( 'Contacts, companies and the deal pipeline.', 'nvoos-pro-spa' ) }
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
