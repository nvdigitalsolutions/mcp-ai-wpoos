// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview WorkspacePage — CRM workspace export and import (Proposal 194, P2-A).
 *
 * The export picker lists the sections this host can read and exports only the
 * allowlisted ones. The import follows the console's established bulk-import
 * pattern: a dry run is mandatory, the preview reports create/update/skip
 * counts plus conflicts and unknown sections, and apply stays disabled until
 * that preview succeeds. An overwrite additionally needs an explicit
 * acknowledgement.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { useCallback, useEffect, useMemo, useState, type ChangeEvent, type JSX } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { useBootstrap } from '../../../hooks/useBootstrap';
import { useUIStore } from '../../../stores/uiStore';
import { CapabilityNotice } from '../../../components/shared/CapabilityNotice';
import {
	CrmWorkspaceClient,
	WORKSPACE_POLICIES,
	asWorkspaceBundle,
	type WorkspaceBundle,
	type WorkspaceImportResult,
	type WorkspacePolicy,
	type WorkspaceSectionInfo,
	type WorkspaceSnapshotSummary,
} from '../api/workspace';

/** Maximum bundle size accepted in the picker, matching the server store guard. */
export const MAX_BUNDLE_BYTES = 1048576;

export interface WorkspacePageProps {
	/** Injected client for tests; the page builds one from bootstrap otherwise. */
	client?: CrmWorkspaceClient;
}

function errorMessage( cause: unknown, fallback: string ): string {
	return cause instanceof Error && cause.message ? cause.message : fallback;
}

function today(): string {
	return new Date().toISOString().slice( 0, 10 );
}

function sectionCountText( count: number ): string {
	return sprintf(
		/* translators: %d: number of records in a section. */
		__( '%d record(s)', 'nvoos-pro-spa' ),
		count,
	);
}

