// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Proof view for a canvas document.
 *
 * Shows the provenance manifest, masters, spend and contrast results before export.
 */

import { __ } from '@wordpress/i18n';
import type { CanvasDocument } from './document';

interface ManifestLayer {
	attachment_id?: number;
	sha256?: string;
}

interface Manifest {
	claim_generator?: string;
	generated_at?: string;
	export_sha256?: string;
	layers?: ManifestLayer[];
	references?: ManifestLayer[];
	assertions?: Array< { label?: string } >;
}

interface ExportRecord {
	url?: string;
	attachment_id?: number;
	provenance_status?: string;
	c2pa_reason?: string;
	sha256?: string;
	signed_at?: string;
}

function asObject< T >( value: unknown ): T | null {
	return value && typeof value === 'object' ? ( value as T ) : null;
}

export function ProofView( { document }: { document: CanvasDocument } ) {
	const manifest = asObject< Manifest >( document.provenance.composite_manifest );
	const lastExport = asObject< ExportRecord >( document.provenance.last_signed_export );
	const audit = document.provenance.brand_audit;
	const totalCost = document.graph.nodes.reduce( ( sum, node ) => sum + ( node.cost_usd ?? 0 ), 0 );
	const status = lastExport?.provenance_status ?? 'none';

	return (
		<section className="nvoos-canvas-proof-view" aria-label={ __( 'Proof view', 'nvoos-media-studio' ) }>
			<h2>{ __( 'Proof view', 'nvoos-media-studio' ) }</h2>

			<dl>
				<dt>{ __( 'Provenance status', 'nvoos-media-studio' ) }</dt>
				<dd data-status={ status }>{ status }</dd>
				<dt>{ __( 'SynthID', 'nvoos-media-studio' ) }</dt>
				<dd>{ document.provenance.synthid }</dd>
				<dt>{ __( 'Operations', 'nvoos-media-studio' ) }</dt>
				<dd>{ document.graph.nodes.length }</dd>
				<dt>{ __( 'Spend', 'nvoos-media-studio' ) }</dt>
				<dd>${ totalCost.toFixed( 4 ) }</dd>
				{ manifest?.export_sha256 && (
					<>
						<dt>{ __( 'Export SHA-256', 'nvoos-media-studio' ) }</dt>
						<dd>
							<code>{ manifest.export_sha256 }</code>
						</dd>
					</>
				) }
				{ manifest?.claim_generator && (
					<>
						<dt>{ __( 'Claim generator', 'nvoos-media-studio' ) }</dt>
						<dd>{ manifest.claim_generator }</dd>
					</>
				) }
				{ manifest && (
					<>
						<dt>{ __( 'Ingredients', 'nvoos-media-studio' ) }</dt>
						<dd>
							{ manifest.layers?.length ?? 0 } { __( 'layers', 'nvoos-media-studio' ) } ·{ ' ' }
							{ manifest.references?.length ?? 0 } { __( 'references', 'nvoos-media-studio' ) }
						</dd>
					</>
				) }
				{ audit && (
					<>
						<dt>{ __( 'Contrast audit', 'nvoos-media-studio' ) }</dt>
						<dd>
							{ audit.failures > 0
								? `${ audit.failures } ${ __( 'failure(s)', 'nvoos-media-studio' ) }`
								: __( 'passing', 'nvoos-media-studio' ) }
						</dd>
					</>
				) }
			</dl>

			{ lastExport?.url && (
				<p>
					<a href={ lastExport.url } target="_blank" rel="noreferrer">
						{ __( 'Open signed export', 'nvoos-media-studio' ) }
					</a>
				</p>
			) }

			<p className="nvoos-canvas-disclosure">
				{ __( 'AI-generated or AI-edited content. Provider watermarking may not survive compositing; the composite manifest and IPTC fields are the durable disclosure.', 'nvoos-media-studio' ) }
			</p>

			{ manifest?.assertions && manifest.assertions.length > 0 && (
				<ul className="nvoos-canvas-assertions">
					{ manifest.assertions.map( ( assertion, index ) => (
						<li key={ `${ assertion.label ?? 'assertion' }-${ index }` }>{ assertion.label }</li>
					) ) }
				</ul>
			) }
		</section>
	);
}
