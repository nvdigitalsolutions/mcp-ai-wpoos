// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pro SPA v2 — shared HTTP and list helpers for the CRM console clients.
 *
 * The three CRM collections (contacts, companies, deals) share one response
 * envelope from `mcp-ai-pro/v1/crm`: `{ items, total, page, per_page }`.
 * Keeping the transport in one place means the nonce discipline and error
 * shape cannot drift between them.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { __ } from '@wordpress/i18n';

export interface CrmClientOptions {
	/** REST base (e.g. https://site/wp-json/mcp-ai-pro/v1/crm). */
	endpoint: string;
	/** REST nonce for X-WP-Nonce. */
	nonce: string;
}

/** One page of a CRM collection. */
export interface CrmListEnvelope< T > {
	items: T[];
	total: number;
	page: number;
	per_page: number;
}

/** Arguments shared by every CRM list request. */
export interface CrmListOptions {
	/** Free-text search term. */
	search?: string;
	/** 1-based page number. */
	page?: number;
	/** Rows per page (capped at 100). */
	perPage?: number;
	/** Whitelisted server sort key (default: date). */
	orderby?: string;
	/** Sort direction. */
	order?: 'asc' | 'desc';
	signal?: AbortSignal;
}

/** Default CRM page size. */
export const CRM_PER_PAGE = 25;

/**
 * Shared transport for the CRM clients.
 */
export class CrmHttp {
	protected readonly endpoint: string;
	private readonly nonce: string;

	constructor( opts: CrmClientOptions ) {
		this.endpoint = opts.endpoint.replace( /\/+$/, '' );
		this.nonce = opts.nonce;
	}

	protected async getJson< T >(
		path: string,
		params?: URLSearchParams,
		signal?: AbortSignal
	): Promise< T > {
		const query = params && params.toString() ? `?${ params.toString() }` : '';
		return this.request< T >( 'GET', `${ this.endpoint }${ path }${ query }`, undefined, signal );
	}

	protected async postJson< T >( path: string, body: unknown, signal?: AbortSignal ): Promise< T > {
		return this.request< T >( 'POST', `${ this.endpoint }${ path }`, body, signal );
	}

	private async request< T >(
		method: 'GET' | 'POST',
		url: string,
		body?: unknown,
		signal?: AbortSignal
	): Promise< T > {
		const headers: Record< string, string > = {
			Accept: 'application/json',
			'X-WP-Nonce': this.nonce,
		};
		if ( body !== undefined ) {
			headers[ 'Content-Type' ] = 'application/json';
		}
		const response = await fetch( url, {
			method,
			credentials: 'same-origin',
			headers,
			body: body !== undefined ? JSON.stringify( body ) : undefined,
			signal,
		} );
		if ( ! response.ok ) {
			let detail = '';
			let code = '';
			let data: unknown;
			try {
				const err = ( await response.json() ) as {
					message?: string;
					code?: string;
					data?: unknown;
				};
				detail = err?.message ?? '';
				code = typeof err?.code === 'string' ? err.code : '';
				data = err?.data;
			} catch {
				// Not JSON — keep the generic message.
			}
			const error = new Error(
				detail || __( 'CRM request failed.', 'nvoos-pro-spa' )
			) as Error & { status?: number; code?: string; data?: unknown };
			error.status = response.status;
			error.code = code;
			error.data = data;
			throw error;
		}
		try {
			return ( await response.json() ) as T;
		} catch {
			return undefined as unknown as T;
		}
	}
}

/** Clamp a requested page size into WordPress' 1–100 range. */
export function clampPerPage( perPage: number | undefined ): number {
	const value = Math.floor( perPage ?? CRM_PER_PAGE );
	if ( ! Number.isFinite( value ) || value < 1 ) {
		return CRM_PER_PAGE;
	}
	return Math.min( 100, value );
}

/** Build the query string shared by every CRM list request. */
export function listParams( options: CrmListOptions ): URLSearchParams {
	const params = new URLSearchParams( {
		page: String( Math.max( 1, Math.floor( options.page ?? 1 ) ) ),
		per_page: String( clampPerPage( options.perPage ) ),
		orderby: options.orderby ?? 'date',
		order: options.order === 'asc' ? 'asc' : 'desc',
	} );
	const search = ( options.search ?? '' ).trim();
	if ( search ) {
		params.set( 'search', search );
	}
	return params;
}

/** Normalise an unknown list response into the shared envelope. */
export function asEnvelope< T >(
	raw: unknown,
	page: number,
	perPage: number
): CrmListEnvelope< T > {
	const data = ( raw ?? {} ) as Partial< CrmListEnvelope< T > >;

	return {
		items: Array.isArray( data.items ) ? data.items : [],
		total: typeof data.total === 'number' ? data.total : 0,
		page: typeof data.page === 'number' ? data.page : page,
		per_page: typeof data.per_page === 'number' ? data.per_page : perPage,
	};
}

/** Coerce a value to a string, with a fallback. */
export function asString( value: unknown, fallback = '' ): string {
	return typeof value === 'string' ? value : fallback;
}

/** Coerce a value to a finite number, with a fallback. */
export function asNumber( value: unknown, fallback = 0 ): number {
	if ( typeof value === 'number' && Number.isFinite( value ) ) {
		return value;
	}
	if ( typeof value === 'string' && value.trim() !== '' ) {
		const parsed = Number( value );
		if ( Number.isFinite( parsed ) ) {
			return parsed;
		}
	}
	return fallback;
}

/** Normalise a tags value (array or comma-separated string) to strings. */
export function asTags( value: unknown ): string[] {
	if ( Array.isArray( value ) ) {
		return value.map( ( tag ) => String( tag ) ).filter( ( tag ) => tag !== '' );
	}
	if ( typeof value === 'string' ) {
		return value
			.split( ',' )
			.map( ( tag ) => tag.trim() )
			.filter( ( tag ) => tag !== '' );
	}
	return [];
}

/** Format an amount + currency for display (never throws on odd input). */
export function formatMoney( amount: number, currency: string ): string {
	const code = currency || 'USD';
	try {
		return new Intl.NumberFormat( undefined, {
			style: 'currency',
			currency: code,
			maximumFractionDigits: 2,
		} ).format( amount );
	} catch {
		return `${ code } ${ amount.toFixed( 2 ) }`;
	}
}
