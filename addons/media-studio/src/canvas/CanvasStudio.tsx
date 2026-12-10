// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Canvas Studio root component.
 *
 * Owns the document, history and polling loops, and composes the stage, inspector and proof surfaces.
 */

import { __ } from '@wordpress/i18n';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { CanvasStage, type MaskTool } from './CanvasStage';
import { canvasApi, type BrandPayload } from './useCanvasApi';
import { CANVAS_RECIPES, recipeById, type RecipeField } from './recipes';
import {
	clearMask,
	createMaskCanvas,
	drawBrushMask,
	drawLassoMask,
	drawRectMask,
	exportMaskDataUrl,
	imageSize,
	invertMask,
	maskHasWhitePixel,
	normaliseRect,
	type Point,
	type Rect,
} from './mask';
import {
	addRasterLayer,
	addReference,
	addTextLayer,
	documentSummary,
	duplicateLayer,
	estimateCost,
	layerAttachmentId,
	moveLayer,
	normaliseDocument,
	normaliseSize,
	removeLayer,
	removeReference,
	topRasterLayer,
	updateLayer,
	updateLayerTransform,
	type CanvasDocument,
	type CanvasLayer,
} from './document';
import { useDocumentHistory } from './useDocumentHistory';
import { auditDocument } from './contrast';
import { Inspector } from './Inspector';
import { EditGraphPanel } from './EditGraphPanel';
import { ProofView } from './ProofView';
import { BrandPanel } from './BrandPanel';
import { ReferenceStrip } from './ReferenceStrip';
import '../styles/canvas-studio.css';

interface CanvasStudioProps {
	documentId?: number | string;
	src?: string;
	toolkit?: string;
}

interface WpMediaAttachment {
	id: number;
	url: string;
	width?: number;
	height?: number;
	mime?: string;
	title?: string;
}

interface WpMediaFrame {
	on: ( event: 'select', callback: () => void ) => void;
	open: () => void;
	state: () => { get: ( key: 'selection' ) => { toJSON: () => WpMediaAttachment[] } };
}

interface WpMediaGlobal {
	media?: ( options: {
		title: string;
		library: { type: string };
		multiple: boolean;
		button?: { text: string };
	} ) => WpMediaFrame;
}

type Notice = { type: 'info' | 'success' | 'error'; message: string } | null;

function numericId( document: CanvasDocument | null ): number {
	if ( ! document?.id ) {
		return 0;
	}

	return Number( String( document.id ).replace( /^cnv_/, '' ) );
}

function fieldValue( values: Record< string, unknown >, key: string ): string {
	const value = values[ key ];

	if ( Array.isArray( value ) ) {
		return value.map( String ).join( '\n' );
	}

	return value === undefined || value === null ? '' : String( value );
}

function renderField(
	field: RecipeField,
	values: Record< string, unknown >,
	onChange: ( key: string, value: unknown ) => void
) {
	const value = fieldValue( values, field.key );

	if ( field.type === 'select' ) {
		return (
			<select
				id={ `nvoos-canvas-field-${ field.key }` }
				value={ value }
				onChange={ ( event ) => onChange( field.key, event.target.value ) }
			>
				{ ( field.options ?? [] ).map( ( option ) => (
					<option key={ option.value } value={ option.value }>
						{ option.label }
					</option>
				) ) }
			</select>
		);
	}

	if ( field.type === 'color' ) {
		return (
			<input
				id={ `nvoos-canvas-field-${ field.key }` }
				type="color"
				value={ value || '#000000' }
				onChange={ ( event ) => onChange( field.key, event.target.value ) }
			/>
		);
	}

	if ( field.type === 'number' ) {
		return (
			<input
				id={ `nvoos-canvas-field-${ field.key }` }
				type="number"
				value={ value }
				onChange={ ( event ) => onChange( field.key, event.target.value ) }
			/>
		);
	}

	if ( field.type === 'textarea' || field.type === 'list' ) {
		return (
			<textarea
				id={ `nvoos-canvas-field-${ field.key }` }
				rows={ field.type === 'list' ? 4 : 3 }
				placeholder={ field.placeholder }
				value={ value }
				onChange={ ( event ) => onChange( field.key, event.target.value ) }
			/>
		);
	}

	return (
		<input
			id={ `nvoos-canvas-field-${ field.key }` }
			type="text"
			placeholder={ field.placeholder }
			value={ value }
			onChange={ ( event ) => onChange( field.key, event.target.value ) }
		/>
	);
}

function isTypingTarget( target: EventTarget | null ): boolean {
	const element = target as HTMLElement | null;

	return Boolean(
		element &&
			( element.tagName === 'INPUT' ||
				element.tagName === 'TEXTAREA' ||
				element.tagName === 'SELECT' ||
				element.isContentEditable )
	);
}

