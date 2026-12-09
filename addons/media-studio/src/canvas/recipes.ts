// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Typed canvas recipes shared by the UI and the assistant.
 *
 * Each recipe maps to one server-side backend and composes prompt and params from typed fields. The server re-validates every value.
 */

import type { ImageSize } from './document';

export type RecipeFieldType = 'text' | 'textarea' | 'color' | 'select' | 'list' | 'number';

export interface RecipeField {
	key: string;
	label: string;
	type: RecipeFieldType;
	placeholder?: string;
	options?: Array< { value: string; label: string } >;
	required?: boolean;
}

export interface CanvasRecipe {
	id: string;
	label: string;
	group: 'foundational' | 'capability';
	description: string;
	backend: string;
	fields: RecipeField[];
	defaults: Record< string, unknown >;
	defaultSize: ImageSize;
	longRunning?: boolean;
	buildParams: ( values: Record< string, unknown > ) => Record< string, unknown >;
	promptPreview: ( values: Record< string, unknown > ) => string;
}

const SIZE_FIELD: RecipeField = {
	key: 'image_size',
	label: 'Resolution',
	type: 'select',
	options: [
		{ value: '1K', label: '1K draft' },
		{ value: '2K', label: '2K final' },
		{ value: '4K', label: '4K master' },
	],
};

function text( values: Record< string, unknown >, key: string, fallback = '' ): string {
	const value = values[ key ];

	return typeof value === 'string' && value.trim() !== '' ? value.trim() : fallback;
}

function list( values: Record< string, unknown >, key: string ): string[] {
	const value = values[ key ];

	if ( Array.isArray( value ) ) {
		return value.map( String ).map( ( item ) => item.trim() ).filter( Boolean );
	}

	if ( typeof value === 'string' ) {
		return value.split( '\n' ).map( ( item ) => item.trim() ).filter( Boolean );
	}

	return [];
}

function editParams( values: Record< string, unknown > ): Record< string, unknown > {
	return {
		change: text( values, 'change', 'Apply the requested edit.' ),
		keep: text( values, 'keep', 'everything else unchanged' ),
		image_size: text( values, 'image_size', '1K' ),
		thinking_level: text( values, 'thinking_level', 'medium' ),
		mask_attachment_id: values.mask_attachment_id ?? undefined,
	};
}

