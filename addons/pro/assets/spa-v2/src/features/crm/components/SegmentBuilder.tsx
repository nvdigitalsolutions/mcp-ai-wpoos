// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview SegmentBuilder — build a CRM segment rule (Proposal 195 S4).
 *
 * The field and operator lists mirror the core `SegmentCondition` vocabulary;
 * the builder never invents a rule the server would reject. Values for
 * `in`/`not_in`/`between` accept a comma-separated list, and `exists` /
 * `not_exists` take no value.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { useState, type FormEvent, type JSX } from 'react';
import { __ } from '@wordpress/i18n';
import type {
	CrmSegment,
	CrmSegmentCondition,
	CrmSegmentSavePayload,
} from '../api/segments';

const FIELD_OPTIONS = [
	'lifecycle_stage',
	'lead_status',
	'pipeline_stage',
	'tags',
	'lead_score',
	'fit_score',
	'intent_score',
	'engagement_score',
	'consent_email',
	'consent_sms',
	'consent_whatsapp',
	'source',
	'timezone',
	'last_activity_days',
	'created_days',
	'profile_fit_status',
] as const;

const OPERATOR_OPTIONS = [
	'equals',
	'not_equals',
	'in',
	'not_in',
	'gte',
	'lte',
	'between',
	'exists',
	'not_exists',
	'contains',
	'not_contains',
] as const;

const VALUELESS_OPERATORS = [ 'exists', 'not_exists' ];
const LIST_OPERATORS = [ 'in', 'not_in', 'between' ];

interface ConditionRow {
	field: string;
	operator: string;
	value: string;
}

function toRow( condition: CrmSegmentCondition ): ConditionRow {
	return {
		field: condition.field || 'lifecycle_stage',
		operator: condition.operator || 'equals',
		value: Array.isArray( condition.value )
			? condition.value.map( String ).join( ', ' )
			: condition.value === undefined || condition.value === null
				? ''
				: String( condition.value ),
	};
}

function toCondition( row: ConditionRow ): CrmSegmentCondition {
	const condition: CrmSegmentCondition = {
		field: row.field,
		operator: row.operator,
	};

	if ( ! VALUELESS_OPERATORS.includes( row.operator ) ) {
		condition.value = LIST_OPERATORS.includes( row.operator )
			? row.value
					.split( ',' )
					.map( ( part ) => part.trim() )
					.filter( ( part ) => part !== '' )
			: row.value.trim();
	}

	return condition;
}

export interface SegmentBuilderProps {
	/** Existing segment to edit (undefined = create). */
	initial?: CrmSegment | null;
	busy?: boolean;
	onSave: ( payload: CrmSegmentSavePayload ) => void;
	onCancel?: () => void;
}

