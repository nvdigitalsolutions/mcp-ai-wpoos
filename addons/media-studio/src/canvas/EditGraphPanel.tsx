// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Edit graph panel for canvas operations.
 *
 * Lists masters, compare pairs and branches so a run can fork without losing an approved base.
 */

import { __ } from '@wordpress/i18n';
import type { CanvasDocument, CanvasMaster } from './document';

interface LastExport {
	attachment_id?: number;
	url?: string;
	provenance_status?: string;
	sha256?: string;
}

interface EditGraphPanelProps {
	document: CanvasDocument;
	compareUrl: string;
	onCompare: ( url: string ) => void;
	onBranch: () => void;
	busy: string;
}

function exportRecord( value: unknown ): LastExport | null {
	return value && typeof value === 'object' ? ( value as LastExport ) : null;
}

function masterUrl( master: CanvasMaster | Record< string, unknown > ): string {
	const value = ( master as CanvasMaster ).url;

	return typeof value === 'string' ? value : '';
}

export function EditGraphPanel( { document, compareUrl, onCompare, onBranch, busy }: EditGraphPanelProps ) {
	const nodes = [ ...document.graph.nodes ].reverse();
	const masters = document.graph.masters;
	const lastExport = exportRecord( document.provenance.last_signed_export );

	return (
		<section className="nvoos-canvas-graph" aria-label={ __( 'Edit graph', 'nvoos-media-studio' ) }>
			<div className="nvoos-canvas-graph-header">
				<h2>{ __( 'Edit graph', 'nvoos-media-studio' ) }</h2>
				<button type="button" onClick={ onBranch } disabled={ Boolean( busy ) }>
					{ __( 'Branch to new document', 'nvoos-media-studio' ) }
				</button>
			</div>

			{ masters.length > 0 && (
				<div className="nvoos-canvas-masters">
					<h3>{ __( 'Masters', 'nvoos-media-studio' ) }</h3>
					<ul>
						{ masters.map( ( master, index ) => {
							const url = masterUrl( master );

							return (
								<li key={ ( master as CanvasMaster ).id ?? index }>
									<span>{ ( master as CanvasMaster ).label ?? __( 'Master', 'nvoos-media-studio' ) }</span>
									{ url && (
										<>
											<button
												type="button"
												aria-pressed={ compareUrl === url }
												onClick={ () => onCompare( compareUrl === url ? '' : url ) }
											>
												{ compareUrl === url ? __( 'Stop compare', 'nvoos-media-studio' ) : __( 'Compare', 'nvoos-media-studio' ) }
											</button>
											<a href={ url } target="_blank" rel="noreferrer">
												{ __( 'Open', 'nvoos-media-studio' ) }
											</a>
										</>
									) }
								</li>
							);
						} ) }
					</ul>
				</div>
			) }

			{ lastExport?.url && (
				<p className="nvoos-canvas-last-export" aria-live="polite">
					{ __( 'Last export:', 'nvoos-media-studio' ) }{ ' ' }
					<a href={ lastExport.url } target="_blank" rel="noreferrer">
						{ lastExport.provenance_status ?? __( 'open', 'nvoos-media-studio' ) }
					</a>
					{ lastExport.sha256 && <code title={ lastExport.sha256 }>{ lastExport.sha256.slice( 0, 12 ) }…</code> }
				</p>
			) }

			<ol className="nvoos-canvas-nodes">
				{ nodes.length === 0 && <li>{ __( 'No operations yet.', 'nvoos-media-studio' ) }</li> }
				{ nodes.map( ( node ) => (
					<li key={ node.id } data-status={ node.status }>
						<strong>{ node.type }</strong>
						<span className="nvoos-canvas-node-status">{ node.status }</span>
						{ typeof node.cost_usd === 'number' && (
							<span>${ node.cost_usd.toFixed( 4 ) }</span>
						) }
						{ node.parent && <span title={ node.parent }>↳ { node.parent.slice( 0, 8 ) }</span> }
						{ node.error?.message && <span className="nvoos-canvas-node-error">{ node.error.message }</span> }
					</li>
				) ) }
			</ol>
		</section>
	);
}
