// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Typed REST helpers for canvas documents and operations.
 *
 * Wraps the /nvoos-media-studio/v1/canvas routes, including async operation polling.
 */

import type { CanvasDocument, CanvasNode } from './document';

interface BootstrapGlobal {
	apiUrl: string;
	nonce: string;
	authorization?: string;
}

export interface CanvasDocumentResponse {
	id: number;
	title?: string;
	document: CanvasDocument;
	updated_at: string;
	revision?: number;
}

export interface CanvasOperationResponse {
	operation: CanvasNode;
	updated_at: string;
	queued?: boolean;
	poll_after_ms?: number;
}

export interface CanvasExportResponse {
	attachment_id: number;
	url: string;
	width: number;
	height: number;
	layers: Array< { layer_id: string; attachment_id: number; operation_id: string } >;
	provenance_status: string;
	sha256?: string;
	brand_audit?: Record< string, unknown >;
	warnings: string[];
}

export interface BrandToken {
	id: string;
	label: string;
	value: string;
}

export interface BrandPayload {
	available: boolean;
	brand: { name: string; logo_url: string; icon_url: string; contact: string; tagline: string };
	palette: BrandToken[];
	fonts: BrandToken[];
	logos: string[];
}

export interface ProvenanceResponse {
	document_id: number;
	provenance: Record< string, unknown >;
	operations: Array< { id: string; type: string; status: string; estimate_usd: number | null; cost_usd: number | null; created_at: string } >;
	brand_audit: Record< string, unknown >;
	masters: Array< Record< string, unknown > >;
}

function globals(): BootstrapGlobal {
	const value = window.NVOOS_MEDIA_STUDIO;

	if ( ! value || ! value.apiUrl ) {
		throw new Error( 'Media Studio is not configured.' );
	}

	return value as BootstrapGlobal;
}

async function request< T >( path: string, options: RequestInit = {} ): Promise< T > {
	const config = globals();
	const headers: Record< string, string > = {
		'Content-Type': 'application/json',
		'X-WP-Nonce': config.nonce,
	};

	if ( config.authorization ) {
		headers.Authorization = config.authorization;

		if ( '' === config.nonce ) {
			delete headers[ 'X-WP-Nonce' ];
		}
	}

	const response = await fetch( `${ config.apiUrl }${ path }`, {
		...options,
		headers,
	} );
	const body = ( await response.json().catch( () => ( {} ) ) ) as Record< string, unknown >;

	if ( ! response.ok ) {
		const error = new Error(
			typeof body?.message === 'string' ? body.message : `Request failed (${ response.status })`
		) as Error & { status?: number; code?: string };
		error.status = response.status;
		error.code = typeof body?.code === 'string' ? body.code : 'http_error';
		throw error;
	}

	return body as T;
}

export const canvasApi = {
	createDocument: ( args: { title?: string; width?: number; height?: number; background?: string } ) =>
		request< CanvasDocumentResponse >( '/canvas/documents', {
			method: 'POST',
			body: JSON.stringify( args ),
		} ),

	listDocuments: () => request< { documents: CanvasDocumentResponse[] } >( '/canvas/documents' ),

	getDocument: ( id: number ) => request< CanvasDocumentResponse >( `/canvas/documents/${ id }` ),

	saveDocument: ( id: number, document: CanvasDocument, updatedAt: string ) =>
		request< CanvasDocumentResponse >( `/canvas/documents/${ id }`, {
			method: 'PATCH',
			body: JSON.stringify( { document, updated_at: updatedAt } ),
		} ),

	deleteDocument: ( id: number ) =>
		request< { deleted: boolean } >( `/canvas/documents/${ id }`, { method: 'DELETE' } ),

	createOperation: (
		id: number,
		recipe: string,
		input: Record< string, unknown >,
		params: Record< string, unknown >
	) =>
		request< CanvasOperationResponse >( `/canvas/documents/${ id }/ops`, {
			method: 'POST',
			body: JSON.stringify( { recipe, input, params } ),
		} ),

	getOperation: ( id: number, opId: string ) =>
		request< CanvasNode & { poll_after_ms?: number } >( `/canvas/documents/${ id }/ops/${ encodeURIComponent( opId ) }` ),

	uploadMask: ( dataUrl: string, baseAttachmentId = 0 ) =>
		request< { attachment_id: number; url: string; hash: string; bytes: number; width?: number; height?: number; validated?: boolean } >( '/canvas/masks', {
			method: 'POST',
			body: JSON.stringify( { data_url: dataUrl, base_attachment_id: baseAttachmentId } ),
		} ),

	exportDocument: (
		id: number,
		options: { override_brand?: boolean; override_reason?: string; title?: string } = {}
	) =>
		request< CanvasExportResponse >( `/canvas/documents/${ id }/export`, {
			method: 'POST',
			body: JSON.stringify( options ),
		} ),

	getProvenance: ( id: number ) =>
		request< ProvenanceResponse >( `/canvas/documents/${ id }/provenance` ),

	getBrand: () => request< BrandPayload >( '/canvas/brand' ),

	getRecipes: () => request< { recipes: Array< Record< string, unknown > > } >( '/canvas/recipes' ),

	branchDocument: async ( id: number, document: CanvasDocument, title: string ) => {
		const created = await request< CanvasDocumentResponse >( '/canvas/documents', {
			method: 'POST',
			body: JSON.stringify( {
				title: title || `${ document.title } (branch)`,
				width: document.canvas.width,
				height: document.canvas.height,
				background: document.canvas.background,
			} ),
		} );

		const branch = { ...document, id: created.document.id, title: title || `${ document.title } (branch)` };
		await request< CanvasDocumentResponse >( `/canvas/documents/${ created.id }`, {
			method: 'PATCH',
			body: JSON.stringify( { document: branch, updated_at: created.updated_at } ),
		} );

		return created;
	},
};
