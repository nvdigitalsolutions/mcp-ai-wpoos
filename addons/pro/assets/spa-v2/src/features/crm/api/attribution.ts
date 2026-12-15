// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pro SPA v2 — CRM contact attribution client.
 *
 * Wraps `GET /crm/contacts/{id}/attribution` (Proposal 195 S2). The endpoint
 * returns the stored first/last touch from the 194 attribution capture.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { CrmHttp } from './crmShared';

export interface CrmAttributionTouch {
	touch: string;
	captured_at: string;
	landing_url: string;
	referrer: string;
	utm_source: string;
	utm_medium: string;
	utm_campaign: string;
	utm_content: string;
	utm_term: string;
	source: string;
	medium: string;
	campaign_id?: string;
	gclid?: string;
	fbclid?: string;
	msclkid?: string;
	dclid?: string;
	[ k: string ]: unknown;
}

export interface CrmAttribution {
	contact_id: number;
	first: CrmAttributionTouch | null;
	last: CrmAttributionTouch | null;
}

function toTouch( raw: unknown ): CrmAttributionTouch | null {
	if ( ! raw || typeof raw !== 'object' || Array.isArray( raw ) ) {
		return null;
	}
	const row = raw as Record< string, unknown >;
	const text = ( key: string ): string => ( typeof row[ key ] === 'string' ? row[ key ] : '' );

	return {
		...row,
		touch: text( 'touch' ),
		captured_at: text( 'captured_at' ),
		landing_url: text( 'landing_url' ),
		referrer: text( 'referrer' ),
		utm_source: text( 'utm_source' ),
		utm_medium: text( 'utm_medium' ),
		utm_campaign: text( 'utm_campaign' ),
		utm_content: text( 'utm_content' ),
		utm_term: text( 'utm_term' ),
		source: text( 'source' ),
		medium: text( 'medium' ),
	};
}

/** Normalise the raw attribution payload. */
export function toAttribution( raw: unknown ): CrmAttribution {
	const data = ( raw ?? {} ) as Record< string, unknown >;

	return {
		contact_id: typeof data.contact_id === 'number' ? data.contact_id : 0,
		first: toTouch( data.first ),
		last: toTouch( data.last ),
	};
}

export class AttributionClient extends CrmHttp {
	/** Fetch a contact's first/last touch. */
	async get( contactId: number, signal?: AbortSignal ): Promise< CrmAttribution > {
		const raw = await this.getJson< unknown >(
			`/contacts/${ contactId }/attribution`,
			undefined,
			signal
		);

		return toAttribution( raw );
	}
}