export function SegmentBuilder( { initial, busy, onSave, onCancel }: SegmentBuilderProps ): JSX.Element {
	const initialRows = initial
		? initial.rule.groups.flatMap( ( group ) => group.conditions ).map( toRow )
		: [ { field: 'lifecycle_stage', operator: 'equals', value: 'customer' } ];

	const [ name, setName ] = useState( initial?.name ?? '' );
	const [ description, setDescription ] = useState( initial?.description ?? '' );
	const [ match, setMatch ] = useState< 'all' | 'any' >( initial?.rule.match ?? 'all' );
	const [ rows, setRows ] = useState< ConditionRow[] >(
		initialRows.length > 0 ? initialRows : [ { field: 'lifecycle_stage', operator: 'equals', value: '' } ]
	);
	const [ error, setError ] = useState< string | null >( null );

	const updateRow = ( index: number, patch: Partial< ConditionRow > ): void => {
		setRows( ( current ) =>
			current.map( ( row, rowIndex ) => ( rowIndex === index ? { ...row, ...patch } : row ) )
		);
	};

	const removeRow = ( index: number ): void => {
		setRows( ( current ) => current.filter( ( _, rowIndex ) => rowIndex !== index ) );
	};

	const addRow = (): void => {
		setRows( ( current ) => [ ...current, { field: 'lifecycle_stage', operator: 'equals', value: '' } ] );
	};

	const onSubmit = ( event: FormEvent< HTMLFormElement > ): void => {
		event.preventDefault();
		setError( null );

		if ( '' === name.trim() ) {
			setError( __( 'Give the segment a name.', 'nvoos-pro-spa' ) );
			return;
		}

		const conditions = rows.map( toCondition );
		if ( conditions.length === 0 ) {
			setError( __( 'Add at least one condition.', 'nvoos-pro-spa' ) );
			return;
		}

		const missingValue = conditions.find(
			( condition ) =>
				! VALUELESS_OPERATORS.includes( condition.operator ) &&
				( condition.value === '' ||
					( Array.isArray( condition.value ) && condition.value.length === 0 ) )
		);

		if ( missingValue ) {
			setError( __( 'Every condition needs a value.', 'nvoos-pro-spa' ) );
			return;
		}

		onSave( {
			id: initial?.id,
			name: name.trim(),
			description: description.trim(),
			match,
			groups: [ { match, conditions } ],
			status: 'active',
		} );
	};

	return (
		<form className="nvoos-pro-spa-crm-builder" onSubmit={ onSubmit }>
			<h3 className="nvoos-pro-spa-crm-builder__title">
				{ initial ? __( 'Edit segment', 'nvoos-pro-spa' ) : __( 'New segment', 'nvoos-pro-spa' ) }
			</h3>

			<label className="nvoos-pro-spa-records-search__label" htmlFor="crm-segment-name">
				{ __( 'Name', 'nvoos-pro-spa' ) }
			</label>
			<input
				id="crm-segment-name"
				type="text"
				className="nvoos-pro-spa-records-search__input"
				value={ name }
				onChange={ ( event ) => setName( event.target.value ) }
			/>

			<label className="nvoos-pro-spa-records-search__label" htmlFor="crm-segment-description">
				{ __( 'Description', 'nvoos-pro-spa' ) }
			</label>
			<input
				id="crm-segment-description"
				type="text"
				className="nvoos-pro-spa-records-search__input"
				value={ description }
				onChange={ ( event ) => setDescription( event.target.value ) }
			/>

			<label className="nvoos-pro-spa-records-search__label" htmlFor="crm-segment-match">
				{ __( 'Match', 'nvoos-pro-spa' ) }
			</label>
			<select
				id="crm-segment-match"
				className="nvoos-pro-spa-records-search__input"
				value={ match }
				onChange={ ( event ) => setMatch( 'any' === event.target.value ? 'any' : 'all' ) }
			>
				<option value="all">{ __( 'All conditions', 'nvoos-pro-spa' ) }</option>
				<option value="any">{ __( 'Any condition', 'nvoos-pro-spa' ) }</option>
			</select>

			<ol className="nvoos-pro-spa-crm-builder__conditions">
				{ rows.map( ( row, index ) => (
					<li key={ index } className="nvoos-pro-spa-crm-builder__condition">
						<select
							className="nvoos-pro-spa-records-search__input"
							aria-label={ __( 'Field', 'nvoos-pro-spa' ) }
							value={ row.field }
							onChange={ ( event ) => updateRow( index, { field: event.target.value } ) }
						>
							{ FIELD_OPTIONS.map( ( field ) => (
								<option key={ field } value={ field }>
									{ field }
								</option>
							) ) }
						</select>
						<select
							className="nvoos-pro-spa-records-search__input"
							aria-label={ __( 'Operator', 'nvoos-pro-spa' ) }
							value={ row.operator }
							onChange={ ( event ) => updateRow( index, { operator: event.target.value } ) }
						>
							{ OPERATOR_OPTIONS.map( ( operator ) => (
								<option key={ operator } value={ operator }>
									{ operator.replace( /_/g, ' ' ) }
								</option>
							) ) }
						</select>
						{ VALUELESS_OPERATORS.includes( row.operator ) ? null : (
							<input
								type="text"
								className="nvoos-pro-spa-records-search__input"
								aria-label={ __( 'Value', 'nvoos-pro-spa' ) }
								placeholder={ LIST_OPERATORS.includes( row.operator ) ? 'a, b, c' : '' }
								value={ row.value }
								onChange={ ( event ) => updateRow( index, { value: event.target.value } ) }
							/>
						) }
						<button
							type="button"
							className="nvoos-pro-spa-page__retry nvoos-pro-spa-page__retry--small"
							onClick={ () => removeRow( index ) }
							disabled={ rows.length <= 1 }
						>
							{ __( 'Remove', 'nvoos-pro-spa' ) }
						</button>
					</li>
				) ) }
			</ol>

			<div className="nvoos-pro-spa-crm-builder__actions">
				<button type="button" className="nvoos-pro-spa-page__retry" onClick={ addRow }>
					{ __( 'Add condition', 'nvoos-pro-spa' ) }
				</button>
				<button
					type="submit"
					className="nvoos-pro-spa-page__retry nvoos-pro-spa-page__retry--primary"
					disabled={ busy }
				>
					{ busy ? __( 'Saving…', 'nvoos-pro-spa' ) : __( 'Save segment', 'nvoos-pro-spa' ) }
				</button>
				{ onCancel ? (
					<button type="button" className="nvoos-pro-spa-page__retry" onClick={ onCancel }>
						{ __( 'Cancel', 'nvoos-pro-spa' ) }
					</button>
				) : null }
			</div>

			{ error ? (
				<p className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--error" role="alert">
					{ error }
				</p>
			) : null }
		</form>
	);
}
