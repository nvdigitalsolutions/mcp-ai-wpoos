// SPDX-License-Identifier: MIT
/**
 * @fileoverview Coverage for the capabilities the extraction ADDS over the
 * Astro Bridge's original client (Proposal 174 Phase 1): `tools/list` with
 * pagination, the MRTR `input_required` outcome, the typed error taxonomy,
 * the `outputSchema` validation hook, and per-client configuration.
 *
 * The ported oracle (`wire.test.ts`) proves nothing regressed. This file
 * proves the new surface is actually wired.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import {
	createMcpClient,
	McpAuthError,
	McpInputRequiredError,
	McpProtocolError,
	McpToolError,
} from '../src/client';

const fetchMock = vi.fn();

/**
 * Build a successful fetch response.
 *
 * @param result JSON-RPC result payload.
 * @return Response-shaped stub.
 */
function ok( result: unknown ) {
	return {
		ok: true,
		status: 200,
		statusText: 'OK',
		json: async () => ( { jsonrpc: '2.0', id: 'x', result } ),
	};
}

beforeEach( () => {
	vi.stubGlobal( 'fetch', fetchMock );
	fetchMock.mockReset();
	vi.spyOn( crypto, 'randomUUID' ).mockReturnValue(
		'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'
	);
} );

afterEach( () => {
	vi.unstubAllGlobals();
	vi.restoreAllMocks();
} );

describe( 'tools/list', () => {
	it( 'sends Mcp-Method but not Mcp-Name', async () => {
		fetchMock.mockResolvedValue( ok( { tools: [ { name: 'a' } ] } ) );

		const client = createMcpClient();
		await client.listTools();

		const [ , init ] = fetchMock.mock.calls[ 0 ] as [ string, RequestInit ];
		const headers = init.headers as Record< string, string >;

		expect( headers[ 'Mcp-Method' ] ).toBe( 'tools/list' );
		// The spec requires Mcp-Name only on methods addressing one resource.
		expect( headers[ 'Mcp-Name' ] ).toBeUndefined();
		expect( headers[ 'MCP-Protocol-Version' ] ).toBe( '2026-07-28' );

		const body = JSON.parse( init.body as string ) as {
			method: string;
			params: Record< string, unknown >;
		};
		expect( body.method ).toBe( 'tools/list' );
		expect( body.params.cursor ).toBeUndefined();
	} );

	it( 'forwards a cursor and returns the next one', async () => {
		fetchMock.mockResolvedValue(
			ok( { tools: [ { name: 'b' } ], nextCursor: 'c2' } )
		);

		const page = await createMcpClient().listTools( { cursor: 'c1' } );

		const [ , init ] = fetchMock.mock.calls[ 0 ] as [ string, RequestInit ];
		const body = JSON.parse( init.body as string ) as {
			params: Record< string, unknown >;
		};
		expect( body.params.cursor ).toBe( 'c1' );
		expect( page.tools ).toHaveLength( 1 );
		expect( page.nextCursor ).toBe( 'c2' );
	} );

	it( 'omits nextCursor when the page is the last one', async () => {
		fetchMock.mockResolvedValue( ok( { tools: [] } ) );

		const page = await createMcpClient().listTools();

		expect( page ).toEqual( { tools: [] } );
		expect( 'nextCursor' in page ).toBe( false );
	} );

	it( 'tolerates a result with no tools array', async () => {
		fetchMock.mockResolvedValue( ok( {} ) );

		await expect( createMcpClient().listTools() ).resolves.toEqual( {
			tools: [],
		} );
	} );
} );

describe( 'MRTR (SEP-2322)', () => {
	it( 'surfaces input_required with the server requests instead of guessing', async () => {
		const requests = [ { method: 'elicitation/create', params: {} } ];
		fetchMock.mockResolvedValue(
			ok( { resultType: 'input_required', requests } )
		);

		const promise = createMcpClient().callTool( 'needs_input' );

		await expect( promise ).rejects.toBeInstanceOf( McpInputRequiredError );
		await expect( promise ).rejects.toMatchObject( {
			requests,
			name: 'McpInputRequiredError',
		} );
	} );

	it( 'defaults requests to an empty array when the server omits them', async () => {
		fetchMock.mockResolvedValue( ok( { resultType: 'input_required' } ) );

		await expect(
			createMcpClient().callTool( 'needs_input' )
		).rejects.toMatchObject( { requests: [] } );
	} );
} );

