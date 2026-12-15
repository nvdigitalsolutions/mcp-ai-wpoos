// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview CampaignWizard — create or edit a campaign draft (Proposal 195 S4).
 *
 * The wizard only saves a draft. Scheduling is a separate state transition
 * and is gated on the campaign runner (see CampaignDetailPage). The local
 * datetime input is converted to UTC before it is sent, so the server never
 * stores a wall-clock time with an implicit zone.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { useState, type FormEvent, type JSX } from 'react';
import { __ } from '@wordpress/i18n';
import type { CrmCampaign, CrmCampaignSavePayload } from '../api/campaigns';
import { CAMPAIGN_CHANNELS } from '../api/campaigns';
import type { CrmSegment } from '../api/segments';

export interface CampaignWizardProps {
	segments: CrmSegment[];
	initial?: CrmCampaign | null;
	busy?: boolean;
	onSave: ( payload: CrmCampaignSavePayload ) => void;
	onCancel?: () => void;
}

/** Convert a datetime-local value to an ISO 8601 UTC string. */
function toUtcIso( local: string ): string | undefined {
	if ( '' === local ) {
		return undefined;
	}
	const parsed = new Date( local );

	return Number.isNaN( parsed.getTime() ) ? undefined : parsed.toISOString();
}

export function CampaignWizard( {
	segments,
	initial,
	busy,
	onSave,
	onCancel,
}: CampaignWizardProps ): JSX.Element {
	const [ name, setName ] = useState( initial?.name ?? '' );
	const [ segmentId, setSegmentId ] = useState( initial?.segment_id ?? segments[ 0 ]?.id ?? '' );
	const [ channels, setChannels ] = useState< string[] >(
		initial?.channels && initial.channels.length > 0 ? initial.channels : [ 'email' ]
	);
	const [ subject, setSubject ] = useState( initial?.subject ?? '' );
	const [ body, setBody ] = useState( initial?.body ?? '' );
	const [ scheduledAt, setScheduledAt ] = useState( '' );
	const [ error, setError ] = useState< string | null >( null );

	const toggleChannel = ( channel: string ): void => {
		setChannels( ( current ) =>
			current.includes( channel )
				? current.filter( ( item ) => item !== channel )
				: [ ...current, channel ]
		);
	};

	const onSubmit = ( event: FormEvent< HTMLFormElement > ): void => {
		event.preventDefault();
		setError( null );

		if ( '' === name.trim() ) {
			setError( __( 'Give the campaign a name.', 'nvoos-pro-spa' ) );
			return;
		}
		if ( '' === segmentId ) {
			setError( __( 'Choose a segment for the audience.', 'nvoos-pro-spa' ) );
			return;
		}
		if ( channels.length === 0 ) {
			setError( __( 'Choose at least one channel.', 'nvoos-pro-spa' ) );
			return;
		}
		if ( '' !== scheduledAt && undefined === toUtcIso( scheduledAt ) ) {
			setError( __( 'The scheduled time is not a valid date.', 'nvoos-pro-spa' ) );
			return;
		}

		onSave( {
			id: initial?.id,
			name: name.trim(),
			segment_id: segmentId,
			channels,
			subject: subject.trim(),
			body: body.trim(),
			scheduled_at: toUtcIso( scheduledAt ),
		} );
	};

	return (
		<form className="nvoos-pro-spa-crm-builder" onSubmit={ onSubmit }>
			<h3 className="nvoos-pro-spa-crm-builder__title">
				{ initial ? __( 'Edit campaign', 'nvoos-pro-spa' ) : __( 'New campaign', 'nvoos-pro-spa' ) }
			</h3>

			<label className="nvoos-pro-spa-records-search__label" htmlFor="crm-campaign-name">
				{ __( 'Name', 'nvoos-pro-spa' ) }
			</label>
			<input
				id="crm-campaign-name"
				type="text"
				className="nvoos-pro-spa-records-search__input"
				value={ name }
				onChange={ ( event ) => setName( event.target.value ) }
			/>

			<label className="nvoos-pro-spa-records-search__label" htmlFor="crm-campaign-segment">
				{ __( 'Segment', 'nvoos-pro-spa' ) }
			</label>
			<select
				id="crm-campaign-segment"
				className="nvoos-pro-spa-records-search__input"
				value={ segmentId }
				onChange={ ( event ) => setSegmentId( event.target.value ) }
			>
				<option value="">{ __( 'Choose a segment', 'nvoos-pro-spa' ) }</option>
				{ segments.map( ( segment ) => (
					<option key={ segment.id } value={ segment.id }>
						{ segment.name || segment.id }
					</option>
				) ) }
			</select>

			<fieldset className="nvoos-pro-spa-crm-builder__fieldset">
				<legend>{ __( 'Channels', 'nvoos-pro-spa' ) }</legend>
				{ CAMPAIGN_CHANNELS.map( ( channel ) => (
					<label key={ channel } className="nvoos-pro-spa-crm-builder__check">
						<input
							type="checkbox"
							checked={ channels.includes( channel ) }
							onChange={ () => toggleChannel( channel ) }
						/>
						{ channel.replace( /_/g, ' ' ) }
					</label>
				) ) }
			</fieldset>

			<label className="nvoos-pro-spa-records-search__label" htmlFor="crm-campaign-subject">
				{ __( 'Subject (email)', 'nvoos-pro-spa' ) }
			</label>
			<input
				id="crm-campaign-subject"
				type="text"
				className="nvoos-pro-spa-records-search__input"
				value={ subject }
				onChange={ ( event ) => setSubject( event.target.value ) }
			/>

			<label className="nvoos-pro-spa-records-search__label" htmlFor="crm-campaign-body">
				{ __( 'Message', 'nvoos-pro-spa' ) }
			</label>
			<textarea
				id="crm-campaign-body"
				className="nvoos-pro-spa-records-search__input"
				rows={ 4 }
				value={ body }
				onChange={ ( event ) => setBody( event.target.value ) }
			/>

			<label className="nvoos-pro-spa-records-search__label" htmlFor="crm-campaign-scheduled">
				{ __( 'Scheduled time (optional)', 'nvoos-pro-spa' ) }
			</label>
			<input
				id="crm-campaign-scheduled"
				type="datetime-local"
				className="nvoos-pro-spa-records-search__input"
				value={ scheduledAt }
				onChange={ ( event ) => setScheduledAt( event.target.value ) }
			/>

			<div className="nvoos-pro-spa-crm-builder__actions">
				<button
					type="submit"
					className="nvoos-pro-spa-page__retry nvoos-pro-spa-page__retry--primary"
					disabled={ busy }
				>
					{ busy ? __( 'Saving…', 'nvoos-pro-spa' ) : __( 'Save draft', 'nvoos-pro-spa' ) }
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