export function WorkspacePage( { client: injectedClient }: WorkspacePageProps ): JSX.Element {
	const { runtime, loading: bootstrapLoading } = useBootstrap();
	const addToast = useUIStore( ( store ) => store.addToast );

	const endpoint = runtime?.endpoints.crm ?? '';
	const nonce = runtime?.nonce ?? '';

	const client = useMemo(
		() => injectedClient ?? new CrmWorkspaceClient( { endpoint, nonce } ),
		[ injectedClient, endpoint, nonce ],
	);

	const [ workspaceId, setWorkspaceId ] = useState( 'default' );
	const [ sections, setSections ] = useState< WorkspaceSectionInfo[] >( [] );
	const [ selected, setSelected ] = useState< Set< string > >( new Set() );
	const [ sectionsLoading, setSectionsLoading ] = useState( false );
	const [ sectionsError, setSectionsError ] = useState< string | null >( null );

	const [ snapshot, setSnapshot ] = useState< WorkspaceSnapshotSummary | null >( null );
	const [ snapshotLoading, setSnapshotLoading ] = useState( false );

	const [ exporting, setExporting ] = useState( false );
	const [ exportError, setExportError ] = useState< string | null >( null );

	const [ bundle, setBundle ] = useState< WorkspaceBundle | null >( null );
	const [ bundleName, setBundleName ] = useState( '' );
	const [ fileError, setFileError ] = useState< string | null >( null );
	const [ policy, setPolicy ] = useState< WorkspacePolicy >( 'skip' );
	const [ preview, setPreview ] = useState< WorkspaceImportResult | null >( null );
	const [ previewing, setPreviewing ] = useState( false );
	const [ importError, setImportError ] = useState< string | null >( null );
	const [ applying, setApplying ] = useState( false );
	const [ acknowledged, setAcknowledged ] = useState( false );
	const [ applied, setApplied ] = useState< WorkspaceImportResult | null >( null );

	const loadSections = useCallback( () => {
		if ( ! client || ( ! injectedClient && ! endpoint ) ) {
			return () => undefined;
		}

		const controller = new AbortController();
		setSectionsLoading( true );
		setSectionsError( null );

		client
			.sections( controller.signal )
			.then( ( response ) => {
				setSections( response.sections );
				setSelected(
					new Set(
						response.sections
							.filter( ( section ) => section.default )
							.map( ( section ) => section.key )
					)
				);
				setSectionsLoading( false );
			} )
			.catch( ( cause: unknown ) => {
				if ( cause instanceof Error && cause.name === 'AbortError' ) {
					return;
				}
				setSectionsError( errorMessage( cause, __( 'Failed to load the export sections.', 'nvoos-pro-spa' ) ) );
				setSectionsLoading( false );
			} );

		return () => controller.abort();
	}, [ client, endpoint, injectedClient ] );

	const loadSnapshot = useCallback( () => {
		if ( ! client || ( ! injectedClient && ! endpoint ) ) {
			return () => undefined;
		}

		const controller = new AbortController();
		setSnapshotLoading( true );

		client
			.snapshot( workspaceId, controller.signal )
			.then( ( summary ) => {
				setSnapshot( summary );
				setSnapshotLoading( false );
			} )
			.catch( () => {
				setSnapshotLoading( false );
			} );

		return () => controller.abort();
	}, [ client, endpoint, injectedClient, workspaceId ] );

	useEffect( () => loadSections(), [ loadSections ] );
	useEffect( () => loadSnapshot(), [ loadSnapshot ] );

	// Any change to the bundle, target or policy invalidates the preview.
	useEffect( () => {
		setPreview( null );
		setApplied( null );
		setAcknowledged( false );
		setImportError( null );
	}, [ bundle, policy, workspaceId ] );

	const supported = useMemo(
		() => sections.filter( ( section ) => section.supported ),
		[ sections ]
	);

	const toggleSection = ( key: string, checked: boolean ): void => {
		setSelected( ( current ) => {
			const next = new Set( current );
			if ( checked ) {
				next.add( key );
			} else {
				next.delete( key );
			}
			return next;
		} );
	};

	const onFile = async ( event: ChangeEvent< HTMLInputElement > ): Promise< void > => {
		const file = event.target.files?.[ 0 ];

		setFileError( null );
		setBundle( null );
		setBundleName( '' );

		if ( ! file ) {
			return;
		}

		if ( file.size > MAX_BUNDLE_BYTES ) {
			setFileError( __( 'That bundle is larger than the 1 MB import limit.', 'nvoos-pro-spa' ) );
			return;
		}

		try {
			const parsed = JSON.parse( await file.text() );
			const next = asWorkspaceBundle( parsed );

			if ( 'nvoos-crm-workspace' !== next.kind ) {
				setFileError( __( 'That file is not a CRM workspace bundle.', 'nvoos-pro-spa' ) );
				return;
			}

			if ( 1 !== next.schema_version ) {
				setFileError(
					sprintf(
						/* translators: %d: schema version found in the file. */
						__( 'Schema version %d is not supported.', 'nvoos-pro-spa' ),
						next.schema_version
					)
				);
				return;
			}

			setBundle( next );
			setBundleName( file.name );
		} catch {
			setFileError( __( 'That file is not valid JSON.', 'nvoos-pro-spa' ) );
		}
	};

	const exportNow = async (): Promise< void > => {
		setExporting( true );
		setExportError( null );

		try {
			const built = await client.exportBundle( Array.from( selected ) );
			const blob = new Blob( [ JSON.stringify( built, null, 2 ) ], {
				type: 'application/json',
			} );
			const url = URL.createObjectURL( blob );
			const link = document.createElement( 'a' );

			link.href = url;
			link.download = `nvoos-crm-workspace-${ today() }.json`;
			link.click();
			URL.revokeObjectURL( url );

			addToast( __( 'Workspace bundle exported.', 'nvoos-pro-spa' ), 'success' );
		} catch ( cause ) {
			setExportError( errorMessage( cause, __( 'Failed to export the workspace.', 'nvoos-pro-spa' ) ) );
		} finally {
			setExporting( false );
		}
	};

	const runPreview = async (): Promise< void > => {
		if ( ! bundle ) {
			return;
		}

		setPreviewing( true );
		setImportError( null );
		setApplied( null );

		try {
			const result = await client.preview( workspaceId, bundle, policy );
			setPreview( result );
		} catch ( cause ) {
			setPreview( null );
			setImportError( errorMessage( cause, __( 'Failed to preview the import.', 'nvoos-pro-spa' ) ) );
		} finally {
			setPreviewing( false );
		}
	};

	const applyNow = async (): Promise< void > => {
		if ( ! bundle || ! preview ) {
			return;
		}

		setApplying( true );
		setImportError( null );

		try {
			const result = await client.apply( workspaceId, bundle, policy );
			setApplied( result );
			setPreview( null );
			addToast( __( 'Workspace snapshot imported.', 'nvoos-pro-spa' ), 'success' );
			loadSnapshot();
		} catch ( cause ) {
			setImportError( errorMessage( cause, __( 'Failed to apply the import.', 'nvoos-pro-spa' ) ) );
		} finally {
			setApplying( false );
		}
	};

	if ( ! injectedClient && bootstrapLoading ) {
		return (
			<p className="nvoos-pro-spa-tools-page__empty" role="status">
				{ __( 'Loading…', 'nvoos-pro-spa' ) }
			</p>
		);
	}

	if ( ! injectedClient && ! endpoint ) {
		return (
			<CapabilityNotice
				title={ __( 'Workspace unavailable', 'nvoos-pro-spa' ) }
				message={ __( 'The CRM endpoint is not exposed by this site.', 'nvoos-pro-spa' ) }
			/>
		);
	}

	const overwrite = 'overwrite' === policy;
	const canExport = ! exporting && selected.size > 0;
	const canPreview = ! previewing && bundle !== null;
	const canApply =
		! applying &&
		preview !== null &&
		( ! overwrite || acknowledged );

	return (
		<section className="nvoos-pro-spa-crm-workspace" aria-label={ __( 'Workspace', 'nvoos-pro-spa' ) }>
			<p className="nvoos-pro-spa-page__subtitle">
				{ __(
					'Export CRM configuration as a portable bundle, or preview and import one. Contacts, messages, consent and credentials are never part of a bundle.',
					'nvoos-pro-spa'
				) }
			</p>

			<div className="nvoos-pro-spa-crm-workspace__grid">
				<div className="nvoos-pro-spa-crm-workspace__panel">
					<h3 className="nvoos-pro-spa-crm-workspace__title">{ __( 'Export', 'nvoos-pro-spa' ) }</h3>
					<p className="nvoos-pro-spa-crm-workspace__hint">
						{ __( 'Choose the sections to include. Counts come from this site.', 'nvoos-pro-spa' ) }
					</p>

					{ sectionsError ? (
						<div className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--error" role="alert">
							<p>{ sectionsError }</p>
							<button type="button" className="nvoos-pro-spa-page__retry" onClick={ () => loadSections() }>
								{ __( 'Retry', 'nvoos-pro-spa' ) }
							</button>
						</div>
					) : null }

					<fieldset className="nvoos-pro-spa-crm-workspace__sections" disabled={ sectionsLoading }>
						<legend className="nvoos-pro-spa-crm-workspace__legend">
							{ __( 'Sections', 'nvoos-pro-spa' ) }
						</legend>

						{ sections.map( ( section ) => (
							<label key={ section.key } className="nvoos-pro-spa-crm-workspace__section">
								<input
									type="checkbox"
									checked={ selected.has( section.key ) }
									disabled={ ! section.supported }
									onChange={ ( event ) => toggleSection( section.key, event.target.checked ) }
								/>
								<span className="nvoos-pro-spa-crm-workspace__section-label">
									{ section.label }
									{ section.supported ? (
										<span className="nvoos-pro-spa-crm-workspace__count">
											{ sectionCountText( section.count ) }
										</span>
									) : (
										<span className="nvoos-pro-spa-crm-workspace__reason">{ section.reason }</span>
									) }
								</span>
							</label>
						) ) }
					</fieldset>

					<div className="nvoos-pro-spa-crm-workspace__actions">
						<button
							type="button"
							className="nvoos-pro-spa-page__retry"
							disabled={ supported.length === 0 || sectionsLoading }
							onClick={ () =>
								setSelected( new Set( supported.map( ( section ) => section.key ) ) )
							}
						>
							{ __( 'Select all supported', 'nvoos-pro-spa' ) }
						</button>
						<button
							type="button"
							className="nvoos-pro-spa-page__retry nvoos-pro-spa-page__retry--primary"
							disabled={ ! canExport }
							onClick={ () => void exportNow() }
						>
							{ exporting
								? __( 'Exporting…', 'nvoos-pro-spa' )
								: __( 'Export bundle', 'nvoos-pro-spa' ) }
						</button>
					</div>

					{ exportError ? (
						<p className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--error" role="alert">
							{ exportError }
						</p>
					) : null }

					<h3 className="nvoos-pro-spa-crm-workspace__title">{ __( 'Stored snapshot', 'nvoos-pro-spa' ) }</h3>
					{ snapshotLoading ? (
						<p className="nvoos-pro-spa-crm-workspace__hint" role="status">
							{ __( 'Loading…', 'nvoos-pro-spa' ) }
						</p>
					) : snapshot && snapshot.stored ? (
						<div className="nvoos-pro-spa-crm-workspace__snapshot">
							<p>
								{ sprintf(
									/* translators: %s: last-import timestamp. */
									__( 'Last imported %s.', 'nvoos-pro-spa' ),
									snapshot.updated_at || __( 'at an unknown time', 'nvoos-pro-spa' )
								) }
							</p>
							<ul>
								{ Object.entries( snapshot.sections ).map( ( [ key, count ] ) => (
									<li key={ key }>
										<code>{ key }</code> — { count }
									</li>
								) ) }
							</ul>
							{ snapshot.unknown.length > 0 ? (
								<p>
									{ sprintf(
										/* translators: %s: comma-separated section names. */
										__( 'Preserved for a newer version: %s.', 'nvoos-pro-spa' ),
										snapshot.unknown.join( ', ' )
									) }
								</p>
							) : null }
						</div>
					) : (
						<p className="nvoos-pro-spa-crm-workspace__hint">
							{ __( 'No snapshot is stored for this workspace yet.', 'nvoos-pro-spa' ) }
						</p>
					) }
				</div>

				<div className="nvoos-pro-spa-crm-workspace__panel">
					<h3 className="nvoos-pro-spa-crm-workspace__title">{ __( 'Import', 'nvoos-pro-spa' ) }</h3>
					<p className="nvoos-pro-spa-crm-workspace__hint">
						{ __(
							'Pick a bundle, choose how conflicts are handled, then preview before applying. Nothing is stored until you apply.',
							'nvoos-pro-spa'
						) }
					</p>

					<label className="nvoos-pro-spa-crm-workspace__field">
						<span>{ __( 'Workspace id', 'nvoos-pro-spa' ) }</span>
						<input
							type="text"
							value={ workspaceId }
							maxLength={ 100 }
							onChange={ ( event ) => setWorkspaceId( event.target.value ) }
						/>
					</label>

					<label className="nvoos-pro-spa-crm-workspace__field">
						<span>{ __( 'Bundle file', 'nvoos-pro-spa' ) }</span>
						<input
							type="file"
							accept="application/json,.json"
							onChange={ ( event ) => void onFile( event ) }
						/>
					</label>

					{ fileError ? (
						<p className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--error" role="alert">
							{ fileError }
						</p>
					) : null }

					{ bundle ? (
						<p className="nvoos-pro-spa-crm-workspace__hint" role="status">
							{ sprintf(
								/* translators: 1: file name, 2: number of sections. */
								__( '%1$s — %2$d section(s).', 'nvoos-pro-spa' ),
								bundleName,
								Object.keys( bundle.sections ).length
							) }
						</p>
					) : null }

					<fieldset className="nvoos-pro-spa-crm-workspace__policies">
						<legend className="nvoos-pro-spa-crm-workspace__legend">
							{ __( 'Conflict policy', 'nvoos-pro-spa' ) }
						</legend>
						{ WORKSPACE_POLICIES.map( ( value ) => (
							<label key={ value } className="nvoos-pro-spa-crm-workspace__policy">
								<input
									type="radio"
									name="workspace-policy"
									value={ value }
									checked={ value === policy }
									onChange={ () => setPolicy( value ) }
								/>
								<span>{ policyLabel( value ) }</span>
							</label>
						) ) }
						<p className="nvoos-pro-spa-crm-workspace__hint">
							{ policyHint( policy ) }
						</p>
					</fieldset>

					{ overwrite ? (
						<label className="nvoos-pro-spa-crm-workspace__ack">
							<input
								type="checkbox"
								checked={ acknowledged }
								onChange={ ( event ) => setAcknowledged( event.target.checked ) }
							/>
							<span>
								{ __(
									'I understand overwrite may replace records that are newer on this site.',
									'nvoos-pro-spa'
								) }
							</span>
						</label>
					) : null }

					<div className="nvoos-pro-spa-crm-workspace__actions">
						<button
							type="button"
							className="nvoos-pro-spa-page__retry"
							disabled={ ! canPreview }
							onClick={ () => void runPreview() }
						>
							{ previewing
								? __( 'Previewing…', 'nvoos-pro-spa' )
								: __( 'Preview import', 'nvoos-pro-spa' ) }
						</button>
						<button
							type="button"
							className="nvoos-pro-spa-page__retry nvoos-pro-spa-page__retry--primary"
							disabled={ ! canApply }
							onClick={ () => void applyNow() }
						>
							{ applying
								? __( 'Applying…', 'nvoos-pro-spa' )
								: __( 'Apply import', 'nvoos-pro-spa' ) }
						</button>
					</div>

					{ importError ? (
						<p className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--error" role="alert">
							{ importError }
						</p>
					) : null }

					{ preview ? <PreviewSummary result={ preview } applied={ false } /> : null }
					{ applied ? <PreviewSummary result={ applied } applied /> : null }
				</div>
			</div>
		</section>
	);
}

