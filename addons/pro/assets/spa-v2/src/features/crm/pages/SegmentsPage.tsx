// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview SegmentsPage — saved segments, the rule builder and the audience preview
 * (Proposal 195 S4).
 *
 * The builder edits the closed field/operator vocabulary; the preview always
 * reports how many contacts were scanned and whether the scan was truncated.
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { useEffect, useMemo, useState, type JSX } from 'react';
import { __ } from '@wordpress/i18n';
import { useBootstrap } from '../../../hooks/useBootstrap';
import { useUIStore } from '../../../stores/uiStore';
import {
	DataTable,
	type DataTableColumn,
	type DataTableRow,
} from '../../../components/shared/DataTable';
import { CapabilityNotice } from '../../../components/shared/CapabilityNotice';
import {
	SegmentsClient,
	type CrmSegment,
	type CrmSegmentPreview,
	type CrmSegmentSavePayload,
} from '../api/segments';
import { SegmentBuilder } from '../components/SegmentBuilder';
import { AudiencePreview } from '../components/AudiencePreview';

export function SegmentsPage(): JSX.Element {
	const { runtime, loading: bootstrapLoading } = useBootstrap();
	const endpoint = runtime?.endpoints.crm ?? '';
	const nonce = runtime?.nonce ?? '';
	const addToast = useUIStore( ( store ) => store.addToast );

	const client = useMemo( () => new SegmentsClient( { endpoint, nonce } ), [ endpoint, nonce ] );

	const [ segments, setSegments ] = useState< CrmSegment[] >( [] );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const [ reloadToken, setReloadToken ] = useState( 0 );
	const [ editing, setEditing ] = useState< CrmSegment | null >( null );
	const [ creating, setCreating ] = useState( false );
	const [ saving, setSaving ] = useState( false );
	const [ preview, setPreview ] = useState< CrmSegmentPreview | null >( null );
	const [ previewName, setPreviewName ] = useState( '' );
	const [ previewLoading, setPreviewLoading ] = useState( false );
	const [ previewError, setPreviewError ] = useState< string | null >( null );

	useEffect( () => {
		if ( ! endpoint ) {
			return;
		}
		const controller = new AbortController();
		setLoading( true );
		setError( null );
		client
			.list( controller.signal )
			.then( ( rows ) => {
				setSegments( rows );
				setLoading( false );
			} )
			.catch( ( err: unknown ) => {
				if ( err instanceof Error && err.name === 'AbortError' ) {
					return;
				}
				setError( err instanceof Error ? err.message : __( 'Failed to load segments.', 'nvoos-pro-spa' ) );
				setLoading( false );
			} );

		return () => controller.abort();
	}, [ client, endpoint, reloadToken ] );

	const saveSegment = ( payload: CrmSegmentSavePayload ): void => {
		setSaving( true );
		client
			.save( payload )
			.then( ( segment ) => {
				setSaving( false );
				setCreating( false );
				setEditing( null );
				addToast( __( 'Segment saved.', 'nvoos-pro-spa' ), 'success' );
				setReloadToken( ( token ) => token + 1 );
				setPreview( null );
				setPreviewName( segment.name );
			} )
			.catch( ( err: unknown ) => {
				setSaving( false );
				addToast(
					err instanceof Error ? err.message : __( 'Failed to save the segment.', 'nvoos-pro-spa' ),
					'error'
				);
			} );
	};

	const loadPreview = ( segment: CrmSegment ): void => {
		setPreviewName( segment.name );
		setPreviewLoading( true );
		setPreviewError( null );
		client
			.preview( segment.id, { limit: 10, maxScan: 2000 } )
			.then( ( data ) => {
				setPreview( data );
				setPreviewLoading( false );
			} )
			.catch( ( err: unknown ) => {
				setPreviewLoading( false );
				setPreviewError(
					err instanceof Error ? err.message : __( 'Failed to preview the segment.', 'nvoos-pro-spa' )
				);
			} );
	};

	const columns = useMemo< DataTableColumn[] >(
		() => [
			{ key: 'name', label: __( 'Segment', 'nvoos-pro-spa' ), width: 'minmax(180px, 1fr)' },
			{ key: 'description', label: __( 'Description', 'nvoos-pro-spa' ), className: 'nvoos-pro-spa-tools-list__cell--desc', width: 'minmax(200px, 1.2fr)' },
			{ key: 'status', label: __( 'Status', 'nvoos-pro-spa' ), width: '110px' },
			{ key: 'actions', label: __( 'Actions', 'nvoos-pro-spa' ), width: '220px' },
		],
		[]
	);

	const rows = useMemo< DataTableRow[] >(
		() =>
			segments.map( ( segment ) => ( {
				id: segment.id,
				cells: [
					segment.name,
					segment.description || '—',
					<span className="nvoos-pro-spa-tools-list__badge">{ segment.status }</span>,
					<span className="nvoos-pro-spa-crm-actions">
						<button
							type="button"
							className="nvoos-pro-spa-page__retry nvoos-pro-spa-page__retry--small"
							onClick={ () => loadPreview( segment ) }
						>
							{ __( 'Preview', 'nvoos-pro-spa' ) }
						</button>
						<button
							type="button"
							className="nvoos-pro-spa-page__retry nvoos-pro-spa-page__retry--small"
							onClick={ () => {
								setEditing( segment );
								setCreating( false );
							} }
						>
							{ __( 'Edit', 'nvoos-pro-spa' ) }
						</button>
					</span>,
				],
			} ) ),
		[ segments ]
	);

	if ( bootstrapLoading ) {
		return (
			<p className="nvoos-pro-spa-tools-page__empty" role="status">
				{ __( 'Loading…', 'nvoos-pro-spa' ) }
			</p>
		);
	}

	if ( ! endpoint ) {
		return (
			<CapabilityNotice
				title={ __( 'Segments unavailable', 'nvoos-pro-spa' ) }
				message={ __( 'The CRM endpoint is not exposed by this site.', 'nvoos-pro-spa' ) }
			/>
		);
	}

	return (
		<section aria-label={ __( 'Segments', 'nvoos-pro-spa' ) }>
			<div className="nvoos-pro-spa-crm-toolbar">
				<p className="nvoos-pro-spa-page__subtitle">
					{ __( 'Reusable audience rules. Previews count matching contacts without sending.', 'nvoos-pro-spa' ) }
				</p>
				<button
					type="button"
					className="nvoos-pro-spa-page__retry nvoos-pro-spa-page__retry--primary"
					onClick={ () => {
						setCreating( true );
						setEditing( null );
					} }
				>
					{ __( 'New segment', 'nvoos-pro-spa' ) }
				</button>
			</div>

			{ error ? (
				<div className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--error" role="alert">
					<p>{ error }</p>
					<button
						type="button"
						className="nvoos-pro-spa-page__retry"
						onClick={ () => setReloadToken( ( token ) => token + 1 ) }
					>
						{ __( 'Retry', 'nvoos-pro-spa' ) }
					</button>
				</div>
			) : null }

			<DataTable
				columns={ columns }
				rows={ rows }
				caption={ __( 'Segments', 'nvoos-pro-spa' ) }
				busy={ loading }
				empty={ __( 'No segments yet.', 'nvoos-pro-spa' ) }
			/>

			{ creating || editing ? (
				<SegmentBuilder
					key={ editing?.id ?? 'new' }
					initial={ editing }
					busy={ saving }
					onSave={ saveSegment }
					onCancel={ () => {
						setCreating( false );
						setEditing( null );
					} }
				/>
			) : null }

			{ preview || previewLoading || previewError ? (
				<>
					<h3 className="nvoos-pro-spa-crm-builder__title">
						{ previewName
							? __( 'Audience preview: ', 'nvoos-pro-spa' ) + previewName
							: __( 'Audience preview', 'nvoos-pro-spa' ) }
					</h3>
					<AudiencePreview preview={ preview } loading={ previewLoading } error={ previewError } />
				</>
			) : null }
		</section>
	);
}
