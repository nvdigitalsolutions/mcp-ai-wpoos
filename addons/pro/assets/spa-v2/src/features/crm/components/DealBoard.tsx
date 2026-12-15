// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview DealBoard — the CRM pipeline board (Proposal 195 S1).
 *
 * One column per pipeline stage. Each deal card offers every move path:
 *
 * - Pointer drag (native HTML5 drag events) between columns.
 * - A "Move to…" select on every card, fully keyboard operable — the
 *   WCAG 2.5.7 alternative to dragging movements.
 * - Native controls sized by the shared stylesheet (WCAG 2.5.8).
 *
 * The card always shows the deal title, amount and a text stage chip, so
 * colour is never the only way to read a column (WCAG 1.4.1).
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { useMemo, useState, type DragEvent, type JSX } from 'react';
import { Link } from 'react-router-dom';
import { __, sprintf } from '@wordpress/i18n';
import { formatMoney } from '../api/crmShared';
import type { CrmDeal } from '../api/deals';
import { crmStageLabel } from '../stages';
import { StageBadge } from './StageBadge';

export interface DealBoardProps {
	/** Ordered stage slugs. */
	stages: string[];
	deals: CrmDeal[];
	/** Deal id currently being written (disables its controls). */
	busyDealId?: number | null;
	/** Called with the deal id and target stage. */
	onMove: ( dealId: number, stage: string ) => void;
}

/**
 * Group deals by stage (exported for tests).
 *
 * @param deals  Deals to group.
 * @param stages Ordered stage slugs.
 * @return Map of stage slug to its deals.
 */
export function groupByStage( deals: CrmDeal[], stages: string[] ): Map< string, CrmDeal[] > {
	const groups = new Map< string, CrmDeal[] >();
	for ( const stage of stages ) {
		groups.set( stage, [] );
	}
	for ( const deal of deals ) {
		const bucket = groups.get( deal.stage );
		if ( bucket ) {
			bucket.push( deal );
		}
	}
	return groups;
}

/**
 * Render the pipeline board.
 */
export function DealBoard( { stages, deals, busyDealId, onMove }: DealBoardProps ): JSX.Element {
	const [ dragOverStage, setDragOverStage ] = useState< string | null >( null );

	const groups = useMemo( () => groupByStage( deals, stages ), [ deals, stages ] );

	const handleDragStart = ( event: DragEvent< HTMLLIElement >, deal: CrmDeal ): void => {
		event.dataTransfer?.setData( 'text/plain', String( deal.id ) );
		if ( event.dataTransfer ) {
			event.dataTransfer.effectAllowed = 'move';
		}
	};

	const handleDrop = ( event: DragEvent< HTMLElement >, stage: string ): void => {
		event.preventDefault();
		setDragOverStage( null );
		const raw = event.dataTransfer?.getData( 'text/plain' ) ?? '';
		const dealId = Number.parseInt( raw, 10 );
		if ( ! Number.isFinite( dealId ) || dealId <= 0 ) {
			return;
		}
		const deal = deals.find( ( candidate ) => candidate.id === dealId );
		if ( ! deal || deal.stage === stage ) {
			return;
		}
		onMove( dealId, stage );
	};

	return (
		<div className="nvoos-pro-spa-crm-board" role="group" aria-label={ __( 'Deal pipeline board', 'nvoos-pro-spa' ) }>
			{ stages.map( ( stage ) => {
				const stageDeals = groups.get( stage ) ?? [];
				const headingId = `nvoos-pro-spa-crm-stage-${ stage }`;
				const isDropTarget = dragOverStage === stage;
				const total = stageDeals.reduce( ( sum, deal ) => sum + deal.amount, 0 );
				const currency = stageDeals[ 0 ]?.currency ?? 'USD';

				return (
					<section
						key={ stage }
						className={ [
							'nvoos-pro-spa-crm-board__column',
							isDropTarget ? 'nvoos-pro-spa-crm-board__column--over' : '',
						]
							.filter( Boolean )
							.join( ' ' ) }
						aria-labelledby={ headingId }
						onDragOver={ ( event ) => {
							event.preventDefault();
							if ( event.dataTransfer ) {
								event.dataTransfer.dropEffect = 'move';
							}
							setDragOverStage( stage );
						} }
						onDragLeave={ () =>
							setDragOverStage( ( current ) => ( current === stage ? null : current ) )
						}
						onDrop={ ( event ) => handleDrop( event, stage ) }
					>
						<h3 id={ headingId } className="nvoos-pro-spa-crm-board__heading">
							<StageBadge stage={ stage } />
							<span className="nvoos-pro-spa-crm-board__count">
								{ sprintf(
									/* translators: %d: number of deals in the column */
									__( '%d deals', 'nvoos-pro-spa' ),
									stageDeals.length
								) }
							</span>
							{ stageDeals.length > 0 ? (
								<span className="nvoos-pro-spa-crm-board__total">
									{ formatMoney( total, currency ) }
								</span>
							) : null }
						</h3>

						<ul className="nvoos-pro-spa-crm-board__cards">
							{ stageDeals.map( ( deal ) => (
								<li
									key={ deal.id }
									className="nvoos-pro-spa-crm-board__card"
									draggable
									onDragStart={ ( event ) => handleDragStart( event, deal ) }
								>
									<Link
										className="nvoos-pro-spa-crm-board__title"
										to={ `/crm/deals/${ deal.id }` }
									>
										{ deal.title || sprintf(
											/* translators: %d: deal id */
											__( 'Deal #%d', 'nvoos-pro-spa' ),
											deal.id
										) }
									</Link>
									<span className="nvoos-pro-spa-crm-board__amount">
										{ formatMoney( deal.amount, deal.currency ) }
									</span>
									<label
										className="nvoos-pro-spa-crm-board__move"
										htmlFor={ `nvoos-pro-spa-crm-move-${ deal.id }` }
									>
										<span className="nvoos-pro-spa-sr-only">
											{ sprintf(
												/* translators: %s: deal title */
												__( 'Move "%s" to another stage', 'nvoos-pro-spa' ),
												deal.title
											) }
										</span>
										<select
											id={ `nvoos-pro-spa-crm-move-${ deal.id }` }
											className="nvoos-pro-spa-crm-board__select"
											value={ deal.stage }
											disabled={ busyDealId === deal.id }
											onChange={ ( event ) => {
												const next = event.target.value;
												if ( next && next !== deal.stage ) {
													onMove( deal.id, next );
												}
											} }
										>
											{ stages.map( ( option ) => (
												<option
													key={ option }
													value={ option }
													disabled={ option === deal.stage }
												>
													{ crmStageLabel( option ) }
												</option>
											) ) }
										</select>
									</label>
								</li>
							) ) }
							{ stageDeals.length === 0 ? (
								<li className="nvoos-pro-spa-crm-board__empty">
									{ __( 'No deals at this stage.', 'nvoos-pro-spa' ) }
								</li>
							) : null }
						</ul>
					</section>
				);
			} ) }
		</div>
	);
}