function policyLabel( policy: WorkspacePolicy ): string {
	switch ( policy ) {
		case 'merge':
			return __( 'Merge — keep newer local records', 'nvoos-pro-spa' );
		case 'overwrite':
			return __( 'Overwrite — replace local records', 'nvoos-pro-spa' );
		default:
			return __( 'Skip — keep every existing record', 'nvoos-pro-spa' );
	}
}

function policyHint( policy: WorkspacePolicy ): string {
	switch ( policy ) {
		case 'merge':
			return __(
				'Matching ids are updated unless the local record has a newer timestamp; those are reported as conflicts.',
				'nvoos-pro-spa'
			);
		case 'overwrite':
			return __(
				'Matching ids are replaced. Use this only when this site should mirror the bundle.',
				'nvoos-pro-spa'
			);
		default:
			return __( 'Matching ids are left untouched. New ids are created.', 'nvoos-pro-spa' );
	}
}

function PreviewSummary( {
	result,
	applied,
}: {
	result: WorkspaceImportResult;
	applied: boolean;
} ): JSX.Element {
	return (
		<div className="nvoos-pro-spa-crm-workspace__notice" role="status">
			<p>
				<strong>
					{ applied ? __( 'Applied.', 'nvoos-pro-spa' ) : __( 'Dry run — nothing was written.', 'nvoos-pro-spa' ) }
				</strong>{ ' ' }
				{ sprintf(
					/* translators: 1: created, 2: updated, 3: skipped. */
					__( 'Create %1$d · Update %2$d · Skip %3$d', 'nvoos-pro-spa' ),
					result.counts.create,
					result.counts.update,
					result.counts.skip
				) }
			</p>

			{ result.conflicts.length > 0 ? (
				<p>
					{ sprintf(
						/* translators: %d: number of conflicts. */
						__( '%d conflict(s) kept the local record:', 'nvoos-pro-spa' ),
						result.conflicts.length
					) }{ ' ' }
					<code>{ result.conflicts.join( ', ' ) }</code>
				</p>
			) : null }

			{ result.unknown.length > 0 ? (
				<p>
					{ sprintf(
						/* translators: %s: comma-separated unknown section names. */
						__( 'Preserved for a newer version: %s.', 'nvoos-pro-spa' ),
						result.unknown.join( ', ' )
					) }
				</p>
			) : null }
		</div>
	);
}
