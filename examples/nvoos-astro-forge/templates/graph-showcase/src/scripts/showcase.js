// SPDX-License-Identifier: MIT
/**
 * @fileoverview Graph Showcase stage — a continuous, full-bleed lens over a Content Graph.
 *
 * Data:  @nvdigitalsolutions/nvoos-content-graph-client (read-only REST)
 * Style: @nvdigitalsolutions/nvoos-graph-theme (same engine as the plugin)
 *
 * Config is read from window.NVOOS_GRAPH_SHOWCASE (injected by the page):
 *   { endpoint, token?, tour?, credential? }
 */
import * as CG from '@nvdigitalsolutions/nvoos-content-graph-client';
import * as Theme from '@nvdigitalsolutions/nvoos-graph-theme';
import cytoscape from 'cytoscape';
import fcose from 'cytoscape-fcose';

cytoscape.use(fcose);

const cfg = window.NVOOS_GRAPH_SHOWCASE || {};

/** Read the bearer token (from the env-injected value) if present. */
function authHeaders() {
	return cfg.token ? { Authorization: 'Bearer ' + cfg.token } : {};
}

async function main() {
	const container = document.getElementById('stage-canvas');
	const status = document.getElementById('stage-status');
	if (!container) return;

	CG.configure({
		baseUrl: cfg.endpoint,
		headers: authHeaders(),
		credentials: 'omit',
	});

	let visual, nodes, edges;
	try {
		const visualResp = await CG.getVisualConfig();
		visual = visualResp.visual || {};
		nodes = await CG.listNodes({ per_page: cfg.maxNodes || 400 });
		edges = await CG.listEdges({ per_page: cfg.maxEdges || 2000 });
	} catch (err) {
		if (status) {
			status.textContent = 'Graph unavailable — check the endpoint and credential.';
			status.hidden = false;
		}
		return;
	}

	// Build Cytoscape elements.
	const maxDegree = nodes.reduce((m, n) => Math.max(m, n.degree || 1), 1);
	const elements = [];
	const seen = new Set();
	for (const n of nodes) {
		seen.add(n.node_id);
		elements.push({
			data: {
				id: n.node_id,
				label: n.label,
				type: n.type,
				degree: n.degree || 1,
				community_id: n.community_id || '',
				color: Theme.nodeColor(visual, n, maxDegree),
				icon: visual.show_icons ? Theme.iconDataUri(visual, n.type, Theme.nodeColor(visual, n, maxDegree), Theme.tokens(visual)) : '',
				shape: (visual.node_shapes && visual.shape_map && visual.shape_map[n.type]) || 'ellipse',
				size: Theme.nodeSize(n.degree || 1, maxDegree, visual),
			},
		});
	}
	for (const e of edges) {
		if (!seen.has(e.source_node_id) || !seen.has(e.target_node_id)) continue;
		elements.push({
			data: {
				id: 'e_' + e.id,
				source: e.source_node_id,
				target: e.target_node_id,
				relation: e.relation || 'related_to',
				confidence: parseFloat(e.confidence) || 1,
				edgeColor: Theme.edgeFamilyColor(e.relation, Theme.tokens(visual), visual),
			},
		});
	}

	const cy = cytoscape({
		container,
		elements,
		style: Theme.buildStylesheet(visual, { cy: null }),
		pixelRatio: 1,
		textureOnViewport: true,
		hideEdgesOnViewport: true,
		layout: (Theme.layoutPresets(visual)['fcose-balanced'] || {}).options,
	});

	Theme.applyChrome(container, visual);
	document.documentElement.classList.add('stage-ready');

	// View presets (director rail).
	const views = visual.views || {};
	const applyView = (slug) => {
		const v = views[slug];
		if (!v) return;
		if (v.color_by) visual.color_by = v.color_by;
		if (v.layout) {
			const preset = Theme.layoutPresets(visual)[v.layout] || Theme.layoutPresets(visual)['fcose-balanced'];
			if (preset && cy.layout) cy.layout(preset.options).run();
		}
	};
	const viewButtons = document.querySelectorAll('[data-view]');
	viewButtons.forEach((btn) => btn.addEventListener('click', () => applyView(btn.getAttribute('data-view'))));

	// Tour (reduced-motion gated).
	let tourTimer = null;
	const tourActive = { on: false };
	const stopTour = () => {
		if (tourTimer) clearInterval(tourTimer);
		tourTimer = null;
		tourActive.on = false;
		document.body.classList.remove('stage-touring');
	};
	const startTour = () => {
		if (tourActive.on) return stopTour();
		if (Theme.reducedMotion()) return;
		const order = cy.nodes().sort((a, b) => (parseInt(b.data('degree'), 10) || 0) - (parseInt(a.data('degree'), 10) || 0)).slice(0, 12);
		let i = 0;
		tourActive.on = true;
		document.body.classList.add('stage-touring');
		const step = () => {
			if (!tourActive.on || !order.length) return stopTour();
			const node = order[i % order.length];
			i++;
			cy.animate({ center: { eles: node }, zoom: 0.9 }, { duration: 400 });
		};
		step();
		tourTimer = setInterval(step, cfg.tourInterval || 2500);
	};
	const tourBtn = document.getElementById('stage-tour');
	if (tourBtn) tourBtn.addEventListener('click', startTour);
	document.addEventListener('keydown', (e) => {
		if (e.key === 'f' || e.key === 'F') document.body.classList.toggle('stage-lens');
		if (e.key === 'Escape') {
			stopTour();
			document.body.classList.remove('stage-lens');
		}
		if (e.key === 't' || e.key === 'T') startTour();
	});

	// Auto-tour on load if requested in config.
	if (cfg.tour && !Theme.reducedMotion()) startTour();
}

main();
