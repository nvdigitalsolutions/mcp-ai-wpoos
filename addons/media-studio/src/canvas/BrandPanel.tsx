// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Brand Lock panel for canvas documents.
 *
 * Reads Design System colour and font tokens and reports WCAG AA contrast per text layer.
 */

import { __ } from '@wordpress/i18n';
import type { BrandAudit, CanvasLayer } from './document';
import type { BrandPayload } from './useCanvasApi';

interface BrandPanelProps {
	brand: BrandPayload | null;
	audit: BrandAudit | null;
	selected: CanvasLayer | null;
	onColor: ( color: string ) => void;
	onFont: ( font: string ) => void;
}

export function BrandPanel( { brand, audit, selected, onColor, onFont }: BrandPanelProps ) {
	const textSelected = selected?.type === 'text';

	return (
		<section className="nvoos-canvas-brand" aria-label={ __( 'Brand Lock', 'nvoos-media-studio' ) }>
			<h2>{ __( 'Brand Lock', 'nvoos-media-studio' ) }</h2>

			{ ! brand?.available && (
				<p className="nvoos-canvas-hint">
					{ __( 'The Design System addon is not active. Token and font locks degrade gracefully; manual values are still allowed.', 'nvoos-media-studio' ) }
				</p>
			) }

			{ brand?.brand?.name && <p className="nvoos-canvas-brand-name">{ brand.brand.name }</p> }

			{ brand && brand.palette.length > 0 && (
				<div className="nvoos-canvas-swatches">
					<h3>{ __( 'Palette', 'nvoos-media-studio' ) }</h3>
					<ul>
						{ brand.palette.map( ( token ) => (
							<li key={ token.id }>
								<button
									type="button"
									disabled={ ! textSelected }
									title={ `${ token.label } · ${ token.value }` }
									onClick={ () => onColor( token.value ) }
								>
									<span className="nvoos-canvas-swatch" style={ { background: token.value } } aria-hidden="true" />
									{ token.label }
								</button>
							</li>
						) ) }
					</ul>
					{ ! textSelected && (
						<p className="nvoos-canvas-hint">{ __( 'Select a text layer to apply a brand colour.', 'nvoos-media-studio' ) }</p>
					) }
				</div>
			) }

			{ brand && brand.fonts.length > 0 && (
				<div className="nvoos-canvas-brand-fonts">
					<h3>{ __( 'Fonts', 'nvoos-media-studio' ) }</h3>
					<ul>
						{ brand.fonts.map( ( token ) => (
							<li key={ token.id }>
								<button type="button" disabled={ ! textSelected } onClick={ () => onFont( token.value ) }>
									{ token.label }
								</button>
							</li>
						) ) }
					</ul>
				</div>
			) }

			{ audit && audit.results.length > 0 && (
				<div className="nvoos-canvas-contrast">
					<h3>{ __( 'Contrast', 'nvoos-media-studio' ) }</h3>
					<ul>
						{ audit.results.map( ( result ) => (
							<li key={ result.layer_id } data-status={ result.status }>
								<span>{ result.name || result.layer_id }</span>
								<span>
									{ result.ratio === null
										? __( 'unknown', 'nvoos-media-studio' )
										: `${ result.ratio }:1` }
								</span>
								<strong>{ result.status }</strong>
							</li>
						) ) }
					</ul>
				</div>
			) }
		</section>
	);
}
