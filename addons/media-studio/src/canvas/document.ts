// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Canvas document model and reducers.
 *
 * The JSON shape mirrors `nvoos-canvas-doc/v1` (Proposal 193). Layers never mutate their source pixels; every edit is a graph node.
 */

export type ImageSize = '1K' | '2K' | '4K' | '8K';

export interface LayerSource {
	attachment_id: number;
	url?: string;
	mime?: string;
	width?: number;
	height?: number;
}

export interface LayerTransform {
	x: number;
	y: number;
	scale: number;
	rotation: number;
}

	export interface CanvasLayer {
		id: string;
		type: 'raster' | 'text' | 'group';
		name: string;
		source?: LayerSource;
		text?: {
			content: string;
			font: string;
			size: number;
			color: string;
			background?: string;
			align: 'left' | 'center' | 'right';
		};
		transform: LayerTransform;
		opacity: number;
		blend: string;
		visible: boolean;
		locked: boolean;
		provenance?: { operation_id?: string };
	}

	export interface CanvasReference {
		attachment_id: number;
		url?: string;
		title?: string;
	}

	export interface CanvasMaster {
		id: string;
		label: string;
		attachment_id: number;
		url: string;
		sha256?: string;
		created_at: string;
	}

	export interface ContrastResult {
		layer_id: string;
		name: string;
		color: string;
		background: string;
		ratio: number | null;
		threshold: number;
		large: boolean;
		status: 'pass' | 'fail' | 'unknown';
	}

	export interface BrandAudit {
		available: boolean;
		results: ContrastResult[];
		failures: number;
		checked: number;
	}

export interface CanvasNode {
	id: string;
	type: string;
	input: Record< string, unknown >;
	params: Record< string, unknown >;
	status: 'pending' | 'running' | 'completed' | 'failed';
	cost_usd?: number | null;
	estimate_usd?: number | null;
	result?: Record< string, unknown >;
	error?: { code: string; message: string };
	parent?: string | null;
	created_at?: string;
	completed_at?: string;
}

	export interface CanvasDocument {
		schema: 'nvoos-canvas-doc/v1';
		id: string;
		title: string;
		canvas: { width: number; height: number; background: 'transparent' | 'opaque' };
		brand: { kit_id: number; palette: string[]; fonts: string[] };
		references: CanvasReference[];
		layers: CanvasLayer[];
		graph: { nodes: CanvasNode[]; edges: unknown[]; masters: CanvasMaster[] };
		provenance: {
			composite_manifest: unknown;
			brand_audit?: BrandAudit | null;
			synthid: string;
			last_signed_export: unknown;
		};
	}

export const DEFAULT_CANVAS_WIDTH = 2048;

let layerCounter = 0;

function layerId(): string {
	layerCounter += 1;
	return `lyr_${ Date.now().toString( 36 ) }_${ layerCounter }`;
}

export function createDefaultDocument(
	title = 'Untitled canvas',
	width = DEFAULT_CANVAS_WIDTH,
	height = DEFAULT_CANVAS_WIDTH
): CanvasDocument {
	return {
		schema: 'nvoos-canvas-doc/v1',
		id: '',
		title,
		canvas: { width, height, background: 'transparent' },
		brand: { kit_id: 0, palette: [], fonts: [] },
		references: [],
		layers: [],
		graph: { nodes: [], edges: [], masters: [] },
		provenance: { composite_manifest: null, brand_audit: null, synthid: 'provider-applied', last_signed_export: null },
	};
}

/**
 * Fill in keys added after a document was first saved.
 */
export function normaliseDocument( document: CanvasDocument ): CanvasDocument {
	return {
		...document,
		references: Array.isArray( document.references ) ? document.references : [],
		layers: Array.isArray( document.layers ) ? document.layers : [],
		graph: {
			nodes: Array.isArray( document.graph?.nodes ) ? document.graph.nodes : [],
			edges: Array.isArray( document.graph?.edges ) ? document.graph.edges : [],
			masters: Array.isArray( document.graph?.masters ) ? document.graph.masters : [],
		},
		provenance: {
			composite_manifest: document.provenance?.composite_manifest ?? null,
			brand_audit: document.provenance?.brand_audit ?? null,
			synthid: document.provenance?.synthid ?? 'provider-applied',
			last_signed_export: document.provenance?.last_signed_export ?? null,
		},
	};
}

/**
 * Add or replace a reference image (max 14).
 */
export function addReference( document: CanvasDocument, reference: CanvasReference ): CanvasDocument {
	const next = document.references.filter( ( item ) => item.attachment_id !== reference.attachment_id );

	return { ...document, references: [ ...next, reference ].slice( -14 ) };
}