describe( 'typed errors', () => {
	it( '401 raises McpAuthError', async () => {
		fetchMock.mockResolvedValue( {
			ok: false,
			status: 401,
			statusText: 'Unauthorized',
		} );

		await expect( createMcpClient().callTool( 'x' ) ).rejects.toBeInstanceOf(
			McpAuthError
		);
	} );

	it( 'a non-ok status raises McpProtocolError carrying the status text', async () => {
		fetchMock.mockResolvedValue( {
			ok: false,
			status: 503,
			statusText: 'Service Unavailable',
		} );

		const promise = createMcpClient().callTool( 'x' );
		await expect( promise ).rejects.toBeInstanceOf( McpProtocolError );
		await expect( promise ).rejects.toThrow( 'Service Unavailable' );
	} );

	it( 'a JSON-RPC error raises McpToolError carrying the code', async () => {
		fetchMock.mockResolvedValue( {
			ok: true,
			status: 200,
			statusText: 'OK',
			json: async () => ( {
				jsonrpc: '2.0',
				id: 'x',
				error: { code: -32602, message: 'invalid args' },
			} ),
		} );

		await expect(
			createMcpClient().callTool( 'x' )
		).rejects.toMatchObject( { name: 'McpToolError', code: -32602 } );
	} );

	it( 'a JSON-RPC error with no message still raises a typed error', async () => {
		fetchMock.mockResolvedValue( {
			ok: true,
			status: 200,
			statusText: 'OK',
			json: async () => ( { jsonrpc: '2.0', id: 'x', error: {} } ),
		} );

		await expect( createMcpClient().callTool( 'x' ) ).rejects.toBeInstanceOf(
			McpToolError
		);
	} );
} );

describe( 'configuration', () => {
	it( 'honours a custom endpoint', async () => {
		fetchMock.mockResolvedValue( ok( { structuredContent: {} } ) );

		await createMcpClient( {
			endpoint: 'https://cms.example/wp-json/mcp-ai/v1/mcp',
		} ).callTool( 'x' );

		expect( fetchMock.mock.calls[ 0 ][ 0 ] ).toBe(
			'https://cms.example/wp-json/mcp-ai/v1/mcp'
		);
	} );

	it( 'forwards auth headers but keeps protocol headers authoritative', async () => {
		fetchMock.mockResolvedValue( ok( { structuredContent: {} } ) );

		await createMcpClient( {
			headers: { Authorization: 'Bearer t', 'Mcp-Name': 'spoofed' },
		} ).callTool( 'real' );

		const [ , init ] = fetchMock.mock.calls[ 0 ] as [ string, RequestInit ];
		const headers = init.headers as Record< string, string >;

		expect( headers.Authorization ).toBe( 'Bearer t' );
		expect( headers[ 'Mcp-Name' ] ).toBe( 'real' );
	} );

	it( 'sets credentials only when asked', async () => {
		fetchMock.mockResolvedValue( ok( { structuredContent: {} } ) );

		await createMcpClient( { credentials: 'include' } ).callTool( 'x' );

		const [ , init ] = fetchMock.mock.calls[ 0 ] as [ string, RequestInit ];
		expect( init.credentials ).toBe( 'include' );
	} );

	it( 'runs the validateResult hook on the resolved value', async () => {
		fetchMock.mockResolvedValue( ok( { structuredContent: { ok: true } } ) );
		const validateResult = vi.fn();

		await createMcpClient( { validateResult } ).callTool( 'x' );

		expect( validateResult ).toHaveBeenCalledWith( 'x', { ok: true } );
	} );

	it( 'uses the global fetch at call time, not construction time', async () => {
		const client = createMcpClient();
		fetchMock.mockResolvedValue( ok( { structuredContent: {} } ) );

		await client.callTool( 'x' );

		expect( fetchMock ).toHaveBeenCalledTimes( 1 );
	} );
} );
