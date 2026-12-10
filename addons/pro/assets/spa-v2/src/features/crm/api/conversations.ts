// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pro SPA v2 — CRM inbox client (Proposal 195 S3).
 *
 * Wraps the inbox surface backed by `WP_MCP_AI_CRM_Message_Log`:
 *   GET  /crm/conversations                    — grouped conversations
 *   GET  /crm/conversations/{id}/messages      — one thread
 *   POST /crm/conversations/{id}/reply         — gated reply
 *   POST /crm/conversations/{id}/seen          — clear unread
 *   GET  /crm/inbox/unread                     — badge count
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { CrmHttp, asEnvelope, asNumber, asString } from './crmShared';
import { __ } from '@wordpress/i18n';

export interface CrmConversation {
	/** `contactId:channel`. */
	id: string;
	contact_id: number;
	contact_name: string;
	channel: string;
	last_subject: string;
	last_message: string;
	last_at: string;
	message_count: number;
	unread: boolean;
}

export interface CrmConversationMessage {
	id: number;
	message_id: string;
	thread_id: string;
	channel: string;
	sender_email: string;
	sender_name: string;
	subject: string;
	body: string;
	contact_id: number;
	source: string;
	logged_at: string;
	date: string;
}

/** The gate payload attached to a blocked reply. */
export interface CrmReplyGate {
	code: string;
	codes: string[];
	reasons: { code?: string; detail?: string }[];
	/** True when a closed WhatsApp window can be retried as a template. */
	template_available: boolean;
}

export interface CrmReplyOptions {
	channel: string;
	message: string;
	subject?: string;
	allowTemplate?: boolean;
	signal?: AbortSignal;
}

function toConversation( raw: unknown ): CrmConversation {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		id: asString( row.id ),
		contact_id: asNumber( row.contact_id ),
		contact_name: asString( row.contact_name ),
		channel: asString( row.channel ),
		last_subject: asString( row.last_subject ),
		last_message: asString( row.last_message ),
		last_at: asString( row.last_at ),
		message_count: asNumber( row.message_count ),
		unread: row.unread === true,
	};
}

function toMessage( raw: unknown ): CrmConversationMessage {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		id: asNumber( row.id ),
		message_id: asString( row.message_id ),
		thread_id: asString( row.thread_id ),
		channel: asString( row.channel ),
		sender_email: asString( row.sender_email ),
		sender_name: asString( row.sender_name ),
		subject: asString( row.subject ),
		body: asString( row.body ),
		contact_id: asNumber( row.contact_id ),
		source: asString( row.source ),
		logged_at: asString( row.logged_at ),
		date: asString( row.date ),
	};
}

export class ConversationsClient extends CrmHttp {
	/** List grouped conversations. */
	async list(
		options: {
			search?: string;
			channel?: string;
			page?: number;
			perPage?: number;
			signal?: AbortSignal;
		} = {}
	): Promise<{ items: CrmConversation[]; total: number; unread: number }> {
		const params = new URLSearchParams( {
			page: String( Math.max( 1, Math.floor( options.page ?? 1 ) ) ),
			per_page: String( Math.min( 100, Math.max( 1, Math.floor( options.perPage ?? 50 ) ) ) ),
		} );
		if ( options.search ) {
			params.set( 'search', options.search );
		}
		if ( options.channel ) {
			params.set( 'channel', options.channel );
		}

		const raw = await this.getJson< unknown >( '/conversations', params, options.signal );
		const envelope = asEnvelope< unknown >( raw, 1, 50 );
		const data = ( raw ?? {} ) as { unread?: unknown };

		return {
			items: envelope.items.map( toConversation ),
			total: envelope.total,
			unread: typeof data.unread === 'number' ? data.unread : 0,
		};
	}

	/** Fetch one thread, oldest first. */
	async messages(
		contactId: number,
		options: { channel?: string; limit?: number; signal?: AbortSignal } = {}
	): Promise< CrmConversationMessage[] > {
		const params = new URLSearchParams();
		if ( options.channel ) {
			params.set( 'channel', options.channel );
		}
		if ( options.limit ) {
			params.set( 'limit', String( Math.min( 100, Math.max( 1, Math.floor( options.limit ) ) ) ) );
		}

		const raw = await this.getJson< unknown >(
			`/conversations/${ contactId }/messages`,
			params,
			options.signal
		);
		const data = ( raw ?? {} ) as { items?: unknown[] };

		return Array.isArray( data.items ) ? data.items.map( toMessage ) : [];
	}

	/**
	 * Send a reply through the gated channel tool.
	 *
	 * A blocked send throws the parsed WordPress error, with `code` and
	 * `data.gate` populated, so the UI can offer the template retry.
	 */
	async reply( contactId: number, options: CrmReplyOptions ): Promise< void > {
		const body: Record< string, unknown > = {
			channel: options.channel,
			message: options.message,
		};
		if ( options.subject ) {
			body.subject = options.subject;
		}
		if ( options.allowTemplate ) {
			body.allow_template = true;
		}

		await this.postJson< unknown >(
			`/conversations/${ contactId }/reply`,
			body,
			options.signal
		);
	}

	/** Clear the conversation's unread flag for this user. */
	async markSeen( contactId: number, channel: string ): Promise< number > {
		const raw = await this.postJson< unknown >( `/conversations/${ contactId }/seen`, {
			channel,
		} );
		const data = ( raw ?? {} ) as { unread?: unknown };

		return typeof data.unread === 'number' ? data.unread : 0;
	}

	/** Unread conversation count for the badge. */
	async unread( signal?: AbortSignal ): Promise< number > {
		const raw = await this.getJson< unknown >( '/inbox/unread', undefined, signal );
		const data = ( raw ?? {} ) as { unread?: unknown };

		return typeof data.unread === 'number' ? data.unread : 0;
	}
}

/** Read the gate payload from a thrown reply error. */
export function replyGate( error: unknown ): CrmReplyGate | null {
	if ( ! ( error instanceof Error ) ) {
		return null;
	}
	const data = ( error as Error & { data?: unknown } ).data;
	if ( ! data || typeof data !== 'object' ) {
		return null;
	}
	const gate = ( data as { gate?: unknown } ).gate;
	if ( ! gate || typeof gate !== 'object' ) {
		return null;
	}
	const row = gate as Record< string, unknown >;

	return {
		code: asString( row.code, asString( ( error as Error & { code?: string } ).code ) ),
		codes: Array.isArray( row.codes ) ? row.codes.map( String ) : [],
		reasons: Array.isArray( row.reasons )
			? ( row.reasons as { code?: string; detail?: string }[] )
			: [],
		template_available: row.template_available === true,
	};
}

/** Translate a gate code to an operator-facing sentence. */
export function gateReason( gate: CrmReplyGate ): string {
	const reason = gate.reasons.find( ( item ) => item.detail );
	if ( reason && reason.detail ) {
		return reason.detail;
	}

	switch ( gate.code ) {
		case 'consent_required':
			return __( 'This contact has not consented to messages on this channel.', 'nvoos-pro-spa' );
		case 'dnc_blocked':
			return __( 'This contact is on the do-not-contact list.', 'nvoos-pro-spa' );
		case 'whatsapp_not_configured':
			return __( 'WhatsApp is not configured on this site.', 'nvoos-pro-spa' );
		default:
			return __( 'The message did not pass the pre-send gate.', 'nvoos-pro-spa' );
	}
}
