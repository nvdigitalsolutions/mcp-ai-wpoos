// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pro SPA v2 — CRM workspace snapshot client (Proposal 194, P2-A).
 *
 * Thin client over the workspace snapshot REST surface:
 *   GET  /crm/workspace/sections
 *   GET  /crm/workspace/export
 *   GET  /crm/workspace/snapshot
 *   POST /crm/workspace/preview
 *   POST /crm/workspace/import
 *
 * The preview and the apply call the same server path; the only difference is
 * `dry_run`. The UI must therefore gate apply on a successful preview, which
 * is the pattern the console's toolkit import dialog already uses.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { CrmHttp, asNumber, asString } from './crmShared';

/** Conflict policies accepted by the import service. */
export type WorkspacePolicy = 'skip' | 'merge' | 'overwrite';

/** One selectable export section. */
export interface WorkspaceSectionInfo {
	key: string;
	label: string;
	supported: boolean;
	reason: string;
	count: number;
	default: boolean;
}

/** Response of the section catalogue. */
export interface WorkspaceSectionsResponse {
	workspace_id: string;
	sections: WorkspaceSectionInfo[];
}

/** A schema-1 workspace bundle. */
export interface WorkspaceBundle {
	kind: string;
	schema_version: number;
	exported_at: string | null;
	sections: Record< string, unknown >;
	[ key: string ]: unknown;
}

/** Counts and signals returned by a preview or an apply. */
export interface WorkspaceImportResult {
	workspace_id: string;
	policy: string;
	dry_run: boolean;
	counts: {
		create: number;
		update: number;
		skip: number;
	};
	conflicts: string[];
	unknown: string[];
	writes: boolean;
}

/** Stored snapshot summary for one workspace. */
export interface WorkspaceSnapshotSummary {
	workspace_id: string;
	stored: boolean;
	updated_at: string;
	sections: Record< string, number >;
	unknown: string[];
}

/** Policies offered by the UI, in increasing order of risk. */
export const WORKSPACE_POLICIES: WorkspacePolicy[] = [ 'skip', 'merge', 'overwrite' ];

function toSection( raw: unknown ): WorkspaceSectionInfo {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		key: asString( row.key ),
		label: asString( row.label, asString( row.key ) ),
		supported: row.supported === true,
		reason: asString( row.reason ),
		count: asNumber( row.count ),
		default: row.default === true,
	};
}

/** Normalise a bundle from either the direct or the enveloped shape. */
export function asWorkspaceBundle( raw: unknown ): WorkspaceBundle {
	const outer = ( raw ?? {} ) as Record< string, unknown >;
	const envelope = outer.data ?? outer.bundle ?? outer;
	const row = ( envelope ?? {} ) as Record< string, unknown >;
	const sections =
		row.sections && typeof row.sections === 'object' && ! Array.isArray( row.sections )
			? ( row.sections as Record< string, unknown > )
			: {};

	return {
		...row,
		kind: asString( row.kind ),
		schema_version: asNumber( row.schema_version ),
		exported_at: typeof row.exported_at === 'string' ? row.exported_at : null,
		sections,
	};
}

/** Normalise a preview/apply response. */
export function asWorkspaceImportResult( raw: unknown ): WorkspaceImportResult {
	const outer = ( raw ?? {} ) as Record< string, unknown >;
	const envelope = outer.data ?? outer;
	const row = ( envelope ?? {} ) as Record< string, unknown >;
	const counts = ( row.counts ?? {} ) as Record< string, unknown >;

	return {
		workspace_id: asString( row.workspace_id ),
		policy: asString( row.policy, 'skip' ),
		dry_run: row.dry_run !== false,
		counts: {
			create: asNumber( counts.create ),
			update: asNumber( counts.update ),
			skip: asNumber( counts.skip ),
		},
		conflicts: Array.isArray( row.conflicts ) ? row.conflicts.map( String ) : [],
		unknown: Array.isArray( row.unknown ) ? row.unknown.map( String ) : [],
		writes: row.writes === true,
	};
}

/** Normalise the stored snapshot summary. */
export function asWorkspaceSnapshotSummary( raw: unknown ): WorkspaceSnapshotSummary {
	const outer = ( raw ?? {} ) as Record< string, unknown >;
	const envelope = outer.data ?? outer;
	const row = ( envelope ?? {} ) as Record< string, unknown >;
	const sections = ( row.sections ?? {} ) as Record< string, unknown >;
	const counts: Record< string, number > = {};

	for ( const [ key, value ] of Object.entries( sections ) ) {
		counts[ key ] = asNumber( value );
	}

	return {
		workspace_id: asString( row.workspace_id ),
		stored: row.stored === true,
		updated_at: asString( row.updated_at ),
		sections: counts,
		unknown: Array.isArray( row.unknown ) ? row.unknown.map( String ) : [],
	};
}

export class CrmWorkspaceClient extends CrmHttp {
	/** List the sections this host can export, with counts. */
	async sections( signal?: AbortSignal ): Promise< WorkspaceSectionsResponse > {
		const raw = await this.getJson< unknown >( '/workspace/sections', undefined, signal );
		const outer = ( raw ?? {} ) as Record< string, unknown >;
		const envelope = ( outer.data ?? outer ) as Record< string, unknown >;
		const rows = Array.isArray( envelope.sections ) ? envelope.sections : [];

		return {
			workspace_id: asString( envelope.workspace_id, 'default' ),
			sections: rows.map( toSection ).filter( ( section ) => section.key !== '' ),
		};
	}

	/** Build a bundle for the selected section keys. */
	async exportBundle( sectionKeys: string[], signal?: AbortSignal ): Promise< WorkspaceBundle > {
		const params = new URLSearchParams();
		for ( const key of sectionKeys ) {
			params.append( 'sections[]', key );
		}
		const raw = await this.getJson< unknown >( '/workspace/export', params, signal );

		return asWorkspaceBundle( raw );
	}

	/** Read the stored snapshot summary for one workspace. */
	async snapshot(
		workspaceId: string,
		signal?: AbortSignal
	): Promise< WorkspaceSnapshotSummary > {
		const params = new URLSearchParams( { workspace_id: workspaceId } );
		const raw = await this.getJson< unknown >( '/workspace/snapshot', params, signal );

		return asWorkspaceSnapshotSummary( raw );
	}

	/** Preview an import; the server writes nothing. */
	async preview(
		workspaceId: string,
		bundle: WorkspaceBundle,
		policy: WorkspacePolicy
	): Promise< WorkspaceImportResult > {
		const raw = await this.postJson< unknown >( '/workspace/preview', {
			workspace_id: workspaceId,
			bundle,
			policy,
		} );

		return asWorkspaceImportResult( raw );
	}

	/** Apply an import after the operator has confirmed the preview. */
	async apply(
		workspaceId: string,
		bundle: WorkspaceBundle,
		policy: WorkspacePolicy
	): Promise< WorkspaceImportResult > {
		const raw = await this.postJson< unknown >( '/workspace/import', {
			workspace_id: workspaceId,
			bundle,
			policy,
			confirm: true,
		} );

		return asWorkspaceImportResult( raw );
	}
}
