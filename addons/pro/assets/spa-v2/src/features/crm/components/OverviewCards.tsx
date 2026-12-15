// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview OverviewCards — the six CRM home metrics (Proposal 195 S6).
 *
 * Each card is the entry point to the list that produced its number: the
 * server runs the same predicate for the card and the filtered list, so a
 * count and its destination cannot drift. Tasks live on this page, so that
 * card scrolls to the section instead of navigating.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import type { JSX } from 'react';
import { Link } from 'react-router-dom';
import { __, sprintf } from '@wordpress/i18n';
import type { CrmOverview } from '../api/overview';
import { formatNumber } from '../format';

export interface OverviewCardsProps {
	overview: CrmOverview;
	/** Scroll to the on-page task list. */
	onShowTasks: () => void;
}

export function OverviewCards( { overview, onShowTasks }: OverviewCardsProps ): JSX.Element {
	const ready =
		overview.campaigns.draft + overview.campaigns.scheduled + overview.campaigns.paused;

	return (
		<div className="nvoos-pro-spa-crm-home__cards">
			<Link className="nvoos-pro-spa-crm-card" to="/crm/inbox">
				<span className="nvoos-pro-spa-crm-card__label">
					{ __( 'Unread conversations', 'nvoos-pro-spa' ) }
				</span>
				<strong className="nvoos-pro-spa-crm-card__value">
					{ formatNumber( overview.unread ) }
				</strong>
				<span className="nvoos-pro-spa-crm-card__hint">
					{ __( 'Waiting for a reply', 'nvoos-pro-spa' ) }
				</span>
			</Link>

			<button
				type="button"
				className="nvoos-pro-spa-crm-card"
				onClick={ onShowTasks }
				aria-label={ __( 'Tasks due — jump to the task list', 'nvoos-pro-spa' ) }
			>
				<span className="nvoos-pro-spa-crm-card__label">
					{ __( 'Tasks due', 'nvoos-pro-spa' ) }
				</span>
				<strong className="nvoos-pro-spa-crm-card__value">
					{ formatNumber( overview.tasks.due ) }
				</strong>
				<span className="nvoos-pro-spa-crm-card__hint">
					{ sprintf(
						/* translators: %d: overdue task count. */
						__( '%d overdue', 'nvoos-pro-spa' ),
						overview.tasks.overdue
					) }
				</span>
			</button>

			<Link
				className="nvoos-pro-spa-crm-card"
				to="/crm/campaigns?attention=ready"
			>
				<span className="nvoos-pro-spa-crm-card__label">
					{ __( 'Campaigns to run', 'nvoos-pro-spa' ) }
				</span>
				<strong className="nvoos-pro-spa-crm-card__value">
					{ formatNumber( ready ) }
				</strong>
				<span className="nvoos-pro-spa-crm-card__hint">
					{ __( 'Draft, scheduled or paused', 'nvoos-pro-spa' ) }
				</span>
			</Link>

			<Link
				className={
					overview.campaigns.failed_sends > 0
						? 'nvoos-pro-spa-crm-card nvoos-pro-spa-crm-card--alert'
						: 'nvoos-pro-spa-crm-card'
				}
				to="/crm/campaigns?attention=failed"
			>
				<span className="nvoos-pro-spa-crm-card__label">
					{ __( 'Failed sends', 'nvoos-pro-spa' ) }
				</span>
				<strong className="nvoos-pro-spa-crm-card__value">
					{ formatNumber( overview.campaigns.failed_sends ) }
				</strong>
				<span className="nvoos-pro-spa-crm-card__hint">
					{ sprintf(
						/* translators: %d: number of campaigns with failures. */
						__( '%d campaigns with failures', 'nvoos-pro-spa' ),
						overview.campaigns.attention_count
					) }
				</span>
			</Link>

			<Link
				className="nvoos-pro-spa-crm-card"
				to={ `/crm/deals?view=stale&stale_days=${ overview.stale_days }` }
			>
				<span className="nvoos-pro-spa-crm-card__label">
					{ __( 'Stalled deals', 'nvoos-pro-spa' ) }
				</span>
				<strong className="nvoos-pro-spa-crm-card__value">
					{ formatNumber( overview.deals.stale ) }
				</strong>
				<span className="nvoos-pro-spa-crm-card__hint">
					{ sprintf(
						/* translators: %d: days without a stage change. */
						__( 'No stage change in %d days', 'nvoos-pro-spa' ),
						overview.stale_days
					) }
				</span>
			</Link>

			<Link className="nvoos-pro-spa-crm-card" to="/crm/deals?view=open">
				<span className="nvoos-pro-spa-crm-card__label">
					{ __( 'Open pipeline', 'nvoos-pro-spa' ) }
				</span>
				<strong className="nvoos-pro-spa-crm-card__value">
					{ formatNumber( overview.deals.pipeline_value ) }
				</strong>
				<span className="nvoos-pro-spa-crm-card__hint">
					{ sprintf(
						/* translators: %s: weighted pipeline value. */
						__( 'Weighted %s', 'nvoos-pro-spa' ),
						formatNumber( overview.deals.weighted_value )
					) }
				</span>
			</Link>
		</div>
	);
}
