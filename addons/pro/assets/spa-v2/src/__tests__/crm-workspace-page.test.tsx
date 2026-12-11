// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Workspace page tests (Proposal 194, P2-A).
 *
 * Pins the import gate the console requires: preview first, apply only after a
 * successful preview, and an overwrite needs an explicit acknowledgement.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

import { WorkspacePage } from '../features/crm/pages/WorkspacePage';
import type {
	CrmWorkspaceClient,
	WorkspaceImportResult,
	WorkspaceSectionInfo,
} from '../features/crm/api/workspace';

const sectionRows: WorkspaceSectionInfo[] = [
	{ key: 'segments', label: 'Saved segments', supported: true, reason: '', count: 3, default: true },
	{ key: 'campaigns', label: 'Campaign definitions', supported: true, reason: '', count: 1, default: true },
	{ key: 'tags', label: 'Tag registry', supported: false, reason: 'Not exported by this host yet.', count: 0, default: false },
];

const previewResult: WorkspaceImportResult = {
	workspace_id: 'default',
	policy: 'skip',
	dry_run: true,
	counts: { create: 1, update: 0, skip: 2 },
	conflicts: [],
	unknown: [],
	writes: false,
};

const appliedResult: WorkspaceImportResult = {
	...previewResult,
	dry_run: false,
	writes: true,
};

function makeClient() {
	return {
		sections: vi.fn().mockResolvedValue( { workspace_id: 'default', sections: sectionRows } ),
		snapshot: vi.fn().mockResolvedValue( {
			workspace_id: 'default',
			stored: false,
			updated_at: '',
			sections: {},
			unknown: [],
		} ),
		exportBundle: vi.fn().mockResolvedValue( {
			kind: 'nvoos-crm-workspace',
			schema_version: 1,
			sections: { segments: {} },
		} ),
		preview: vi.fn().mockResolvedValue( previewResult ),
		apply: vi.fn().mockResolvedValue( appliedResult ),
	} as unknown as CrmWorkspaceClient & {
		sections: ReturnType< typeof vi.fn >;
		snapshot: ReturnType< typeof vi.fn >;
		exportBundle: ReturnType< typeof vi.fn >;
		preview: ReturnType< typeof vi.fn >;
		apply: ReturnType< typeof vi.fn >;
	};
}

function bundleFile(): File {
	return new File(
		[
			JSON.stringify( {
				kind: 'nvoos-crm-workspace',
				schema_version: 1,
				sections: { segments: { vip: { id: 'vip' } } },
			} ),
		],
		'bundle.json',
		{ type: 'application/json' }
	);
}

beforeEach( () => {
	Object.defineProperty( URL, 'createObjectURL', {
		configurable: true,
		value: vi.fn( () => 'blob:workspace' ),
	} );
	Object.defineProperty( URL, 'revokeObjectURL', {
		configurable: true,
		value: vi.fn(),
	} );
	vi.spyOn( HTMLAnchorElement.prototype, 'click' ).mockImplementation( () => undefined );
} );

afterEach( () => {
	cleanup();
	vi.restoreAllMocks();
} );

describe( 'WorkspacePage', () => {
	it( 'lists the sections and exports the selected ones', async () => {
		const client = makeClient();
		render( <WorkspacePage client={ client } /> );

		await screen.findByText( 'Saved segments' );

		expect( screen.getByLabelText( /Saved segments/ ) ).toHaveProperty( 'checked', true );
		expect( screen.getByLabelText( /Tag registry/ ) ).toHaveProperty( 'checked', false );
		expect( screen.getByLabelText( /Tag registry/ ) ).toHaveProperty( 'disabled', true );

		fireEvent.click( screen.getByRole( 'button', { name: 'Export bundle' } ) );

		await waitFor( () => expect( client.exportBundle ).toHaveBeenCalledTimes( 1 ) );
		expect( client.exportBundle.mock.calls[ 0 ][ 0 ].sort() ).toEqual( [ 'campaigns', 'segments' ] );
		expect( URL.createObjectURL ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps apply disabled until the preview succeeds, then applies', async () => {
		const client = makeClient();
		render( <WorkspacePage client={ client } /> );

		await screen.findByText( 'Saved segments' );

		const fileInput = screen.getByLabelText( 'Bundle file' );
		fireEvent.change( fileInput, { target: { files: [ bundleFile() ] } } );

		await screen.findByText( /bundle\.json — 1 section\(s\)\./ );

		const apply = screen.getByRole( 'button', { name: 'Apply import' } );
		expect( apply ).toHaveProperty( 'disabled', true );

		fireEvent.click( screen.getByRole( 'button', { name: 'Preview import' } ) );

		await screen.findByText( /Dry run — nothing was written\./ );
		expect( screen.getByText( /Create 1 · Update 0 · Skip 2/ ) ).toBeTruthy();
		expect( apply ).toHaveProperty( 'disabled', false );

		fireEvent.click( apply );

		await screen.findByText( 'Applied.' );
		expect( client.apply ).toHaveBeenCalledTimes( 1 );
		expect( client.preview ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'invalidates the preview when the policy changes', async () => {
		const client = makeClient();
		render( <WorkspacePage client={ client } /> );

		await screen.findByText( 'Saved segments' );
		fireEvent.change( screen.getByLabelText( 'Bundle file' ), {
			target: { files: [ bundleFile() ] },
		} );
		await screen.findByText( /bundle\.json — 1 section\(s\)\./ );

		fireEvent.click( screen.getByRole( 'button', { name: 'Preview import' } ) );
		await screen.findByText( /Dry run — nothing was written\./ );

		const apply = screen.getByRole( 'button', { name: 'Apply import' } );
		expect( apply ).toHaveProperty( 'disabled', false );

		fireEvent.click( screen.getByLabelText( /Merge — keep newer local records/ ) );

		await waitFor( () => expect( apply ).toHaveProperty( 'disabled', true ) );
		expect( screen.queryByText( /Dry run — nothing was written\./ ) ).toBeNull();
	} );

	it( 'requires an acknowledgement before an overwrite can be applied', async () => {
		const client = makeClient();
		render( <WorkspacePage client={ client } /> );

		await screen.findByText( 'Saved segments' );
		fireEvent.change( screen.getByLabelText( 'Bundle file' ), {
			target: { files: [ bundleFile() ] },
		} );
		await screen.findByText( /bundle\.json — 1 section\(s\)\./ );

		fireEvent.click( screen.getByLabelText( /Overwrite — replace local records/ ) );
		fireEvent.click( screen.getByRole( 'button', { name: 'Preview import' } ) );
		await screen.findByText( /Dry run — nothing was written\./ );

		const apply = screen.getByRole( 'button', { name: 'Apply import' } );
		expect( apply ).toHaveProperty( 'disabled', true );

		fireEvent.click( screen.getByLabelText( /I understand overwrite may replace/ ) );

		await waitFor( () => expect( apply ).toHaveProperty( 'disabled', false ) );
	} );

	it( 'rejects a file that is not a workspace bundle', async () => {
		const client = makeClient();
		render( <WorkspacePage client={ client } /> );

		await screen.findByText( 'Saved segments' );

		const file = new File( [ JSON.stringify( { kind: 'other', schema_version: 1 } ) ], 'x.json', {
			type: 'application/json',
		} );
		fireEvent.change( screen.getByLabelText( 'Bundle file' ), { target: { files: [ file ] } } );

		await screen.findByText( 'That file is not a CRM workspace bundle.' );
		expect( screen.getByRole( 'button', { name: 'Apply import' } ) ).toHaveProperty( 'disabled', true );
	} );
} );