export function CanvasStudio( { documentId, src }: CanvasStudioProps ) {
	const history = useDocumentHistory< CanvasDocument >( null );
	const document = history.present;
	const [ updatedAt, setUpdatedAt ] = useState( '' );
	const updatedAtRef = useRef( '' );
	const firstAutosave = useRef( true );
	const [ selectedId, setSelectedId ] = useState< string | null >( null );
	const [ busy, setBusy ] = useState( '' );
	const [ notice, setNotice ] = useState< Notice >( null );
	const [ saveState, setSaveState ] = useState< 'idle' | 'saving' | 'saved' | 'error' >( 'idle' );
	const [ recipeId, setRecipeId ] = useState( 'precise-edit' );
	const initialRecipe = recipeById( 'precise-edit' ) ?? CANVAS_RECIPES[ 0 ];
	const [ values, setValues ] = useState< Record< string, unknown > >( { ...initialRecipe.defaults } );
	const [ availableRecipes, setAvailableRecipes ] = useState< Set< string > | null >( null );
	const [ maskMode, setMaskMode ] = useState( false );
	const [ maskTool, setMaskTool ] = useState< MaskTool >( 'rect' );
	const [ brushSize, setBrushSize ] = useState( 48 );
	const [ maskErase, setMaskErase ] = useState( false );
	const [ maskStart, setMaskStart ] = useState< Point | null >( null );
	const [ maskRect, setMaskRect ] = useState< Rect | null >( null );
	const [ maskPoints, setMaskPoints ] = useState< Point[] >( [] );
	const [maskCanvas, setMaskCanvas] = useState< HTMLCanvasElement | null >( null );
	const [maskBaseSize, setMaskBaseSize] = useState< { width: number; height: number } | null >( null );
	const [ maskVersion, setMaskVersion ] = useState( 0 );
	const [ maskId, setMaskId ] = useState< number | null >( null );
	const pointerDown = useRef( false );
	const maskScale = useRef( { x: 1, y: 1 } );
	const [ exportUrl, setExportUrl ] = useState( '' );
	const [ proofOpen, setProofOpen ] = useState( false );
	const [ compareUrl, setCompareUrl ] = useState( '' );
	const [ brand, setBrand ] = useState< BrandPayload | null >( null );
	const [ pollingOp, setPollingOp ] = useState( '' );
	const [ zoom, setZoom ] = useState( 1 );
	const [ pan, setPan ] = useState< Point >( { x: 0, y: 0 } );
	const [ overrideBrand, setOverrideBrand ] = useState( false );
	const [ overrideReason, setOverrideReason ] = useState( '' );
	const [ sidePanel, setSidePanel ] = useState< 'inspector' | 'brand' | 'recipes' >( 'inspector' );

	// Recipe availability comes from the server so a site without an AI provider
	// never shows controls that would fail.
	useEffect( () => {
		let cancelled = false;

		canvasApi
			.getRecipes()
			.then( ( payload ) => {
				if ( cancelled ) {
					return;
				}

				const rows = payload?.recipes ?? {};
				const list = Array.isArray( rows ) ? rows : Object.values( rows );
				const ids = new Set< string >();

				list.forEach( ( row ) => {
					const item = row as { id?: string; available?: boolean };

					if ( item && item.available !== false && typeof item.id === 'string' ) {
						ids.add( item.id );
					}
				} );

				setAvailableRecipes( ids );
			} )
			.catch( () => {
				if ( ! cancelled ) {
					setAvailableRecipes( null );
				}
			} );

		return () => {
			cancelled = true;
		};
	}, [] );

	const recipeAvailable = availableRecipes === null || availableRecipes.has( recipeId );

	useEffect( () => {
		if ( ! availableRecipes || availableRecipes.has( recipeId ) ) {
			return;
		}

		const fallback = CANVAS_RECIPES.find( ( item ) => availableRecipes.has( item.id ) );

		if ( fallback ) {
			setRecipeId( fallback.id );
			setValues( { ...fallback.defaults } );
		}
	}, [ availableRecipes, recipeId ] );

	const numericDocumentId = numericId( document );
	const recipe = recipeById( recipeId ) ?? CANVAS_RECIPES[ 0 ];
	const selectedLayer: CanvasLayer | null = useMemo(
		() => document?.layers.find( ( layer ) => layer.id === selectedId ) ?? null,
		[ document, selectedId ]
	);
	const liveAudit = useMemo( () => ( document ? auditDocument( document ) : null ), [ document ] );

	const reloadDocument = useCallback( async ( id: number ) => {
		const loaded = await canvasApi.getDocument( id );
		const next = normaliseDocument( loaded.document );

		history.reset( next );
		firstAutosave.current = true;
		setUpdatedAt( loaded.updated_at );
		updatedAtRef.current = loaded.updated_at;
	}, [ history.reset ] );

	useEffect( () => {
		let cancelled = false;

		( async () => {
			try {
				const id = Number( documentId ?? 0 );

				if ( id > 0 ) {
					const loaded = await canvasApi.getDocument( id );

					if ( ! cancelled ) {
						history.reset( normaliseDocument( loaded.document ) );
						firstAutosave.current = true;
						setUpdatedAt( loaded.updated_at );
						updatedAtRef.current = loaded.updated_at;
					}
				} else {
					const created = await canvasApi.createDocument( { title: 'Untitled canvas' } );

					if ( ! cancelled ) {
						history.reset( normaliseDocument( created.document ) );
						firstAutosave.current = true;
						setUpdatedAt( created.updated_at );
						updatedAtRef.current = created.updated_at;
					}
				}
			} catch ( error ) {
				if ( ! cancelled ) {
					setNotice( { type: 'error', message: ( error as Error ).message } );
				}
			}
		} )();

		return () => {
			cancelled = true;
		};
	}, [ documentId, history.reset ] );

	useEffect( () => {
		canvasApi
			.getBrand()
			.then( ( payload ) => setBrand( payload ) )
			.catch( () => setBrand( { available: false, brand: { name: '', logo_url: '', icon_url: '', contact: '', tagline: '' }, palette: [], fonts: [], logos: [] } ) );
	}, [] );

	useEffect( () => {
		if ( firstAutosave.current ) {
			firstAutosave.current = false;
			return;
		}

		if ( ! document || ! numericDocumentId ) {
			return;
		}

		const timer = window.setTimeout( async () => {
			try {
				setSaveState( 'saving' );
				const saved = await canvasApi.saveDocument( numericDocumentId, document, updatedAtRef.current );
				updatedAtRef.current = saved.updated_at;
				setUpdatedAt( saved.updated_at );
				setSaveState( 'saved' );
			} catch {
				setSaveState( 'error' );
			}
		}, 2000 );

		return () => window.clearTimeout( timer );
	}, [ document, numericDocumentId ] );

	useEffect( () => {
		if ( ! pollingOp || ! numericDocumentId ) {
			return;
		}

		const timer = window.setInterval( async () => {
			try {
				const operation = await canvasApi.getOperation( numericDocumentId, pollingOp );

				if ( operation.status === 'completed' || operation.status === 'failed' ) {
					window.clearInterval( timer );
					setPollingOp( '' );
					await reloadDocument( numericDocumentId );

					setNotice(
						operation.status === 'completed'
							? { type: 'success', message: __( 'Operation completed.', 'nvoos-media-studio' ) }
							: {
									type: 'error',
									message: operation.error?.message ?? __( 'The operation failed.', 'nvoos-media-studio' ),
							  }
					);
				}
			} catch ( error ) {
				window.clearInterval( timer );
				setPollingOp( '' );
				setNotice( { type: 'error', message: ( error as Error ).message } );
			}
		}, 1500 );

		return () => window.clearInterval( timer );
	}, [ pollingOp, numericDocumentId, reloadDocument ] );

	const updateValue = useCallback( ( key: string, value: unknown ) => {
		setValues( ( current ) => ( { ...current, [ key ]: value } ) );
	}, [] );

	const pickImages = useCallback(
		( title: string, multiple: boolean, onSelect: ( attachments: WpMediaAttachment[] ) => void ) => {
			const wp = ( window as unknown as { wp?: WpMediaGlobal } ).wp;

			if ( ! wp?.media ) {
				setNotice( { type: 'error', message: __( 'The WordPress media library is not available.', 'nvoos-media-studio' ) } );
				return;
			}

			const frame = wp.media( {
				title,
				library: { type: 'image' },
				multiple,
				button: { text: __( 'Use image', 'nvoos-media-studio' ) },
			} );

			frame.on( 'select', () => {
				onSelect( frame.state().get( 'selection' ).toJSON() );
			} );

			frame.open();
		},
		[]
	);

	const addImage = useCallback( () => {
		pickImages( __( 'Add image layer', 'nvoos-media-studio' ), false, ( attachments ) => {
			const attachment = attachments[ 0 ];

			if ( ! attachment ) {
				return;
			}

			history.commit( ( current ) =>
				current
					? addRasterLayer(
							current,
							{
								attachment_id: attachment.id,
								url: attachment.url,
								width: attachment.width,
								height: attachment.height,
								mime: attachment.mime,
							},
							attachment.title || __( 'Image layer', 'nvoos-media-studio' )
					  )
					: current
			);
		} );
	}, [ history, pickImages ] );

	const addReferences = useCallback( () => {
		pickImages( __( 'Add reference images', 'nvoos-media-studio' ), true, ( attachments ) => {
			if ( attachments.length === 0 ) {
				return;
			}

			history.commit( ( current ) => {
				if ( ! current ) {
					return current;
				}

				return attachments.reduce(
					( next, attachment ) =>
						addReference( next, {
							attachment_id: attachment.id,
							url: attachment.url,
							title: attachment.title,
						} ),
					current
				);
			} );
		} );
	}, [ history, pickImages ] );

	const addText = useCallback( () => {
		history.commit( ( current ) => ( current ? addTextLayer( current ) : current ) );
	}, [ history ] );

	const handleMove = useCallback(
		( id: string, x: number, y: number ) => {
			history.commit(
				( current ) => ( current ? updateLayerTransform( current, id, { x, y } ) : current ),
				`move:${ id }`
			);
		},
		[ history ]
	);

	const baseLayer = useMemo( () => {
		if ( ! document ) {
			return null;
		}

		const selected =
			selectedLayer?.type === 'raster' ? selectedLayer : undefined;

		return selected ?? topRasterLayer( document ) ?? null;
	}, [ document, selectedLayer ] );

	useEffect( () => {
		let cancelled = false;
		const url = baseLayer?.source?.url;

		if ( ! url ) {
			setMaskBaseSize( null );
			return undefined;
		}

		imageSize( url )
			.then( ( size ) => {
				if ( ! cancelled ) {
					setMaskBaseSize( size );
				}
			} )
			.catch( () => {
				if ( ! cancelled ) {
					setMaskBaseSize( null );
				}
			} );

		return () => {
			cancelled = true;
		};
	}, [ baseLayer?.source?.url ] );

	useEffect( () => {
		setMaskCanvas( null );
		setMaskPoints( [] );
		setMaskRect( null );
		setMaskStart( null );
		setMaskId( null );
	}, [ baseLayer?.source?.attachment_id ] );

	const maskWidth = maskBaseSize?.width || baseLayer?.source?.width || document?.canvas.width || 1;
	const maskHeight = maskBaseSize?.height || baseLayer?.source?.height || document?.canvas.height || 1;

	const handleMaskStart = useCallback(
		( x: number, y: number ) => {
			if ( ! document ) {
				return;
			}

			maskScale.current = {
				x: maskWidth / document.canvas.width,
				y: maskHeight / document.canvas.height,
			};

			if ( maskTool === 'rect' ) {
				setMaskStart( { x, y } );
				setMaskRect( { x, y, width: 1, height: 1 } );
			} else {
				pointerDown.current = true;
				setMaskPoints( [ { x, y } ] );
			}
		},
		[ document, maskHeight, maskTool, maskWidth ]
	);

	const handleMaskMove = useCallback(
		( x: number, y: number ) => {
			if ( maskTool === 'rect' ) {
				if ( maskStart ) {
					setMaskRect( normaliseRect( maskStart.x, maskStart.y, x, y ) );
				}

				return;
			}

			if ( pointerDown.current ) {
				setMaskPoints( ( current ) => [ ...current, { x, y } ] );
			}
		},
		[ maskStart, maskTool ]
	);

	const handleMaskEnd = useCallback( () => {
		if ( ! document ) {
			return;
		}

		pointerDown.current = false;

		if ( maskTool === 'rect' ) {
			if ( ! maskRect ) {
				return;
			}

			const canvas = createMaskCanvas( maskWidth, maskHeight );
			drawRectMask( canvas, {
				x: maskRect.x * maskScale.current.x,
				y: maskRect.y * maskScale.current.y,
				width: maskRect.width * maskScale.current.x,
				height: maskRect.height * maskScale.current.y,
			} );
			setMaskCanvas( canvas );
			setMaskPoints( [] );
			setMaskVersion( ( version ) => version + 1 );
			setNotice( { type: 'info', message: __( 'Mask ready. Apply it to attach it to the next edit.', 'nvoos-media-studio' ) } );
			return;
		}

		if ( maskPoints.length === 0 ) {
			return;
		}

		const canvas = maskCanvas ?? createMaskCanvas( maskWidth, maskHeight );
		const scaled = maskPoints.map( ( point ) => ( {
			x: point.x * maskScale.current.x,
			y: point.y * maskScale.current.y,
		} ) );

		if ( maskTool === 'brush' ) {
			drawBrushMask( canvas, scaled, brushSize * maskScale.current.x, maskErase );
		} else {
			drawLassoMask( canvas, scaled );
		}

		setMaskCanvas( canvas );
		setMaskPoints( [] );
		setMaskVersion( ( version ) => version + 1 );
	}, [ brushSize, document, maskCanvas, maskErase, maskHeight, maskPoints, maskRect, maskTool, maskWidth ] );

	const applyMask = useCallback( async () => {
		if ( ! maskCanvas ) {
			setNotice( { type: 'error', message: __( 'Draw a mask region first.', 'nvoos-media-studio' ) } );
			return;
		}

		if ( ! maskHasWhitePixel( maskCanvas ) ) {
			setNotice( { type: 'error', message: __( 'The mask has no editable (white) pixels.', 'nvoos-media-studio' ) } );
			return;
		}

		try {
			setBusy( 'mask' );
			const uploaded = await canvasApi.uploadMask(
				exportMaskDataUrl( maskCanvas ),
				baseLayer?.source?.attachment_id ?? 0
			);
			setMaskId( uploaded.attachment_id );
			setMaskMode( false );
			setNotice( { type: 'success', message: __( 'Mask attached to the next edit.', 'nvoos-media-studio' ) } );
		} catch ( error ) {
			setNotice( { type: 'error', message: ( error as Error ).message } );
		} finally {
			setBusy( '' );
		}
	}, [ baseLayer, maskCanvas ] );

	const clearMaskAction = useCallback( () => {
		if ( maskCanvas ) {
			clearMask( maskCanvas );
			setMaskVersion( ( version ) => version + 1 );
		}

		setMaskPoints( [] );
		setMaskRect( null );
		setMaskStart( null );
		setMaskId( null );
		setNotice( null );
	}, [ maskCanvas ] );

	const invertMaskAction = useCallback( () => {
		if ( maskCanvas ) {
			invertMask( maskCanvas );
			setMaskVersion( ( version ) => version + 1 );
		}
	}, [ maskCanvas ] );

	const save = useCallback( async () => {
		if ( ! document || ! numericDocumentId ) {
			return;
		}

		try {
			setBusy( 'save' );
			const saved = await canvasApi.saveDocument( numericDocumentId, document, updatedAtRef.current );
			updatedAtRef.current = saved.updated_at;
			setUpdatedAt( saved.updated_at );
			setSaveState( 'saved' );
			setNotice( { type: 'success', message: __( 'Canvas saved.', 'nvoos-media-studio' ) } );
		} catch ( error ) {
			setNotice( { type: 'error', message: ( error as Error ).message } );
		} finally {
			setBusy( '' );
		}
	}, [ document, numericDocumentId ] );

	const runRecipe = useCallback( async () => {
		if ( ! document || ! numericDocumentId ) {
			return;
		}

		const layer =
			document.layers.find( ( item ) => item.id === selectedId && item.type === 'raster' ) ??
			topRasterLayer( document );

		const attachmentId = layer ? layerAttachmentId( document, layer.id ) : 0;

		if ( ! attachmentId ) {
			setNotice( { type: 'error', message: __( 'Select a raster layer (or add an image) first.', 'nvoos-media-studio' ) } );
			return;
		}

		try {
			setBusy( 'run' );
			setNotice( null );
			const params = recipe.buildParams( {
				...values,
				mask_attachment_id: maskId ?? undefined,
			} );
			const response = await canvasApi.createOperation(
				numericDocumentId,
				recipe.id,
				{ attachment_id: attachmentId, layer_id: layer?.id },
				params
			);

			if ( response.queued ) {
				await reloadDocument( numericDocumentId );
				setPollingOp( response.operation.id );
				setNotice( { type: 'info', message: __( 'Operation queued. Canvas Studio is polling for the result…', 'nvoos-media-studio' ) } );
			} else {
				await reloadDocument( numericDocumentId );
				setNotice(
					response.operation.status === 'failed'
						? {
								type: 'error',
								message: response.operation.error?.message ?? __( 'The operation failed.', 'nvoos-media-studio' ),
						  }
						: { type: 'success', message: __( 'Operation completed.', 'nvoos-media-studio' ) }
				);
			}
		} catch ( error ) {
			if ( numericDocumentId ) {
				await reloadDocument( numericDocumentId );
			}

			setNotice( { type: 'error', message: ( error as Error ).message } );
		} finally {
			setBusy( '' );
		}
	}, [ document, maskId, numericDocumentId, recipe, reloadDocument, selectedId, values ] );

	const exportDocument = useCallback( async () => {
		if ( ! numericDocumentId ) {
			return;
		}

		try {
			setBusy( 'export' );
			const result = await canvasApi.exportDocument( numericDocumentId, {
				override_brand: overrideBrand,
				override_reason: overrideReason,
			} );
			setExportUrl( result.url );
			await reloadDocument( numericDocumentId );
			setNotice( {
				type: result.warnings.length ? 'info' : 'success',
				message: result.warnings.length
					? result.warnings.join( ' ' )
					: __( 'Composite exported to the Media Library.', 'nvoos-media-studio' ),
			} );
		} catch ( error ) {
			setNotice( { type: 'error', message: ( error as Error ).message } );
		} finally {
			setBusy( '' );
		}
	}, [ numericDocumentId, overrideBrand, overrideReason, reloadDocument ] );

	const branchDocument = useCallback( async () => {
		if ( ! document || ! numericDocumentId ) {
			return;
		}

		try {
			setBusy( 'branch' );
			const created = await canvasApi.branchDocument( numericDocumentId, document, `${ document.title } (branch)` );
			setNotice( { type: 'success', message: `${ __( 'Branch created:', 'nvoos-media-studio' ) } #${ created.id }` } );
		} catch ( error ) {
			setNotice( { type: 'error', message: ( error as Error ).message } );
		} finally {
			setBusy( '' );
		}
	}, [ document, numericDocumentId ] );

	const estimate = useMemo(
		() => estimateCost( normaliseSize( values.image_size, recipe.defaultSize ) ),
		[ values.image_size, recipe.defaultSize ]
	);

	const layers = useMemo( () => [ ...( document?.layers ?? [] ) ].reverse(), [ document?.layers ] );

	const fitScale = useMemo( () => {
		if ( ! document ) {
			return 1;
		}

		return Math.min( 900 / document.canvas.width, 600 / document.canvas.height, 1 );
	}, [ document ] );

	useEffect( () => {
		const onKeyDown = ( event: KeyboardEvent ) => {
			if ( isTypingTarget( event.target ) ) {
				return;
			}

			const modifier = event.ctrlKey || event.metaKey;

			if ( modifier && event.key.toLowerCase() === 'z' ) {
				event.preventDefault();

				if ( event.shiftKey ) {
					history.redo();
				} else {
					history.undo();
				}

				return;
			}

			if ( event.key === 'z' ) {
				setZoom( 1 );
				setPan( { x: 0, y: 0 } );
			} else if ( event.key === '1' ) {
				setZoom( 1 / Math.max( 0.01, fitScale ) );
				setPan( { x: 0, y: 0 } );
			} else if ( event.key === 'x' && maskMode ) {
				setMaskErase( ( current ) => ! current );
			} else if ( event.key === 'i' && maskMode ) {
				invertMaskAction();
			} else if ( event.key === '[' ) {
				setBrushSize( ( current ) => Math.max( 4, current - 8 ) );
			} else if ( event.key === ']' ) {
				setBrushSize( ( current ) => Math.min( 400, current + 8 ) );
			} else if ( event.key === 'b' ) {
				void branchDocument();
			} else if ( event.key === 'Escape' ) {
				setMaskMode( false );
			}
		};

		window.addEventListener( 'keydown', onKeyDown );

		return () => window.removeEventListener( 'keydown', onKeyDown );
	}, [ branchDocument, fitScale, history, invertMaskAction, maskMode ] );

	const patchSelected = useCallback(
		( patch: Partial< CanvasLayer >, key = '' ) => {
			if ( ! selectedId ) {
				return;
			}

			history.commit(
				( current ) => ( current ? updateLayer( current, selectedId, patch ) : current ),
				key
			);
		},
		[ history, selectedId ]
	);

	const patchTransform = useCallback(
		( patch: Partial< CanvasLayer[ 'transform' ] >, key = '' ) => {
			if ( ! selectedId ) {
				return;
			}

			history.commit(
				( current ) => ( current ? updateLayerTransform( current, selectedId, patch ) : current ),
				key
			);
		},
		[ history, selectedId ]
	);

	const applyBrandColor = useCallback(
		( color: string ) => {
			if ( selectedLayer?.type === 'text' && selectedLayer.text ) {
				patchSelected( { text: { ...selectedLayer.text, color } }, `color:${ selectedLayer.id }` );
			}
		},
		[ patchSelected, selectedLayer ]
	);

	const applyBrandFont = useCallback(
		( font: string ) => {
			if ( selectedLayer?.type === 'text' && selectedLayer.text ) {
				patchSelected( { text: { ...selectedLayer.text, font } }, `font:${ selectedLayer.id }` );
			}
		},
		[ patchSelected, selectedLayer ]
	);

	if ( ! document ) {
		return (
			<div className="nvoos-canvas-loading" role="status">
				{ __( 'Loading Canvas Studio…', 'nvoos-media-studio' ) }
			</div>
		);
	}

	return (
		<div className="nvoos-canvas-studio" data-updated-at={ updatedAt }>
			<header className="nvoos-canvas-toolbar">
				<div className="nvoos-canvas-title">
					<strong>{ document.title }</strong>
					<span>{ documentSummary( document ) }</span>
				</div>
				<div className="nvoos-canvas-actions">
					<button type="button" onClick={ addImage }>
						{ __( 'Add image', 'nvoos-media-studio' ) }
					</button>
					<button type="button" onClick={ addText }>
						{ __( 'Add text', 'nvoos-media-studio' ) }
					</button>
					<button
						type="button"
						aria-pressed={ maskMode }
						onClick={ () => {
							if ( maskMode ) {
								setNotice( null );
							}
							setMaskMode( ! maskMode );
						} }
					>
						{ maskMode ? __( 'Cancel mask', 'nvoos-media-studio' ) : __( 'Mask', 'nvoos-media-studio' ) }
					</button>
					<button type="button" onClick={ history.undo } disabled={ ! history.canUndo }>
						{ __( 'Undo', 'nvoos-media-studio' ) }
					</button>
					<button type="button" onClick={ history.redo } disabled={ ! history.canRedo }>
						{ __( 'Redo', 'nvoos-media-studio' ) }
					</button>
					<button type="button" onClick={ save } disabled={ busy === 'save' }>
						{ __( 'Save', 'nvoos-media-studio' ) }
					</button>
					<button type="button" onClick={ exportDocument } disabled={ busy === 'export' }>
						{ __( 'Export', 'nvoos-media-studio' ) }
					</button>
				</div>
				<span className="nvoos-canvas-status" aria-live="polite">
					{ busy ? `${ busy }…` : saveState }
					{ pollingOp && ` · ${ __( 'queued', 'nvoos-media-studio' ) }` }
					{ ` · ${ Math.round( fitScale * zoom * 100 ) }%` }
				</span>
			</header>

			{ notice && (
				<div
					className={ `nvoos-canvas-notice is-${ notice.type }` }
					role={ notice.type === 'error' ? 'alert' : 'status' }
				>
					{ notice.message }
				</div>
			) }

			<div className="nvoos-canvas-body">
				<aside className="nvoos-canvas-layers" aria-label={ __( 'Layers', 'nvoos-media-studio' ) }>
					<h2>{ __( 'Layers', 'nvoos-media-studio' ) }</h2>
					<ul>
						{ layers.map( ( layer ) => (
							<li key={ layer.id } aria-current={ layer.id === selectedId }>
								<button
									type="button"
									className="nvoos-canvas-layer-name"
									title={ layer.name }
									onClick={ () => setSelectedId( layer.id ) }
								>
									{ layer.name }
								</button>
								<div className="nvoos-canvas-layer-tools">
									<button
										type="button"
										aria-pressed={ layer.visible }
										onClick={ () =>
											history.commit( ( current ) =>
												current ? updateLayer( current, layer.id, { visible: ! layer.visible } ) : current
											)
										}
									>
										{ layer.visible ? __( 'Hide', 'nvoos-media-studio' ) : __( 'Show', 'nvoos-media-studio' ) }
									</button>
									<button
										type="button"
										aria-pressed={ layer.locked }
										onClick={ () =>
											history.commit( ( current ) =>
												current ? updateLayer( current, layer.id, { locked: ! layer.locked } ) : current
											)
										}
									>
										{ layer.locked ? __( 'Unlock', 'nvoos-media-studio' ) : __( 'Lock', 'nvoos-media-studio' ) }
									</button>
									<button
										type="button"
										aria-label={ __( 'Move layer up', 'nvoos-media-studio' ) }
										onClick={ () =>
											history.commit( ( current ) => ( current ? moveLayer( current, layer.id, 1 ) : current ) )
										}
									>
										↑
									</button>
									<button
										type="button"
										aria-label={ __( 'Move layer down', 'nvoos-media-studio' ) }
										onClick={ () =>
											history.commit( ( current ) => ( current ? moveLayer( current, layer.id, -1 ) : current ) )
										}
									>
										↓
									</button>
									<button
										type="button"
										className="nvoos-canvas-layer-delete"
										aria-label={ __( 'Delete layer', 'nvoos-media-studio' ) }
										onClick={ () =>
											history.commit( ( current ) => ( current ? removeLayer( current, layer.id ) : current ) )
										}
									>
										×
									</button>
								</div>
							</li>
						) ) }
					</ul>
					{ maskId && (
						<p className="nvoos-canvas-mask-badge">
							{ __( 'Mask attached', 'nvoos-media-studio' ) } · { maskId }
						</p>
					) }
					<ReferenceStrip
						references={ document.references }
						onAdd={ addReferences }
						onRemove={ ( attachmentId ) =>
							history.commit( ( current ) => ( current ? removeReference( current, attachmentId ) : current ) )
						}
						disabled={ Boolean( busy ) }
					/>
				</aside>

				<main className="nvoos-canvas-main">
					<div
						className="nvoos-canvas-stage"
						role="application"
						aria-label={ __( 'Canvas editing stage', 'nvoos-media-studio' ) }
					>
						<CanvasStage
						document={ document }
						selectedId={ selectedId }
						maskMode={ maskMode }
						maskTool={ maskTool }
						maskRect={ maskRect }
						maskPoints={ maskPoints }
						brushSize={ brushSize }
						compareUrl={ compareUrl }
						zoom={ zoom }
						pan={ pan }
						onZoomChange={ setZoom }
						onPanChange={ setPan }
						onSelect={ setSelectedId }
						onMove={ handleMove }
						onMaskStart={ handleMaskStart }
						onMaskMove={ handleMaskMove }
						onMaskEnd={ handleMaskEnd }
					/>
				</div>
					{ maskMode && (
						<div className="nvoos-canvas-mask-controls">
							<label>
								{ __( 'Tool', 'nvoos-media-studio' ) }
								<select value={ maskTool } onChange={ ( event ) => setMaskTool( event.target.value as MaskTool ) }>
									<option value="rect">{ __( 'Rectangle', 'nvoos-media-studio' ) }</option>
									<option value="brush">{ __( 'Brush', 'nvoos-media-studio' ) }</option>
									<option value="lasso">{ __( 'Lasso', 'nvoos-media-studio' ) }</option>
								</select>
							</label>
							{ maskTool === 'brush' && (
								<label>
									{ __( 'Brush size', 'nvoos-media-studio' ) }
									<input
										type="range"
										min="4"
										max="400"
										value={ brushSize }
										onChange={ ( event ) => setBrushSize( Number( event.target.value ) ) }
									/>
									<span>{ brushSize }px</span>
								</label>
							) }
							<label>
								<input
									type="checkbox"
									checked={ maskErase }
									onChange={ ( event ) => setMaskErase( event.target.checked ) }
								/>
								{ __( 'Erase (X)', 'nvoos-media-studio' ) }
							</label>
							<button type="button" onClick={ applyMask } disabled={ ! maskCanvas || busy === 'mask' }>
								{ __( 'Apply mask', 'nvoos-media-studio' ) }
							</button>
							<button type="button" onClick={ invertMaskAction } disabled={ ! maskCanvas }>
								{ __( 'Invert (I)', 'nvoos-media-studio' ) }
							</button>
							<button type="button" onClick={ clearMaskAction }>
								{ __( 'Clear', 'nvoos-media-studio' ) }
							</button>
							<span aria-hidden="true" data-mask-version={ maskVersion } />
						</div>
					) }
					{ exportUrl && (
						<p className="nvoos-canvas-export">
							{ __( 'Export:', 'nvoos-media-studio' ) }{ ' ' }
							<a href={ exportUrl } target="_blank" rel="noreferrer">
								{ __( 'open attachment', 'nvoos-media-studio' ) }
							</a>
						</p>
					) }

					<EditGraphPanel
						document={ document }
						compareUrl={ compareUrl }
						onCompare={ setCompareUrl }
						onBranch={ branchDocument }
						busy={ busy }
					/>
				</main>

				<div className="nvoos-canvas-side">
					<div
						className="nvoos-canvas-side-switcher"
						role="group"
						aria-label={ __( 'Side panels', 'nvoos-media-studio' ) }
					>
						<button
							type="button"
							aria-pressed={ sidePanel === 'inspector' }
							onClick={ () => setSidePanel( 'inspector' ) }
						>
							{ __( 'Inspector', 'nvoos-media-studio' ) }
						</button>
						<button
							type="button"
							aria-pressed={ sidePanel === 'brand' }
							onClick={ () => setSidePanel( 'brand' ) }
						>
							{ __( 'Brand', 'nvoos-media-studio' ) }
						</button>
						<button
							type="button"
							aria-pressed={ sidePanel === 'recipes' }
							onClick={ () => setSidePanel( 'recipes' ) }
						>
							{ __( 'Recipes', 'nvoos-media-studio' ) }
						</button>
					</div>

					{ sidePanel === 'inspector' && (
						<Inspector
							layer={ selectedLayer }
							onPatch={ patchSelected }
							onTransform={ patchTransform }
							onDelete={ () => {
								if ( selectedId ) {
									history.commit( ( current ) => ( current ? removeLayer( current, selectedId ) : current ) );
									setSelectedId( null );
								}
							} }
							onDuplicate={ () => {
								if ( selectedId ) {
									history.commit( ( current ) => ( current ? duplicateLayer( current, selectedId ) : current ) );
								}
							} }
						/>
					) }

					{ sidePanel === 'brand' && (
						<BrandPanel
							brand={ brand }
							audit={ liveAudit }
							selected={ selectedLayer }
							onColor={ applyBrandColor }
							onFont={ applyBrandFont }
						/>
					) }

					{ sidePanel === 'recipes' && (
					<aside className="nvoos-canvas-panel" aria-label={ __( 'Recipes', 'nvoos-media-studio' ) }>
						<h2>{ __( 'Recipe', 'nvoos-media-studio' ) }</h2>
						{ availableRecipes && availableRecipes.size === 0 && (
							<p className="nvoos-canvas-hint">
								{ __(
									'No image-capable AI provider is configured, so recipes are hidden. You can still build, mask, brand-check, and export the canvas. Add a provider under Settings → Connectors to enable recipes.',
									'nvoos-media-studio'
								) }
							</p>
						) }
						{ ! ( availableRecipes && availableRecipes.size === 0 ) && (
							<>
								<label htmlFor="nvoos-canvas-recipe">{ __( 'Choose a recipe', 'nvoos-media-studio' ) }</label>
								<select
									id="nvoos-canvas-recipe"
									value={ recipeId }
									onChange={ ( event ) => {
										const next = recipeById( event.target.value ) ?? CANVAS_RECIPES[ 0 ];
										setRecipeId( next.id );
										setValues( { ...next.defaults } );
									} }
								>
									<optgroup label={ __( 'Foundational', 'nvoos-media-studio' ) }>
										{ CANVAS_RECIPES.filter( ( item ) => item.group === 'foundational' && ( availableRecipes === null || availableRecipes.has( item.id ) ) ).map( ( item ) => (
											<option key={ item.id } value={ item.id }>
												{ item.label }
											</option>
										) ) }
									</optgroup>
									<optgroup label={ __( 'Capabilities', 'nvoos-media-studio' ) }>
										{ CANVAS_RECIPES.filter( ( item ) => item.group === 'capability' && ( availableRecipes === null || availableRecipes.has( item.id ) ) ).map( ( item ) => (
											<option key={ item.id } value={ item.id }>
												{ item.label }
											</option>
										) ) }
									</optgroup>
								</select>
								<p className="nvoos-canvas-recipe-description">{ recipe.description }</p>
								<form
									onSubmit={ ( event ) => {
										event.preventDefault();
										void runRecipe();
									} }
								>
									{ recipe.fields.map( ( field ) => (
										<div className="nvoos-canvas-field" key={ field.key }>
											<label htmlFor={ `nvoos-canvas-field-${ field.key }` }>{ field.label }</label>
											{ renderField( field, values, updateValue ) }
										</div>
									) ) }
									<p className="nvoos-canvas-estimate">
										{ __( 'Estimate:', 'nvoos-media-studio' ) } ${ estimate.toFixed( 4 ) }
									</p>
									<p className="nvoos-canvas-prompt">{ recipe.promptPreview( values ) }</p>
									<button type="submit" disabled={ Boolean( busy ) || ! recipeAvailable }>
										{ busy === 'run' ? __( 'Running…', 'nvoos-media-studio' ) : __( 'Run recipe', 'nvoos-media-studio' ) }
									</button>
								</form>
							</>
						) }
						<details className="nvoos-canvas-export-options">
							<summary>{ __( 'Export options', 'nvoos-media-studio' ) }</summary>
							<label>
								<input
									type="checkbox"
									checked={ overrideBrand }
									onChange={ ( event ) => setOverrideBrand( event.target.checked ) }
								/>
								{ __( 'Override WCAG contrast failures', 'nvoos-media-studio' ) }
							</label>
							{ overrideBrand && (
								<textarea
									placeholder={ __( 'Reason for the override (recorded in provenance)', 'nvoos-media-studio' ) }
									value={ overrideReason }
									onChange={ ( event ) => setOverrideReason( event.target.value ) }
								/>
							) }
						</details>
						<button
							type="button"
							aria-expanded={ proofOpen }
							onClick={ () => setProofOpen( ( current ) => ! current ) }
						>
							{ __( 'Proof view', 'nvoos-media-studio' ) }
						</button>
						{ proofOpen && <ProofView document={ document } /> }
						<p className="nvoos-canvas-hint">
							{ src
								? __( 'Use “Add image” to import a source; the src attribute is a preview hint only.', 'nvoos-media-studio' )
								: availableRecipes && availableRecipes.size === 0
									? __( 'Add an image, draw a mask, and export when the composition is ready.', 'nvoos-media-studio' )
									: __( 'Add an image, draw a mask, then run a recipe.', 'nvoos-media-studio' ) }
						</p>
					</aside>
					) }
				</div>
			</div>
		</div>
	);
}
