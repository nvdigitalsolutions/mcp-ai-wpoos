// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Reference-image strip for Nano Banana 3.
 *
 * Holds up to 14 reference images, honouring the model's object and character caps.
 */

import { __ } from '@wordpress/i18n';
import type { CanvasReference } from './document';

interface ReferenceStripProps {
	references: CanvasReference[];
	onAdd: () => void;
	onRemove: ( attachmentId: number ) => void;
	disabled?: boolean;
}

export function ReferenceStrip( { references, onAdd, onRemove, disabled = false }: ReferenceStripProps ) {
	return (
		<section className="nvoos-canvas-references" aria-label={ __( 'Reference images', 'nvoos-media-studio' ) }>
			<div className="nvoos-canvas-references-header">
				<h3>{ __( 'References', 'nvoos-media-studio' ) }</h3>
				<button type="button" onClick={ onAdd } disabled={ disabled || references.length >= 14 }>
					{ __( 'Add reference', 'nvoos-media-studio' ) }
				</button>
			</div>
			{ references.length === 0 ? (
				<p className="nvoos-canvas-hint">
					{ __( 'Add up to 14 images to keep a subject, product, or style consistent.', 'nvoos-media-studio' ) }
				</p>
			) : (
				<ul>
					{ references.map( ( reference ) => (
						<li key={ reference.attachment_id }>
							{ reference.url ? (
								<img src={ reference.url } alt={ reference.title ?? __( 'Reference', 'nvoos-media-studio' ) } />
							) : (
								<span aria-hidden="true">#{ reference.attachment_id }</span>
							) }
							<button
								type="button"
								aria-label={ __( 'Remove reference', 'nvoos-media-studio' ) }
								onClick={ () => onRemove( reference.attachment_id ) }
							>
								×
							</button>
						</li>
					) ) }
				</ul>
			) }
			<p className="nvoos-canvas-hint">
				{ `${ references.length }/14` } { __( 'references', 'nvoos-media-studio' ) }
			</p>
		</section>
	);
}
