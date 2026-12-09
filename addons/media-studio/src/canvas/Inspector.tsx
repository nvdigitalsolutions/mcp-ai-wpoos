// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Layer inspector for the selected layer.
 *
 * Edits transform, opacity, blend mode, lock state and text properties.
 */

import { __ } from '@wordpress/i18n';
import type { CanvasLayer, LayerTransform } from './document';

interface InspectorProps {
	layer: CanvasLayer | null;
	onPatch: ( patch: Partial< CanvasLayer >, key?: string ) => void;
	onTransform: ( patch: Partial< LayerTransform >, key?: string ) => void;
	onDelete: () => void;
	onDuplicate: () => void;
}

function numberValue( value: unknown, fallback = 0 ): number {
	const parsed = Number( value );

	return Number.isFinite( parsed ) ? parsed : fallback;
}

export function Inspector( { layer, onPatch, onTransform, onDelete, onDuplicate }: InspectorProps ) {
	if ( ! layer ) {
		return (
			<aside className="nvoos-canvas-panel nvoos-canvas-inspector" aria-label={ __( 'Inspector', 'nvoos-media-studio' ) }>
				<h2>{ __( 'Inspector', 'nvoos-media-studio' ) }</h2>
				<p className="nvoos-canvas-hint">{ __( 'Select a layer to edit its properties.', 'nvoos-media-studio' ) }</p>
			</aside>
		);
	}

	return (
		<aside className="nvoos-canvas-panel nvoos-canvas-inspector" aria-label={ __( 'Inspector', 'nvoos-media-studio' ) }>
			<h2>{ __( 'Inspector', 'nvoos-media-studio' ) }</h2>

			<section>
				<label htmlFor="nvoos-canvas-layer-name">{ __( 'Layer name', 'nvoos-media-studio' ) }</label>
				<input
					id="nvoos-canvas-layer-name"
					type="text"
					value={ layer.name }
					onChange={ ( event ) => onPatch( { name: event.target.value }, `name:${ layer.id }` ) }
				/>
			</section>

			<section className="nvoos-canvas-inspector-row">
				<label>
					<input
						type="checkbox"
						checked={ layer.visible }
						onChange={ ( event ) => onPatch( { visible: event.target.checked } ) }
					/>
					{ __( 'Visible', 'nvoos-media-studio' ) }
				</label>
				<label>
					<input
						type="checkbox"
						checked={ layer.locked }
						onChange={ ( event ) => onPatch( { locked: event.target.checked } ) }
					/>
					{ __( 'Locked', 'nvoos-media-studio' ) }
				</label>
			</section>

			<section>
				<label htmlFor="nvoos-canvas-opacity">{ __( 'Opacity', 'nvoos-media-studio' ) }</label>
				<input
					id="nvoos-canvas-opacity"
					type="range"
					min="0"
					max="1"
					step="0.01"
					value={ layer.opacity }
					onChange={ ( event ) => onPatch( { opacity: numberValue( event.target.value, 1 ) }, `opacity:${ layer.id }` ) }
				/>
				<span className="nvoos-canvas-value">{ Math.round( layer.opacity * 100 ) }%</span>
			</section>

			<section>
				<label htmlFor="nvoos-canvas-blend">{ __( 'Blend mode', 'nvoos-media-studio' ) }</label>
				<select
					id="nvoos-canvas-blend"
					value={ layer.blend }
					onChange={ ( event ) => onPatch( { blend: event.target.value } ) }
				>
					<option value="normal">{ __( 'Normal', 'nvoos-media-studio' ) }</option>
					<option value="multiply">{ __( 'Multiply', 'nvoos-media-studio' ) }</option>
					<option value="screen">{ __( 'Screen', 'nvoos-media-studio' ) }</option>
					<option value="overlay">{ __( 'Overlay', 'nvoos-media-studio' ) }</option>
				</select>
			</section>

			<fieldset>
				<legend>{ __( 'Transform', 'nvoos-media-studio' ) }</legend>
				<div className="nvoos-canvas-grid-2">
					<label>
						{ __( 'X', 'nvoos-media-studio' ) }
						<input
							type="number"
							value={ layer.transform.x }
							onChange={ ( event ) => onTransform( { x: numberValue( event.target.value ) }, `x:${ layer.id }` ) }
						/>
					</label>
					<label>
						{ __( 'Y', 'nvoos-media-studio' ) }
						<input
							type="number"
							value={ layer.transform.y }
							onChange={ ( event ) => onTransform( { y: numberValue( event.target.value ) }, `y:${ layer.id }` ) }
						/>
					</label>
					<label>
						{ __( 'Scale', 'nvoos-media-studio' ) }
						<input
							type="number"
							min="0.01"
							step="0.01"
							value={ layer.transform.scale }
							onChange={ ( event ) => onTransform( { scale: Math.max( 0.01, numberValue( event.target.value, 1 ) ) }, `scale:${ layer.id }` ) }
						/>
					</label>
					<label>
						{ __( 'Rotation', 'nvoos-media-studio' ) }
						<input
							type="number"
							step="1"
							value={ layer.transform.rotation }
							onChange={ ( event ) => onTransform( { rotation: numberValue( event.target.value ) }, `rotation:${ layer.id }` ) }
						/>
					</label>
				</div>
			</fieldset>

			{ layer.type === 'text' && layer.text && (
				<fieldset>
					<legend>{ __( 'Text', 'nvoos-media-studio' ) }</legend>
					<label htmlFor="nvoos-canvas-text-content">{ __( 'Content', 'nvoos-media-studio' ) }</label>
					<textarea
						id="nvoos-canvas-text-content"
						value={ layer.text.content }
						onChange={ ( event ) =>
							onPatch( { text: { ...layer.text!, content: event.target.value } }, `text:${ layer.id }` )
						}
					/>
					<label htmlFor="nvoos-canvas-text-font">{ __( 'Font', 'nvoos-media-studio' ) }</label>
					<input
						id="nvoos-canvas-text-font"
						type="text"
						value={ layer.text.font }
						onChange={ ( event ) => onPatch( { text: { ...layer.text!, font: event.target.value } }, `font:${ layer.id }` ) }
					/>
					<div className="nvoos-canvas-grid-2">
						<label>
							{ __( 'Size', 'nvoos-media-studio' ) }
							<input
								type="number"
								min="6"
								value={ layer.text.size }
								onChange={ ( event ) => onPatch( { text: { ...layer.text!, size: numberValue( event.target.value, 24 ) } }, `size:${ layer.id }` ) }
							/>
						</label>
						<label>
							{ __( 'Colour', 'nvoos-media-studio' ) }
							<input
								type="color"
								value={ layer.text.color }
								onChange={ ( event ) => onPatch( { text: { ...layer.text!, color: event.target.value } }, `color:${ layer.id }` ) }
							/>
						</label>
					</div>
					<label htmlFor="nvoos-canvas-text-background">
						{ __( 'Backdrop (for contrast)', 'nvoos-media-studio' ) }
					</label>
					<input
						id="nvoos-canvas-text-background"
						type="color"
						value={ layer.text.background ?? '#ffffff' }
						onChange={ ( event ) => onPatch( { text: { ...layer.text!, background: event.target.value } }, `background:${ layer.id }` ) }
					/>
					<label htmlFor="nvoos-canvas-text-align">{ __( 'Align', 'nvoos-media-studio' ) }</label>
					<select
						id="nvoos-canvas-text-align"
						value={ layer.text.align }
						onChange={ ( event ) =>
							onPatch( { text: { ...layer.text!, align: event.target.value as 'left' | 'center' | 'right' } } )
						}
					>
						<option value="left">{ __( 'Left', 'nvoos-media-studio' ) }</option>
						<option value="center">{ __( 'Center', 'nvoos-media-studio' ) }</option>
						<option value="right">{ __( 'Right', 'nvoos-media-studio' ) }</option>
					</select>
				</fieldset>
			) }

			<div className="nvoos-canvas-inspector-actions">
				<button type="button" onClick={ onDuplicate }>
					{ __( 'Duplicate', 'nvoos-media-studio' ) }
				</button>
				<button type="button" className="is-danger" onClick={ onDelete }>
					{ __( 'Delete layer', 'nvoos-media-studio' ) }
				</button>
			</div>
		</aside>
	);
}