export function removeReference( document: CanvasDocument, attachmentId: number ): CanvasDocument {
	return { ...document, references: document.references.filter( ( item ) => item.attachment_id !== attachmentId ) };
}

export function addRasterLayer(
	document: CanvasDocument,
	source: LayerSource,
	name = 'Image layer'
): CanvasDocument {
	const layer: CanvasLayer = {
		id: layerId(),
		type: 'raster',
		name,
		source,
		transform: { x: 0, y: 0, scale: 1, rotation: 0 },
		opacity: 1,
		blend: 'normal',
		visible: true,
		locked: false,
	};

	return { ...document, layers: [ ...document.layers, layer ] };
}

export function addTextLayer(
	document: CanvasDocument,
	content = 'In your own world.',
	name = 'Headline'
): CanvasDocument {
	const layer: CanvasLayer = {
		id: layerId(),
		type: 'text',
		name,
		text: {
			content,
			font: 'Google Sans Display',
			size: 72,
			color: '#FAF5EE',
			align: 'left',
		},
		transform: { x: 120, y: 120, scale: 1, rotation: 0 },
		opacity: 1,
		blend: 'normal',
		visible: true,
		locked: false,
	};

	return { ...document, layers: [ ...document.layers, layer ] };
}

export function updateLayer(
	document: CanvasDocument,
	id: string,
	patch: Partial< CanvasLayer >
): CanvasDocument {
	return {
		...document,
		layers: document.layers.map( ( layer ) => ( layer.id === id ? { ...layer, ...patch } : layer ) ),
	};
}

export function updateLayerTransform(
	document: CanvasDocument,
	id: string,
	patch: Partial< LayerTransform >
): CanvasDocument {
	return {
		...document,
		layers: document.layers.map( ( layer ) =>
			layer.id === id ? { ...layer, transform: { ...layer.transform, ...patch } } : layer
		),
	};
}

export function removeLayer( document: CanvasDocument, id: string ): CanvasDocument {
	return { ...document, layers: document.layers.filter( ( layer ) => layer.id !== id ) };
}

export function duplicateLayer( document: CanvasDocument, id: string ): CanvasDocument {
	const layer = document.layers.find( ( item ) => item.id === id );

	if ( ! layer ) {
		return document;
	}

	const copy: CanvasLayer = {
		...layer,
		id: layerId(),
		name: `${ layer.name } copy`,
		transform: { ...layer.transform, x: layer.transform.x + 24, y: layer.transform.y + 24 },
	};

	return { ...document, layers: [ ...document.layers, copy ] };
}

export function moveLayer( document: CanvasDocument, id: string, direction: -1 | 1 ): CanvasDocument {
	const index = document.layers.findIndex( ( layer ) => layer.id === id );

	if ( index < 0 ) {
		return document;
	}

	const target = index + direction;

	if ( target < 0 || target >= document.layers.length ) {
		return document;
	}

	const layers = [ ...document.layers ];
	const [ layer ] = layers.splice( index, 1 );
	layers.splice( target, 0, layer );

	return { ...document, layers };
}

export function appendNode( document: CanvasDocument, node: CanvasNode ): CanvasDocument {
	return { ...document, graph: { ...document.graph, nodes: [ ...document.graph.nodes, node ] } };
}

export function updateNode(
	document: CanvasDocument,
	id: string,
	patch: Partial< CanvasNode >
): CanvasDocument {
	return {
		...document,
		graph: {
			...document.graph,
			nodes: document.graph.nodes.map( ( node ) => ( node.id === id ? { ...node, ...patch } : node ) ),
		},
	};
}

export function layerAttachmentId( document: CanvasDocument, layerId: string ): number {
	const layer = document.layers.find( ( item ) => item.id === layerId );

	return layer?.source?.attachment_id ?? 0;
}

export function topRasterLayer( document: CanvasDocument ): CanvasLayer | undefined {
	return [ ...document.layers ].reverse().find( ( layer ) => layer.type === 'raster' && layer.visible );
}

const COSTS: Record< ImageSize, number > = {
	'1K': 0.0336,
	'2K': 0.0504,
	'4K': 0.113,
	'8K': 0.3402,
};

export function estimateCost( size: ImageSize ): number {
	return COSTS[ size ] ?? COSTS[ '1K' ];
}

export function normaliseSize( value: unknown, fallback: ImageSize = '1K' ): ImageSize {
	const size = typeof value === 'string' ? value.toUpperCase() : '';

	return size === '1K' || size === '2K' || size === '4K' || size === '8K' ? size : fallback;
}

export function documentSummary( document: CanvasDocument ): string {
	return `${ document.canvas.width }×${ document.canvas.height } · ${ document.layers.length } layers · ${ document.graph.nodes.length } operations`;
}
