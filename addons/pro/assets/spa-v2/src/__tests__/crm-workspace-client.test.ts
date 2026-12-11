// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview CRM workspace client tests (Proposal 194, P2-A).
 *
 * Pins the request shapes the server's workspace controller expects: the
 * `sections[]` query, the `dry_run`-only difference between preview and
 * apply, and the explicit `confirm` flag.
 */

import { afterEach, describe, expect, it, vi } from 'vitest';

import {
	CrmWorkspaceClient,
	asWorkspaceBundle,
	asWorkspaceImportResult,
} from '../features/crm/api/workspace';

const client = new CrmWorkspaceClient( {
	endpoint: 'https://example.test/wp-json/mcp-ai-pro/v1/crm',
	nonce: 'abc123',
} );

function jsonResponse( body: unknown, status = 200 ): Response {
	return {
		ok: status >= 200 && status < 300,
		status,
		json: async () => body,
	} as unknown as Response;
}

afterEach( () => {
	vi.restoreAllMocks();
} );

describe( 'CrmWorkspaceClient', () => {
	it( 'normalises the section catalogue', async () => {
		const fetchMock = vi.fn().mockResolvedValue(
			jsonResponse( {
				workspace_id: 'default',
				sections: [
					{ key: 'segments', label: 'Saved segments', supported: true, count: 4, default: true },
					{ key: 'tags', label: 'Tag registry', supported: false, reason: 'No host store.', count: 0, default: false },
				],
			} )
		);
		vi.stubGlobal( 'fetch', fetchMock );

		const result = await client.sections();

		expect( result.workspace_id ).toBe( 'default' );
		expect( result.sections ).toHaveLength( 2 );
		expect( result.sections[ 0 ] ).toMatchObject( { key: 'segments', count: 4, default: true } );
		expect( result.sections[ 1 ] ).toMatchObject( { supported: false, reason: 'No host store.' } );
	} );

	it( 'sends the selected sections as a repeated query parameter', async () => {
		const fetchMock = vi.fn().mockResolvedValue(
			jsonResponse( { kind: 'nvoos-crm-workspace', schema_version: 1, sections: {} } )
		);
		vi.stubGlobal( 'fetch', fetchMock );

		await client.exportBundle( [ 'segments', 'campaigns' ] );

		const url = String( fetchMock.mock.calls[ 0 ][ 0 ] );
		expect( url ).toContain( 'sections%5B%5D=segments' );
		expect( url ).toContain( 'sections%5B%5D=campaigns' );
	} );

	it( 'previews without confirm and applies with confirm', async () => {
		const result = {
			workspace_id: 'default',
			policy: 'skip',
			dry_run: true,
			counts: { create: 1, update: 0, skip: 2 },
			conflicts: [],
			unknown: [],
			writes: false,
		};
		const fetchMock = vi.fn().mockResolvedValue( jsonResponse( result ) );
		vi.stubGlobal( 'fetch', fetchMock );

		const bundle = asWorkspaceBundle( {
			kind: 'nvoos-crm-workspace',
			schema_version: 1,
			sections: { segments: {} },
		} );

		await client.preview( 'default', bundle, 'skip' );
		await client.apply( 'default', bundle, 'overwrite' );

		const previewBody = JSON.parse( String( fetchMock.mock.calls[ 0 ][ 1 ].body ) );
		const applyBody = JSON.parse( String( fetchMock.mock.calls[ 1 ][ 1 ].body ) );

		expect( previewBody ).toMatchObject( { workspace_id: 'default', policy: 'skip' } );
		expect( previewBody ).not.toHaveProperty( 'confirm' );
		expect( applyBody ).toMatchObject( { policy: 'overwrite', confirm: true } );
	} );

	it( 'surfaces the server message on a refused bundle', async () => {
		vi.stubGlobal(
			'fetch',
			vi.fn().mockResolvedValue(
				jsonResponse( { code: 'rest_invalid_bundle', message: 'The bundle kind is not a CRM workspace.' }, 422 )
			)
		);

		await expect(
			client.preview( 'default', asWorkspaceBundle( {} ), 'skip' )
		).rejects.toThrow( 'The bundle kind is not a CRM workspace.' );
	} );
} );

describe( 'workspace normalisers', () => {
	it( 'accepts the enveloped bundle shape', () => {
		const bundle = asWorkspaceBundle( {
			data: { kind: 'nvoos-crm-workspace', schema_version: 1, sections: { tags: {} } },
		} );

		expect( bundle.kind ).toBe( 'nvoos-crm-workspace' );
		expect( bundle.schema_version ).toBe( 1 );
		expect( Object.keys( bundle.sections ) ).toEqual( [ 'tags' ] );
	} );

	it( 'treats a missing result as a dry run with zero counts', () => {
		const result = asWorkspaceImportResult( undefined );

		expect( result.dry_run ).toBe( true );
		expect( result.writes ).toBe( false );
		expect( result.counts ).toEqual( { create: 0, update: 0, skip: 0 } );
	} );
} );