export const CANVAS_RECIPES: CanvasRecipe[] = [
	{
		id: 'precise-edit',
		label: 'Precise edit',
		group: 'foundational',
		description: 'Change one thing and keep everything else identical.',
		backend: 'precise-edit',
		fields: [
			{ key: 'change', label: 'Change', type: 'textarea', placeholder: 'Replace the blue mug with a terracotta mug…', required: true },
			{ key: 'keep', label: 'Keep', type: 'text', placeholder: 'the lighting, camera angle, and background' },
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '1K', thinking_level: 'medium' },
		defaultSize: '1K',
		buildParams: editParams,
		promptPreview: ( values ) => `${ text( values, 'change' ) } Keep ${ text( values, 'keep', 'everything else unchanged' ) }. Change nothing else.`,
	},
	{
		id: 'cutout',
		label: 'Cut-out',
		group: 'foundational',
		description: 'Extract a subject onto a transparent background.',
		backend: 'cutout',
		fields: [
			{ key: 'subject', label: 'Subject', type: 'text', placeholder: 'the red espresso machine', required: true },
			{
				key: 'shadow',
				label: 'Shadow',
				type: 'select',
				options: [
					{ value: 'no cast shadow', label: 'No cast shadow' },
					{ value: 'a soft, semi-transparent contact shadow', label: 'Soft contact shadow' },
				],
			},
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '1K', shadow: 'no cast shadow', background: 'transparent' },
		defaultSize: '1K',
		buildParams: ( values ) => ( {
			subject: text( values, 'subject', 'the main subject' ),
			shadow: text( values, 'shadow', 'no cast shadow' ),
			image_size: text( values, 'image_size', '1K' ),
			background: 'transparent',
		} ),
		promptPreview: ( values ) => `Extract ${ text( values, 'subject' ) } onto a transparent background, crisp edges, ${ text( values, 'shadow', 'no cast shadow' ) }.`,
	},
	{
		id: 'recolor',
		label: 'Recolour',
		group: 'foundational',
		description: 'Recolour one element to an exact hex value.',
		backend: 'recolor',
		fields: [
			{ key: 'target', label: 'Target', type: 'text', placeholder: 'the jacket', required: true },
			{ key: 'hex', label: 'Hex', type: 'color', required: true },
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '1K', hex: '#C86D49' },
		defaultSize: '1K',
		buildParams: ( values ) => ( {
			target: text( values, 'target', 'the target' ),
			hex: text( values, 'hex', '#C86D49' ),
			image_size: text( values, 'image_size', '1K' ),
		} ),
		promptPreview: ( values ) => `Recolor ${ text( values, 'target' ) } to ${ text( values, 'hex', '#C86D49' ) }. Keep everything else identical.`,
	},
	{
		id: 'remove-object',
		label: 'Remove object',
		group: 'foundational',
		description: 'Remove an object and reconstruct the background.',
		backend: 'remove-object',
		fields: [
			{ key: 'object', label: 'Object', type: 'text', placeholder: 'the traveler', required: true },
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '1K' },
		defaultSize: '1K',
		buildParams: ( values ) => ( {
			object: text( values, 'object', 'the object' ),
			image_size: text( values, 'image_size', '1K' ),
			mask_attachment_id: values.mask_attachment_id ?? undefined,
		} ),
		promptPreview: ( values ) => `Remove ${ text( values, 'object' ) } and reconstruct the background. Keep everything else identical.`,
	},
	{
		id: 'decompose',
		label: 'Decompose layers',
		group: 'foundational',
		description: 'Split a flat image into an inpainted background plus transparent layers.',
		backend: 'decompose',
		fields: [
			{ key: 'layers', label: 'Foreground layers', type: 'list', placeholder: 'torii gate\nthe cat\nKYOTO lettering', required: true },
			{
				key: 'image_size',
				label: 'Resolution',
				type: 'select',
				options: [
					{ value: '2K', label: '2K' },
					{ value: '4K', label: '4K' },
				],
			},
		],
		defaults: { image_size: '2K', thinking_level: 'high' },
		defaultSize: '2K',
		longRunning: true,
		buildParams: ( values ) => ( {
			layers: list( values, 'layers' ),
			image_size: text( values, 'image_size', '2K' ),
			thinking_level: 'high',
		} ),
		promptPreview: ( values ) => `Decompose into ${ list( values, 'layers' ).length + 1 } registered layers: ${ list( values, 'layers' ).join( ', ' ) }.`,
	},
	{
		id: 'vectorize',
		label: 'Layered SVG',
		group: 'foundational',
		description: 'Generate an editable layered SVG with live text and a PNG preview.',
		backend: 'vectorize',
		fields: [
			{ key: 'instructions', label: 'Art direction', type: 'textarea', placeholder: 'Named layers, live text, preserve the palette…' },
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '2K', thinking_level: 'medium' },
		defaultSize: '2K',
		longRunning: true,
		buildParams: ( values ) => ( {
			instructions: text( values, 'instructions' ),
			image_size: text( values, 'image_size', '2K' ),
			thinking_level: 'medium',
		} ),
		promptPreview: ( values ) => `Create a self-contained layered SVG with live <text> elements. ${ text( values, 'instructions' ) }`,
	},
	{
		id: 'upscale',
		label: 'Upscale master',
		group: 'foundational',
		description: 'Upscale to 2K/4K/8K. Run last, after the edit is approved.',
		backend: 'upscale',
		fields: [
			{
				key: 'target',
				label: 'Target',
				type: 'select',
				options: [
					{ value: '2K', label: '2K' },
					{ value: '4K', label: '4K' },
					{ value: '8K', label: '8K' },
				],
			},
			{ key: 'print_width_mm', label: 'Print width (mm)', type: 'number' },
		],
		defaults: { target: '4K', print_width_mm: 300 },
		defaultSize: '4K',
		longRunning: true,
		buildParams: ( values ) => ( {
			target: text( values, 'target', '4K' ),
			print_width_mm: Number( values.print_width_mm ?? 300 ),
		} ),
		promptPreview: ( values ) => `Direct upscale to ${ text( values, 'target', '4K' ) } (image-only input).`,
	},
	{
		id: 'segment',
		label: 'Segment objects',
		group: 'foundational',
		description: 'Extract one or more objects onto transparent PNGs.',
		backend: 'segment',
		fields: [
			{ key: 'objects', label: 'Objects', type: 'list', placeholder: 'mustard armchair\nfloor lamp\nmonstera', required: true },
			{
				key: 'placement',
				label: 'Placement',
				type: 'select',
				options: [
					{ value: 'canvas', label: 'Original canvas position' },
					{ value: 'centered', label: 'Centered cut-out' },
				],
			},
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '2K', placement: 'canvas' },
		defaultSize: '2K',
		buildParams: ( values ) => ( {
			objects: list( values, 'objects' ),
			placement: text( values, 'placement', 'canvas' ),
			image_size: text( values, 'image_size', '2K' ),
			thinking_level: 'high',
		} ),
		promptPreview: ( values ) => `Extract ${ list( values, 'objects' ).join( ', ' ) } as separate transparent cut-outs.`,
	},
	{
		id: 'depth',
		label: 'Depth / normals',
		group: 'foundational',
		description: 'Generate a pixel-aligned depth, normal, or instance map.',
		backend: 'depth',
		fields: [
			{
				key: 'kind',
				label: 'Map',
				type: 'select',
				options: [
					{ value: 'depth', label: 'Metric depth' },
					{ value: 'normals', label: 'Surface normals' },
					{ value: 'instances', label: 'Instance segmentation' },
				],
			},
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '2K', kind: 'depth' },
		defaultSize: '2K',
		buildParams: ( values ) => ( {
			kind: text( values, 'kind', 'depth' ),
			image_size: text( values, 'image_size', '2K' ),
			thinking_level: 'high',
		} ),
		promptPreview: ( values ) => `Generate a ${ text( values, 'kind', 'depth' ) } map aligned 1:1 with the image.`,
	},
	{
		id: 'quality-upscale',
		label: 'Improved visual quality',
		group: 'capability',
		description: 'Upscale an approved master to 2K, 4K, or 8K with direct upsampling.',
		backend: 'upscale',
		fields: [
			{
				key: 'target',
				label: 'Target',
				type: 'select',
				options: [
					{ value: '2K', label: '2K' },
					{ value: '4K', label: '4K' },
					{ value: '8K', label: '8K' },
				],
			},
			{ key: 'print_width_mm', label: 'Print width (mm)', type: 'number' },
		],
		defaults: { target: '4K', print_width_mm: 300 },
		defaultSize: '4K',
		longRunning: true,
		buildParams: ( values ) => ( {
			target: text( values, 'target', '4K' ),
			print_width_mm: Number( values.print_width_mm ?? 300 ),
		} ),
		promptPreview: ( values ) => `Direct upscale to ${ text( values, 'target', '4K' ) } (image-only input, no text).`,
	},
	{
		id: 'svg-layering',
		label: 'Live text (SVG)',
		group: 'capability',
		description: 'Editable headline and label typography in a layered SVG.',
		backend: 'vectorize',
		fields: [
			{ key: 'instructions', label: 'Typography notes', type: 'textarea', placeholder: 'Keep “PARIS JAZZ 2026” as live vector text in the brand font…' },
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '2K' },
		defaultSize: '2K',
		longRunning: true,
		buildParams: ( values ) => ( { instructions: text( values, 'instructions' ), image_size: text( values, 'image_size', '2K' ), thinking_level: 'high' } ),
		promptPreview: ( values ) => `Create a layered SVG with live text. ${ text( values, 'instructions' ) }`,
	},
	{
		id: 'relight',
		label: 'Adaptive lighting',
		group: 'capability',
		description: 'Relight a region to match the scene.',
		backend: 'precise-edit',
		fields: [
			{ key: 'change', label: 'Lighting change', type: 'textarea', placeholder: 'Match the warm window light from the left…', required: true },
			{ key: 'keep', label: 'Keep', type: 'text', placeholder: 'geometry, camera angle, and background' },
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '1K' },
		defaultSize: '1K',
		buildParams: editParams,
		promptPreview: ( values ) => `${ text( values, 'change' ) } Keep ${ text( values, 'keep', 'everything else unchanged' ) }. Change nothing else.`,
	},
	{
		id: 'scene-effects',
		label: 'Reflections & refraction',
		group: 'capability',
		description: 'Add scene-aware reflections, refraction, or glass effects.',
		backend: 'precise-edit',
		fields: [
			{ key: 'change', label: 'Effect', type: 'textarea', placeholder: 'Add a realistic reflection of the window on the glass table…', required: true },
			{ key: 'keep', label: 'Keep', type: 'text', placeholder: 'the product and lighting direction' },
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '1K' },
		defaultSize: '1K',
		buildParams: editParams,
		promptPreview: ( values ) => `${ text( values, 'change' ) } Keep ${ text( values, 'keep', 'everything else unchanged' ) }. Change nothing else.`,
	},
	{
		id: 'wrap-label',
		label: 'Wrapping graphics',
		group: 'capability',
		description: 'Wrap a flat label around a product with surface-aware text.',
		backend: 'precise-edit',
		fields: [
			{ key: 'change', label: 'Wrap instruction', type: 'textarea', placeholder: 'Wrap the label around the cylindrical candle, with the text creasing with the surface…', required: true },
			{ key: 'keep', label: 'Keep', type: 'text', placeholder: 'the product shape and lighting' },
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '1K' },
		defaultSize: '1K',
		buildParams: editParams,
		promptPreview: ( values ) => `${ text( values, 'change' ) } Keep ${ text( values, 'keep', 'everything else unchanged' ) }. Change nothing else.`,
	},
	{
		id: 'shadow',
		label: 'Adaptive shadows',
		group: 'capability',
		description: 'Add a contact shadow or remove a cast shadow.',
		backend: 'precise-edit',
		fields: [
			{ key: 'change', label: 'Shadow instruction', type: 'textarea', placeholder: 'Add a soft, semi-transparent contact shadow under the bottle…', required: true },
			{ key: 'keep', label: 'Keep', type: 'text', placeholder: 'the product silhouette and transparency' },
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '1K' },
		defaultSize: '1K',
		buildParams: editParams,
		promptPreview: ( values ) => `${ text( values, 'change' ) } Keep ${ text( values, 'keep', 'everything else unchanged' ) }. Change nothing else.`,
	},
	{
		id: 'consistency',
		label: 'Subject consistency',
		group: 'capability',
		description: 'Keep the same character or product across variants.',
		backend: 'precise-edit',
		fields: [
			{ key: 'change', label: 'Variant instruction', type: 'textarea', placeholder: 'Place the same character in a rainy Tokyo street at night…', required: true },
			{ key: 'keep', label: 'Keep', type: 'text', placeholder: 'the face, hair, outfit, and build' },
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '1K' },
		defaultSize: '1K',
		buildParams: editParams,
		promptPreview: ( values ) => `${ text( values, 'change' ) } Keep ${ text( values, 'keep', 'the subject identity unchanged' ) }. Change nothing else.`,
	},
	{
		id: 'text-render',
		label: 'Text rendering',
		group: 'capability',
		description: 'Render dense, legible text at 2K with high thinking.',
		backend: 'precise-edit',
		fields: [
			{ key: 'change', label: 'Text and layout', type: 'textarea', placeholder: 'Render the headline “In your own world.” in Google Sans Display…', required: true },
			{ key: 'keep', label: 'Keep', type: 'text', placeholder: 'the layout and palette' },
			{
				key: 'image_size',
				label: 'Resolution',
				type: 'select',
				options: [
					{ value: '2K', label: '2K (recommended)' },
					{ value: '4K', label: '4K' },
				],
			},
		],
		defaults: { image_size: '2K' },
		defaultSize: '2K',
		buildParams: ( values ) => ( { ...editParams( values ), thinking_level: 'high', image_size: text( values, 'image_size', '2K' ) } ),
		promptPreview: ( values ) => `${ text( values, 'change' ) } Keep ${ text( values, 'keep', 'the layout unchanged' ) }. Change nothing else.`,
	},
	{
		id: 'localize',
		label: 'Translate & localise',
		group: 'capability',
		description: 'Translate on-image copy while preserving the layout.',
		backend: 'precise-edit',
		fields: [
			{ key: 'change', label: 'Translation', type: 'textarea', placeholder: 'Translate every label into Spanish. Keep the layout identical.', required: true },
			{ key: 'keep', label: 'Keep', type: 'text', placeholder: 'the layout, fonts, and imagery' },
			{
				key: 'image_size',
				label: 'Resolution',
				type: 'select',
				options: [
					{ value: '2K', label: '2K (recommended)' },
					{ value: '4K', label: '4K' },
				],
			},
		],
		defaults: { image_size: '2K' },
		defaultSize: '2K',
		buildParams: ( values ) => ( { ...editParams( values ), thinking_level: 'high', image_size: text( values, 'image_size', '2K' ) } ),
		promptPreview: ( values ) => `${ text( values, 'change' ) } Keep ${ text( values, 'keep', 'the layout unchanged' ) }. Change nothing else.`,
	},
	{
		id: 'arch-preview',
		label: 'Architectural preview',
		group: 'capability',
		description: 'Blend a wireframe or sketch into a photoreal scene.',
		backend: 'precise-edit',
		fields: [
			{ key: 'change', label: 'Render instruction', type: 'textarea', placeholder: 'Render the wireframe as a photoreal timber pavilion at dusk…', required: true },
			{ key: 'keep', label: 'Keep', type: 'text', placeholder: 'the camera perspective and callouts' },
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '2K' },
		defaultSize: '2K',
		buildParams: editParams,
		promptPreview: ( values ) => `${ text( values, 'change' ) } Keep ${ text( values, 'keep', 'the perspective and callouts' ) }. Change nothing else.`,
	},
	{
		id: 'game-kit',
		label: 'Game kit',
		group: 'capability',
		description: 'Split key art into sky, midground, and foreground layers.',
		backend: 'decompose',
		fields: [
			{ key: 'layers', label: 'Layers', type: 'list', placeholder: 'sky and clouds\nmidground ruins\nforeground hero and grass', required: true },
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '2K', thinking_level: 'high' },
		defaultSize: '2K',
		longRunning: true,
		buildParams: ( values ) => ( { layers: list( values, 'layers' ), image_size: text( values, 'image_size', '2K' ), thinking_level: 'high' } ),
		promptPreview: ( values ) => `Decompose into parallax layers: ${ list( values, 'layers' ).join( ', ' ) }.`,
	},
	{
		id: 'map-to-3d',
		label: 'Painted map → 3D',
		group: 'capability',
		description: 'Depth-order a painted map and reconstruct hidden areas.',
		backend: 'decompose',
		fields: [
			{ key: 'layers', label: 'Depth layers', type: 'list', placeholder: 'distant mountains\nmidground forest\nforeground rocks', required: true },
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '2K', thinking_level: 'high' },
		defaultSize: '2K',
		longRunning: true,
		buildParams: ( values ) => ( { layers: list( values, 'layers' ), image_size: text( values, 'image_size', '2K' ), thinking_level: 'high' } ),
		promptPreview: ( values ) => `Decompose into depth-ordered layers and restore hidden areas: ${ list( values, 'layers' ).join( ', ' ) }.`,
	},
	{
		id: 'sticker',
		label: 'Custom sticker',
		group: 'capability',
		description: 'Create a die-cut sticker with true transparency.',
		backend: 'cutout',
		fields: [
			{ key: 'subject', label: 'Subject', type: 'text', placeholder: 'a kawaii red panda with a bamboo hat', required: true },
			{ key: 'shadow', label: 'Shadow', type: 'select', options: [
				{ value: 'no cast shadow', label: 'No cast shadow' },
				{ value: 'a soft, semi-transparent contact shadow', label: 'Soft contact shadow' },
			] },
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '1K', shadow: 'no cast shadow' },
		defaultSize: '1K',
		buildParams: ( values ) => ( {
			subject: text( values, 'subject', 'the subject' ),
			shadow: text( values, 'shadow', 'no cast shadow' ),
			image_size: text( values, 'image_size', '1K' ),
			background: 'transparent',
		} ),
		promptPreview: ( values ) => `A die-cut sticker of ${ text( values, 'subject' ) } with a clean silhouette, ${ text( values, 'shadow', 'no cast shadow' ) }.`,
	},
	{
		id: 'sketch-to-render',
		label: 'Sketch → render',
		group: 'capability',
		description: 'Turn a rough sketch into a polished render while keeping the layout.',
		backend: 'precise-edit',
		fields: [
			{ key: 'change', label: 'Render instruction', type: 'textarea', placeholder: 'Turn this pencil sketch into a polished concept-car showroom photo…', required: true },
			{ key: 'keep', label: 'Keep', type: 'text', placeholder: 'the sketch lines, proportions, and layout' },
			{ ...SIZE_FIELD, key: 'image_size' },
		],
		defaults: { image_size: '2K' },
		defaultSize: '2K',
		buildParams: editParams,
		promptPreview: ( values ) => `${ text( values, 'change' ) } Keep ${ text( values, 'keep', 'the sketch layout' ) }. Change nothing else.`,
	},
];

export function recipeById( id: string ): CanvasRecipe | undefined {
	return CANVAS_RECIPES.find( ( recipe ) => recipe.id === id );
}
