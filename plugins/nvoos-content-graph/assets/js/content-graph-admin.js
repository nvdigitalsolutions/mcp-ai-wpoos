// SPDX-License-Identifier: GPL-3.0-or-later
/* jshint esversion: 6 */
/**
 * NV oOS Content Graph — Admin Graph Explorer
 *
 * Handles the Cytoscape.js graph explorer on the Knowledge Graph admin page
 * (themes, icons, legend, minimap, zoom cluster, layout presets, edge
 * styling, keyboard navigation, export), the "Rebuild Graph" button, and
 * the Appearance tab's color pickers / presets.
 *
 * All visual decisions are delegated to the shared theme engine
 * (assets/js/content-graph-theme.js), fed by the `visual` config object
 * localized server-side (NvoosContentGraph\Visual\Tokens::visual_config()).
 *
 * @package NvoosContentGraph
 * @since   0.5.0
 */
( function ( $ ) {
	'use strict';

	var cy = null;
	var config = window.nvoosContentGraphAdmin || {};
	var theme = window.nvoosContentGraphTheme || null;
	var visual = config.visual || {};
	var tokens = {};
	var typesSeen = {};
	var maxDegree = 1;
	var communitiesSeen = {};
	var viewSaveTimer = null;
	var minimapDirty = false;
	var edgeCountTotal = 0;
	var edgeCountRendered = 0;

	var EDGE_BUDGET = 2000;    // max rendered edges (perf budget).
	var DENSITY_AT  = 500;     // auto-density above this many edges.
	var EDGE_FLOW_MAX = 300;   // marching-dash cap (continuous redraw cost).
	var EDGE_FLOW_PERIOD = 10; // dash pattern 6+4 — one full cycle.

	// Hover focus + tooltip state (Bloom-style neighborhood spotlight).
	var hoverNode = null;
	var tooltipEl = null;
	var containerEl = null;
	var detailRequestSeq = 0;

	// Search state (debounced highlight + match count + Enter-to-focus).
	var searchTimer = null;
	var searchMatches = null;

	// Edge flow (marching dashes) state.
	var edgeFlowOn = false;
	var edgeFlowRaf = null;
	var edgeFlowOffset = 0;

	// 3D lens state (Proposal 238) — the WebGL bundle loads only when pressed.
	var dim3d = config.dim3d || {};
	var dim3dOn = false;
	var scene3d = null;
	var scene3dBusy = false;
	var scene3dLost = null;
	var layout3d = '3d-force';
	var cy2dLayout = 'fcose-balanced';
	var sync3DTimer = null;
	var sync3DLast = 0;
	var restore3DOnContext = false;
	var explorerObserver = null;

	// Node list / table view (accessible equivalent of the graph, 2D + 3D).
	var nodeListOpen = false;
	var nodeListSort = { key: 'label', dir: 1 };

	/**
	 * Humanize a slug ("shop_order" -> "Shop order").
	 */
	function humanizeSlug( slug ) {
		if ( ! slug ) {
			return '';
		}
		var spaced = slug.toString().replace( /[-_]+/g, ' ' ).trim();
		return spaced.charAt( 0 ).toUpperCase() + spaced.slice( 1 );
	}

	/**
	 * Re-render the legend for the current color encoding.
	 */
	function renderLegend( nodeSet ) {
		var $legend = $( '#nvoos-content-graph-legend' );
		if ( ! $legend.length ) {
			return;
		}
		if ( ! visual.show_legend ) {
			$legend.hide();
			return;
		}

		var html = '<h4 class="nvoos-cg-legend-title">' + ( ( config.i18n && config.i18n.legend ) || 'Legend' ) + '</h4>';
		var mode = visual.color_by || 'type';

		if ( mode === 'type' ) {
			html += '<ul class="nvoos-cg-legend-list">';
			$.each( typesSeen, function ( type ) {
				var color = theme.colorForType( type, visual );
				var icon = visual.show_icons ? theme.iconDataUri( visual, type, color, tokens ) : '';
				html += '<li class="nvoos-cg-legend-row" data-filter-type="' +
					$( '<div/>' ).text( type ).html() + '" tabindex="0">' +
					'<span class="nvoos-cg-legend-swatch" style="background:' + color + '">' +
					( icon ? '<img src="' + icon + '" alt="" aria-hidden="true">' : '' ) +
					'</span><span class="nvoos-cg-legend-label">' +
					$( '<div/>' ).text( ( config.type_labels && config.type_labels[ type ] ) || humanizeSlug( type ) ).html() +
					'</span></li>';
			} );
			html += '</ul>';
		} else if ( mode === 'community' ) {
			html += '<ul class="nvoos-cg-legend-list">';
			$.each( communitiesSeen, function ( cid ) {
				var color = theme.communityColor( cid, visual );
				html += '<li class="nvoos-cg-legend-row" data-filter-community="' +
					$( '<div/>' ).text( cid ).html() + '" tabindex="0">' +
					'<span class="nvoos-cg-legend-swatch" style="background:' + color + '"></span>' +
					'<span class="nvoos-cg-legend-label">' + $( '<div/>' ).text( cid || '—' ).html() + '</span></li>';
			} );
			html += '</ul>';
		} else if ( mode === 'degree' ) {
			var ramp = visual.degree_ramp || [ '#440154', '#3b528b', '#21918c', '#5ec962', '#fde725' ];
			var stops = '';
			$.each( ramp, function ( _, c ) {
				stops += '<span class="nvoos-cg-legend-ramp-stop" style="background:' + c + '"></span>';
			} );
			html += '<p class="nvoos-cg-legend-ramp">' + stops + '</p>' +
				'<p class="nvoos-cg-legend-note">1 — ' + maxDegree + ' connections</p>';
		} else {
			html += '<p class="nvoos-cg-legend-note">' + tokens.accent + ' — single accent color</p>';
		}

		$legend.html( html ).removeAttr( 'hidden' );
	}

	/**
	 * Recompute colors/icons/shapes for every node after a color-mode or
	 * theme change, then restyle.
	 */
	function restyleNodes() {
		if ( ! cy ) {
			return;
		}
		cy.batch( function () {
			cy.nodes().forEach( function ( n ) {
				var d = n.data();
				var color = theme.nodeColor( visual, d, maxDegree );
				d.color = color;
				d.icon = visual.show_icons ? theme.iconDataUri( visual, d.type, color, tokens ) : '';
				d.shape = ( visual.node_shapes && visual.shape_map && visual.shape_map[ d.type ] ) || 'ellipse';
				n.data( d );
			} );
			cy.edges().forEach( function ( e ) {
				e.data( 'edgeColor', theme.edgeFamilyColor( e.data( 'relation' ), tokens, visual ) );
			} );
		} );
		cy.style( theme.buildStylesheet( visual, { cy: cy } ) );
		theme.applyChrome( document.querySelector( '#nvoos-content-graph-explorer' ), visual );
		renderLegend();
		markMinimapDirty();
		scheduleLabelLod();
		sync3D();
	}

	/**
	 * Apply the current edge style preset to edge element data.
	 */
	function applyEdgeStyle( edgeStyle ) {
		if ( ! cy ) {
			return;
		}
		var t = tokens;
		var mode = edgeStyle || visual.edge_style || 'plain';
		if ( mode === 'auto' ) {
			mode = edgeCountRendered > DENSITY_AT ? 'density' : 'plain';
		}

		cy.batch( function () {
			cy.edges().forEach( function ( e ) {
				var d = e.data();
				var confidence = parseFloat( d.confidence ) || 1;
				switch ( mode ) {
					case 'arrows':
						d.curve = 'bezier';
						d.arrow = 'triangle';
						d.edgeWidth = 1;
						break;
					case 'tapered':
						d.curve = 'bezier';
						d.arrow = 'triangle';
						d.edgeWidth = Math.max( 1, Math.min( 4, 1 + confidence * 3 ) );
						break;
					case 'density':
						d.curve = 'haystack';
						d.arrow = 'none';
						d.edgeWidth = 1;
						break;
					case 'plain':
					default:
						d.curve = 'bezier';
						d.arrow = 'none';
						d.edgeWidth = 1;
						break;
				}
				e.data( d );
			} );
		} );

		// Directional dash flow follows the active edge style.
		startEdgeFlow();
		sync3D();
	}

	/**
	 * Apply the edge-label mode (off / hover / always).
	 */
	function applyEdgeLabels( mode ) {
		if ( ! cy ) {
			return;
		}
		mode = mode || visual.edge_labels || 'hover';
		cy.batch( function () {
			cy.edges().removeClass( 'edge-label-on' );
			cy.edges().forEach( function ( e ) {
				e.data( 'edgeLabel', mode === 'always' ? e.data( 'relation' ) : '' );
			} );
		} );
	}

	/**
	 * Repopulate the "type" filter dropdown from the types actually present.
	 */
	function populateTypeFilter() {
		var $select = $( '#nvoos-content-graph-type-filter' );
		if ( ! $select.length ) {
			return;
		}

		var labels = config.type_labels || {};
		var i18n = config.i18n || {};
		var allTypesLabel = i18n.all_types || 'All types';
		var previous = $select.val();

		var slugs = [];
		for ( var key in typesSeen ) {
			if ( Object.prototype.hasOwnProperty.call( typesSeen, key ) ) {
				slugs.push( key );
			}
		}

		slugs.sort( function ( a, b ) {
			var la = labels[ a ] || humanizeSlug( a );
			var lb = labels[ b ] || humanizeSlug( b );
			return la.localeCompare( lb );
		} );

		var html = '<option value="">' + $( '<div/>' ).text( allTypesLabel ).html() + '</option>';
		$.each( slugs, function ( _, slug ) {
			var label = labels[ slug ] || humanizeSlug( slug );
			html += '<option value="' + $( '<div/>' ).text( slug ).html() + '">' +
				$( '<div/>' ).text( label ).html() + '</option>';
		} );

		$select.html( html );

		if ( previous && typesSeen[ previous ] ) {
			$select.val( previous );
		}
	}

	/**
	 * Load nodes and edges from the REST API, then initialise Cytoscape.
	 */
	function loadGraph() {
		var $container = $( '#nvoos-content-graph-explorer' );
		if ( ! $container.length || ! theme ) {
			return;
		}

		// A rebuild replaces the Cytoscape instance: tear the 3D lens down first.
		if ( scene3d || scene3dLost || dim3dOn ) {
			exit3D( true );
		}

		$container.html(
			'<div class="nvoos-cg-loading" role="status">' +
			'<div class="nvoos-cg-loading-bar"></div>' +
			'<div class="nvoos-cg-loading-bar"></div>' +
			'<div class="nvoos-cg-loading-bar"></div>' +
			'<p class="nvoos-cg-loading-text">' + ( ( config.i18n && config.i18n.loading ) || 'Loading graph…' ) + '</p>' +
			'</div>'
		);

		$.ajax( {
			url:     config.rest_url + '/nodes',
			method:  'GET',
			headers: { 'X-WP-Nonce': config.nonce },
			data:    { per_page: config.max_nodes || 300 }
		} ).done( function ( nodes ) {
			var nodeIds = {};
			var elements = [];

			typesSeen = {};
			maxDegree = 1;

			$.each( nodes, function ( _, n ) {
				nodeIds[ n.node_id ] = true;
				if ( n.type ) {
					typesSeen[ n.type ] = true;
				}
				var degree = parseInt( n.degree, 10 ) || 1;
				if ( degree > maxDegree ) {
					maxDegree = degree;
				}
				if ( n.community_id ) {
					communitiesSeen[ n.community_id ] = true;
				}

				var props = {};
				if ( n.properties ) {
					if ( typeof n.properties === 'string' ) {
						try { props = JSON.parse( n.properties ); } catch ( e ) { props = {}; }
					} else if ( typeof n.properties === 'object' ) {
						props = n.properties;
					}
				}

				elements.push( {
					data: {
						id:           n.node_id,
						label:        n.label,
						type:         n.type,
						degree:       degree,
						community_id: n.community_id || '',
						url:          n.url || '',
						agent_id:     props.agent_id || '',
						wing:         props.wing || '',
						room:         props.room || ''
					}
				} );
			} );

			// Load edges so relationship styling works up front.
			edgeCountRendered = 0;
			communitiesSeen = {};
			$.ajax( {
				url:     config.rest_url + '/edges',
				method:  'GET',
				headers: { 'X-WP-Nonce': config.nonce },
				data:    { per_page: EDGE_BUDGET, page: 1 }
			} ).done( function ( edges ) {
				edgeCountTotal = edges.length;
				$.each( edges, function ( _, e ) {
					if ( edgeCountRendered >= EDGE_BUDGET ) {
						return;
					}
					if ( ! nodeIds[ e.source_node_id ] || ! nodeIds[ e.target_node_id ] ) {
						return; // Never create orphan endpoints.
					}
					elements.push( {
						data: {
							id:         'e_' + e.id,
							source:     e.source_node_id,
							target:     e.target_node_id,
							relation:   e.relation || 'related_to',
							confidence: parseFloat( e.confidence ) || 1
						}
					} );
					edgeCountRendered++;
				} );
				populateTypeFilter();
				initCytoscape( $container, elements );
			} ).fail( function () {
				populateTypeFilter();
				initCytoscape( $container, elements );
			} );
		} ).fail( function () {
			$container.html( '<p style="padding:20px;color:#c00;">' + ( ( config.i18n && config.i18n.load_error ) || 'Failed to load graph data. Ensure the graph has been built.' ) + '</p>' );
		} );
	}

	/**
	 * Initialise the Cytoscape instance with theme-engine styling.
	 */
	function initCytoscape( $container, elements ) {
		$container.html( '' );

		if ( typeof window.cytoscape === 'undefined' ) {
			$container.html( '<p style="padding:20px;color:#c00;">' + ( ( config.i18n && config.i18n.cy_missing ) || 'Cytoscape.js did not load. Check your network connection.' ) + '</p>' );
			return;
		}

		tokens = theme.tokens( visual );

		// Entrance fade (skipped under reduced motion).
		if ( theme.motionAllowed( visual ) ) {
			$container.addClass( 'nvoos-cg-pending' );
		}

		// Resolve colors/icons/shapes/sizes up front (one pass, batched).
		$.each( elements, function ( _, el ) {
			var d = el.data;
			d.color = theme.nodeColor( visual, d, maxDegree );
			d.icon = visual.show_icons ? theme.iconDataUri( visual, d.type, d.color, tokens ) : '';
			d.shape = ( visual.node_shapes && visual.shape_map && visual.shape_map[ d.type ] ) || 'ellipse';
			d.size = theme.nodeSize( d.degree, maxDegree, visual );
			if ( d.source ) {
				d.edgeColor = theme.edgeFamilyColor( d.relation, tokens, visual );
			}
		} );

		cy = window.cytoscape( {
			container: $container[ 0 ],
			elements:  elements,
			style:     theme.buildStylesheet( visual, { cy: null } ), // placeholder, restyled below.
			// Perf knobs for large graphs (texture-on-viewport rendering,
			// 1:1 pixel ratio, edge culling outside the viewport). Motion
			// blur makes frame transitions read smoother on interaction.
			pixelRatio: 1,
			textureOnViewport: true,
			hideEdgesOnViewport: true,
			motionBlur: true,
			layout:    theme.layoutPresets( visual )[ 'fcose-balanced' ].options
		} );

		cy.style( theme.buildStylesheet( visual, { cy: cy } ) );
		scheduleLabelLod = theme.bindLabelLod( cy, visual );

		// Tag the Cytoscape stage div (the script's own render container) so 3D
		// mode can hide it without touching the legend, minimap or HUD.
		$container.children( 'div' ).first().addClass( 'nvoos-cg-cy-stage' );

		applyEdgeStyle();
		applyEdgeLabels();

		theme.applyChrome( $container[ 0 ], visual );

		// Reveal after the first paint so the entrance fade runs while the
		// layout settles (motion-gated: pending is only ever added above).
		if ( $container.hasClass( 'nvoos-cg-pending' ) ) {
			if ( window.requestAnimationFrame ) {
				window.requestAnimationFrame( function () {
					$container.removeClass( 'nvoos-cg-pending' ).addClass( 'nvoos-cg-revealed' );
				} );
			} else {
				$container.removeClass( 'nvoos-cg-pending' ).addClass( 'nvoos-cg-revealed' );
			}
		}

		$container.find( '#nvoos-content-graph-legend' ).length === 0 && $container.prepend(
			'<div id="nvoos-content-graph-legend" class="nvoos-cg-legend" hidden></div>' +
			'<div id="nvoos-content-graph-minimap" class="nvoos-cg-minimap" hidden><canvas id="nvoos-content-graph-minimap-canvas" width="160" height="100"></canvas></div>'
		);

		renderLegend();
		initMinimap();
		bindCytoscapeEvents();
		startEdgeFlow();
		restoreView();
		if ( threeDEnabled() ) {
			ensure3DHud();
		}
		renderNodeList();
		markNodeListSelection();
	}

	/**
	 * Bind Cytoscape interaction events.
	 */
	function bindCytoscapeEvents() {
		if ( ! cy ) {
			return;
		}

		// Click background: clear selection and filters.
		cy.on( 'tap', function ( e ) {
			if ( e.target === cy ) {
				cy.elements().removeClass( 'faded highlighted hover-dimmed hover-focus hover-strong' );
				clearDepthFocus();
				cy.edges().removeClass( 'edge-label-on' );
				detailRequestSeq++;
				$( '#nvoos-content-graph-sidebar' ).hide();
				scheduleLabelLod();
				sync3D( true );
				markNodeListSelection();
			}
		} );

		// Click node: show info and highlight connections.
		cy.on( 'tap', 'node', function ( e ) {
			hideTooltip();
			applyDepthFocus( e.target );
			loadNodeDetails( e.target.id() );
			scheduleLabelLod();
			sync3D( true );
			markNodeListSelection();
		} );

		// Hover focus (Bloom-style): spotlight the node's closed
		// neighborhood and follow the cursor with a quick-info tooltip.
		if ( visual.hover_focus !== false ) {
			cy.on( 'mouseover', 'node', function ( e ) {
				hoverNode = e.target;
				applyHoverFocus( e.target );
				showTooltip( e.target, e );
			} );
			cy.on( 'mousemove', 'node', function ( e ) {
				positionTooltip( e );
			} );
			cy.on( 'mouseout', 'node', function () {
				if ( hoverNode ) {
					hoverNode = null;
					clearHoverFocus();
				}
			} );
		}

		// Hover/tap edge: reveal relation label (hover mode).
		if ( ( visual.edge_labels || 'hover' ) === 'hover' ) {
			cy.on( 'mouseover', 'edge', function ( e ) { e.target.addClass( 'edge-label-on' ); } );
			cy.on( 'mouseout', 'edge', function ( e ) { e.target.removeClass( 'edge-label-on' ); } );
		}

		cy.on( 'zoom pan', function () {
			if ( is3DActive() ) {
				return; // The 3D camera reports through its own zoom callback.
			}
			$( '#nvoos-content-graph-zoom-badge' ).text( Math.round( cy.zoom() * 100 ) + '%' );
			hideTooltip();
			markMinimapDirty();
			updateClusterLoD();
			scheduleLabelLod();
			scheduleViewSave();
		} );

		cy.on( 'render', markMinimapDirty );

		cy.on( 'layoutstop', function () {
			markMinimapDirty();
			// Only restore once (first layout).
			restorePendingView();
			scheduleLabelLod();
			sync3D();
		} );
	}

	/**
	 * Load a node's details and neighbors, show sidebar, highlight connections.
	 */
	function loadNodeDetails( nodeId ) {
		var seq = ++detailRequestSeq;
		$.ajax( {
			url:     config.rest_url + '/nodes/' + encodeURIComponent( nodeId ),
			method:  'GET',
			headers: { 'X-WP-Nonce': config.nonce }
		} ).done( function ( data ) {
			if ( seq !== detailRequestSeq ) {
				return; // A newer selection or a cleared sidebar superseded this response.
			}
			var n    = data.node;
			var nbrs = data.neighbors || [];
			var $sb  = $( '#nvoos-content-graph-sidebar' );

			// Add neighbor nodes/edges if not already present.
			$.each( nbrs, function ( _, nbr ) {
				if ( cy.$( '#' + nbr.node_id ).length === 0 ) {
					cy.add( {
						data: {
							id:     nbr.node_id,
							label:  nbr.label,
							type:   nbr.type,
							degree: 1,
							color:  theme.nodeColor( visual, { type: nbr.type, degree: 1 }, maxDegree ),
							icon:   visual.show_icons ? theme.iconDataUri( visual, nbr.type, null, tokens ) : '',
							shape:  ( visual.node_shapes && visual.shape_map && visual.shape_map[ nbr.type ] ) || 'ellipse',
							size:   theme.nodeSize( 1, maxDegree, visual ),
							url:    ''
						}
					} );
					if ( nbr.type ) {
						typesSeen[ nbr.type ] = true;
					}
				}
				var edgeId = 'e_' + nodeId + '_' + nbr.node_id + '_' + nbr.relation;
				if ( cy.$( '#' + edgeId ).length === 0 ) {
					cy.add( {
						data: {
							id:         edgeId,
							source:     nodeId,
							target:     nbr.node_id,
							relation:   nbr.relation,
							confidence: 1,
							edgeColor:  theme.edgeFamilyColor( nbr.relation, tokens, visual )
						}
					} );
				}
			} );

			applyEdgeStyle();
			applyEdgeLabels();

			// Fade all except this node and its neighborhood.
			cy.elements().addClass( 'faded' ).removeClass( 'highlighted' );
			var neighborhood = cy.$( '#' + nodeId ).closedNeighborhood();
			neighborhood.removeClass( 'faded' ).addClass( 'highlighted' );
			if ( ( visual.edge_labels || 'hover' ) === 'hover' ) {
				cy.$( '#' + nodeId ).connectedEdges().addClass( 'edge-label-on' );
			}

			var i18n = config.i18n || {};
			var safeUrl = ( n.url && /^https?:\/\//i.test( String( n.url ) ) ) ? String( n.url ) : '';
			var urlHtml = safeUrl ? '<p><a href="' + $( '<span>' ).text( safeUrl ).html() + '" target="_blank" rel="noopener noreferrer">' + ( i18n.view_post || 'View post ↗' ) + '</a></p>' : '';
			var nbrHtml = '';
			$.each( nbrs.slice( 0, 10 ), function ( _, nbr ) {
				nbrHtml += '<li><strong>' + $( '<span>' ).text( nbr.label ).html() + '</strong> <em>' + $( '<span>' ).text( nbr.relation ).html() + '</em></li>';
			} );

			var centreTpl = ( dim3d.i18n && dim3d.i18n.centre_on ) || 'Centre on “%s”';
			var centreLabel = centreTpl.replace( '%s', String( n.label || nodeId ) );
			var centreHtml = '<p class="nvoos-cg-sidebar-actions"><button type="button" class="button nvoos-cg-centre-btn" data-node-id="' + escapeHtml( nodeId ) + '">' + escapeHtml( centreLabel ) + '</button></p>';

			$sb.html(
				'<h3>' + $( '<span>' ).text( n.label ).html() + '</h3>' +
				'<p><em>' + $( '<span>' ).text( n.type ).html() + '</em> &bull; ' + parseInt( n.degree, 10 ) + ' ' + ( i18n.connections || 'connections' ) + '</p>' +
				( n.community_id ? '<p>' + ( i18n.community || 'Community' ) + ': <code>' + $( '<span>' ).text( n.community_id ).html() + '</code></p>' : '' ) +
				centreHtml +
				urlHtml +
				( nbrHtml ? '<h4>' + ( i18n.neighbors || 'Neighbors' ) + '</h4><ul>' + nbrHtml + '</ul>' : '' )
			).show();

			// Neighbours may have been added to the model: refresh the list + 3D.
			renderNodeList();
			markNodeListSelection();
			sync3D();
		} );
	}

	// -------------------------------------------------------------------------
	// Hover focus + tooltip + camera (motion-gated via theme.motionAllowed)
	// -------------------------------------------------------------------------

	/**
	 * Escape a value for safe innerHTML use.
	 */
	function escapeHtml( value ) {
		return $( '<div/>' ).text( value || '' ).html();
	}

	/**
	 * Get (or lazily create) the single shared tooltip element.
	 */
	function tooltipElement() {
		if ( ! tooltipEl ) {
			containerEl = document.getElementById( 'nvoos-content-graph-explorer' );
			if ( ! containerEl ) {
				return null;
			}
			tooltipEl = document.createElement( 'div' );
			tooltipEl.id = 'nvoos-content-graph-tooltip';
			tooltipEl.className = 'nvoos-cg-tooltip';
			tooltipEl.setAttribute( 'role', 'status' );
			tooltipEl.hidden = true;
			containerEl.appendChild( tooltipEl );
		}
		return tooltipEl;
	}

	/**
	 * Position the tooltip at the event's rendered (viewport) position.
	 */
	function positionTooltip( e ) {
		if ( ! tooltipEl || ! e || ! e.renderedPosition ) {
			return;
		}
		tooltipEl.style.left = Math.round( e.renderedPosition.x ) + 'px';
		tooltipEl.style.top  = Math.round( e.renderedPosition.y ) + 'px';
	}

	/**
	 * Shared quick-info tooltip markup for a node-like data object.
	 */
	function tooltipHtml( data ) {
		var i18n = config.i18n || {};
		var type = ( config.type_labels && config.type_labels[ data.type ] ) || humanizeSlug( data.type );
		var html = '<strong>' + escapeHtml( data.label || data.id ) + '</strong>' +
			'<span class="nvoos-cg-tooltip-meta">' + escapeHtml( type ) +
			' &bull; ' + ( parseInt( data.degree, 10 ) || 0 ) + ' ' + escapeHtml( i18n.connections || 'connections' ) + '</span>';
		if ( data.community ) {
			html += '<span class="nvoos-cg-tooltip-meta">' + escapeHtml( i18n.community || 'Community' ) +
				': ' + escapeHtml( data.community ) + '</span>';
		}
		return html;
	}

	/**
	 * Show the quick-info tooltip for a node.
	 */
	function showTooltip( node, e ) {
		var el = tooltipElement();
		if ( ! el ) {
			return;
		}
		var d = node.data();
		el.innerHTML = tooltipHtml( {
			label: d.label || d.id,
			type: d.type,
			degree: d.degree,
			community: d.community_id
		} );
		positionTooltip( e );
		el.hidden = false;
	}

	/**
	 * Show the tooltip from the 3D lens (controller node data + pointer offset).
	 */
	function show3DTooltip( data, pointer ) {
		var el = tooltipElement();
		if ( ! el ) {
			return;
		}
		el.innerHTML = tooltipHtml( {
			label: data.label,
			type: data.type,
			degree: data.degree,
			community: data.community
		} );
		el.style.left = Math.round( pointer.x ) + 'px';
		el.style.top = Math.round( pointer.y ) + 'px';
		el.hidden = false;
	}

	/**
	 * Hide the tooltip.
	 */
	function hideTooltip() {
		if ( tooltipEl ) {
			tooltipEl.hidden = true;
		}
	}

	/**
	 * Spotlight a node: dim everything outside its closed neighborhood,
	 * brighten its incident edges, and give it a focus ring.
	 */
	function applyHoverFocus( node ) {
		if ( ! cy ) {
			return;
		}
		cy.batch( function () {
			cy.elements().addClass( 'hover-dimmed' ).removeClass( 'hover-focus hover-strong' );
			node.closedNeighborhood().removeClass( 'hover-dimmed' );
			node.connectedEdges().addClass( 'hover-strong' );
			node.addClass( 'hover-focus' );
		} );
		if ( ! containerEl ) {
			containerEl = document.getElementById( 'nvoos-content-graph-explorer' );
		}
		if ( containerEl ) {
			containerEl.classList.add( 'nvoos-cg-node-hover' );
		}
	}

	/**
	 * Undo the hover spotlight.
	 */
	function clearHoverFocus() {
		hideTooltip();
		if ( cy ) {
			cy.batch( function () {
				cy.elements().removeClass( 'hover-dimmed hover-focus hover-strong' );
			} );
		}
		if ( ! containerEl ) {
			containerEl = document.getElementById( 'nvoos-content-graph-explorer' );
		}
		if ( containerEl ) {
			containerEl.classList.remove( 'nvoos-cg-node-hover' );
		}
	}

	/**
	 * Centre the 2D camera on a node (centre + zoom) — the same focal move the
	 * 3D lens uses, with the 2D camera glide. Fixes the old focusNode() pan bug
	 * (Proposal 237 G2): the viewport centres on the element, not on a model point.
	 */
	function animateCentre( node ) {
		if ( ! cy || ! node || ! node.length ) {
			return;
		}
		var targetZoom = Math.max( cy.zoom(), 1.4 );
		if ( theme.motionAllowed( visual ) ) {
			cy.stop();
			cy.animate(
				{ center: { eles: node }, zoom: targetZoom },
				{ duration: 280, easing: 'ease-out-cubic' }
			);
		} else {
			cy.zoom( targetZoom );
			cy.center( node );
		}
	}

	/**
	 * Select a node in the Cytoscape model (source of truth for both renderers).
	 */
	function selectCyNode( id ) {
		if ( ! cy || ! id ) {
			return null;
		}
		var node = cy.$( '#' + id );
		if ( ! node.length ) {
			return null;
		}
		cy.elements().unselect();
		node.select();
		return node;
	}

	/**
	 * Select a node, glide the camera onto it (or re-aim the 3D orbit target),
	 * and open its details.
	 */
	function focusNode( node, openDetails ) {
		if ( ! node ) {
			return;
		}
		var id = node.id ? node.id() : String( node );
		if ( is3DActive() ) {
			var selected = selectCyNode( id );
			if ( ! selected ) {
				return;
			}
			applyDepthFocus( selected );
			if ( scene3d ) {
				scene3d.recentreOn( id, theme.motionAllowed( visual ) );
			}
			if ( openDetails !== false ) {
				loadNodeDetails( id );
			}
			markNodeListSelection();
			sync3D( true );
			return;
		}
		if ( ! cy ) {
			return;
		}
		cy.elements().removeClass( 'faded highlighted' );
		node.select();
		animateCentre( node );
		if ( openDetails !== false ) {
			loadNodeDetails( node.id() );
		}
		markNodeListSelection();
	}

	/**
	 * Highlight nodes whose label matches the query, dim the rest, and
	 * update the match-count badge.
	 */
	function applySearch( query ) {
		if ( ! cy ) {
			return;
		}
		var q = ( query || '' ).toLowerCase().trim();
		var $badge = $( '#nvoos-content-graph-search-count' );

		searchMatches = null;
		cy.elements().removeClass( 'faded highlighted' );
		if ( ! q ) {
			if ( $badge.length ) {
				$badge.attr( 'hidden', true ).text( '' );
			}
			scheduleLabelLod();
			sync3D();
			return;
		}

		searchMatches = cy.nodes().filter( function ( n ) {
			return ( n.data( 'label' ) || '' ).toLowerCase().indexOf( q ) !== -1;
		} );
		cy.elements().addClass( 'faded' );
		searchMatches.removeClass( 'faded' ).addClass( 'highlighted' );
		scheduleLabelLod();
		sync3D();

		if ( $badge.length ) {
			var i18n = config.i18n || {};
			$badge.text( searchMatches.length + ' ' + ( i18n.matches || 'matches' ) ).removeAttr( 'hidden' );
		}
	}

	/**
	 * Whether the current edge style supports the directional dash flow.
	 */
	function edgeFlowApplicable() {
		var mode = visual.edge_style || 'plain';
		if ( mode === 'auto' ) {
			mode = edgeCountRendered > DENSITY_AT ? 'density' : 'plain';
		}
		return mode === 'arrows' || mode === 'tapered';
	}

	/**
	 * Start the marching-dash flow on directional edges (opt-in, capped).
	 */
	function startEdgeFlow() {
		stopEdgeFlow();
		if ( ! cy || visual.edge_flow !== true || ! theme.motionAllowed( visual ) || ! edgeFlowApplicable() ) {
			return;
		}
		if ( edgeCountRendered > EDGE_FLOW_MAX ) {
			return; // Dense graphs: skip the continuous redraw.
		}
		cy.edges().addClass( 'edge-flow' );
		edgeFlowOn = true;
		edgeFlowOffset = 0;
		if ( window.requestAnimationFrame ) {
			edgeFlowRaf = window.requestAnimationFrame( edgeFlowTick );
		}
	}

	/**
	 * One frame of the dash march: advance the offset, wrap at one period.
	 */
	function edgeFlowTick() {
		if ( ! edgeFlowOn || ! cy ) {
			return;
		}
		edgeFlowOffset -= 1.2;
		if ( edgeFlowOffset <= -EDGE_FLOW_PERIOD ) {
			edgeFlowOffset = 0;
		}
		cy.edges( '.edge-flow' ).style( 'lineDashOffset', edgeFlowOffset );
		if ( window.requestAnimationFrame ) {
			edgeFlowRaf = window.requestAnimationFrame( edgeFlowTick );
		}
	}

	/**
	 * Stop the dash flow and restore static edges.
	 */
	function stopEdgeFlow() {
		edgeFlowOn = false;
		if ( edgeFlowRaf && window.cancelAnimationFrame ) {
			window.cancelAnimationFrame( edgeFlowRaf );
		}
		edgeFlowRaf = null;
		if ( cy ) {
			cy.edges( '.edge-flow' ).removeClass( 'edge-flow' ).style( 'lineDashOffset', 0 );
		}
	}

	// Pause the dash loop when the tab is hidden; resume on return.
	$( document ).on( 'visibilitychange', function () {
		if ( document.hidden ) {
			stopEdgeFlow();
			if ( is3DActive() ) {
				scene3d.pause();
			}
		} else {
			startEdgeFlow();
			if ( is3DActive() ) {
				scene3d.resume();
			}
		}
	} );

	// -------------------------------------------------------------------------
	// Legend + minimap
	// -------------------------------------------------------------------------

	/**
	 * Legend row keyboard activation.
	 */
	$( document ).on( 'click keydown', '.nvoos-cg-legend-row', function ( e ) {
		if ( e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ' ) {
			return;
		}
		if ( ! cy ) {
			return;
		}
		var type = $( this ).data( 'filter-type' );
		var cid = $( this ).data( 'filter-community' );
		cy.elements().addClass( 'faded' ).removeClass( 'highlighted' );
		if ( type ) {
			cy.nodes().filter( function ( n ) { return n.data( 'type' ) === type; } ).removeClass( 'faded' ).addClass( 'highlighted' );
		} else if ( cid ) {
			cy.nodes().filter( function ( n ) { return n.data( 'community_id' ) === cid; } ).removeClass( 'faded' ).addClass( 'highlighted' );
		}
		sync3D();
	} );

	function markMinimapDirty() {
		if ( minimapDirty ) {
			return;
		}
		minimapDirty = true;
		if ( window.requestAnimationFrame ) {
			window.requestAnimationFrame( function () {
				minimapDirty = false;
				drawMinimap();
			} );
		}
	}

	/**
	 * Initialise the minimap (hidden on small viewports).
	 */
	function initMinimap() {
		var $map = $( '#nvoos-content-graph-minimap' );
		if ( ! $map.length || ! cy ) {
			return;
		}
		if ( window.innerWidth < 768 || cy.nodes().length > 2000 ) {
			return;
		}
		$map.removeAttr( 'hidden' );
		drawMinimap();

		// Click / drag to pan the main view.
		var canvas = document.getElementById( 'nvoos-content-graph-minimap-canvas' );
		var dragging = false;
		var last = { x: 0, y: 0 };

		function toModel( evt ) {
			var rect = canvas.getBoundingClientRect();
			var fx = ( evt.clientX - rect.left ) / rect.width;
			var fy = ( evt.clientY - rect.top ) / rect.height;
			var extent = cy.extent();
			return {
				x: extent.x1 + fx * extent.w,
				y: extent.y1 + fy * extent.h
			};
		}

		canvas.addEventListener( 'pointerdown', function ( e ) {
			dragging = true;
			last = toModel( e );
			canvas.setPointerCapture( e.pointerId );
		} );
		canvas.addEventListener( 'pointermove', function ( e ) {
			if ( ! dragging ) {
				return;
			}
			var p = toModel( e );
			cy.panBy( { x: last.x - p.x, y: last.y - p.y } );
			last = p;
		} );
		canvas.addEventListener( 'pointerup', function () {
			dragging = false;
		} );
	}

	/**
	 * Draw the minimap: downscaled node positions + viewport rectangle.
	 */
	function drawMinimap() {
		var canvas = document.getElementById( 'nvoos-content-graph-minimap-canvas' );
		if ( ! canvas || ! cy ) {
			return;
		}
		var ctx = canvas.getContext( '2d' );
		var w = canvas.width;
		var h = canvas.height;
		var extent = cy.extent();

		ctx.clearRect( 0, 0, w, h );
		ctx.fillStyle = 'rgba(255,255,255,0.04)';
		ctx.fillRect( 0, 0, w, h );

		var nodes = cy.nodes();
		ctx.fillStyle = tokens.muted || '#8b8fa3';
		for ( var i = 0; i < nodes.length; i++ ) {
			var p = nodes[ i ].position();
			var x = ( p.x - extent.x1 ) / extent.w * w;
			var y = ( p.y - extent.y1 ) / extent.h * h;
			ctx.fillRect( x - 1, y - 1, 2.5, 2.5 );
		}

		// Viewport rectangle.
		var vp = cy.extent(); // model-space viewport
		var rect = {
			x: ( vp.x1 - extent.x1 ) / extent.w * w,
			y: ( vp.y1 - extent.y1 ) / extent.h * h,
			w: vp.w / extent.w * w,
			h: vp.h / extent.h * h
		};
		ctx.strokeStyle = tokens.accent || '#7c9ff2';
		ctx.lineWidth = 1.5;
		ctx.strokeRect( rect.x, rect.y, Math.max( 2, rect.w ), Math.max( 2, rect.h ) );
	}

	// -------------------------------------------------------------------------
	// Toolbar controls
	// -------------------------------------------------------------------------

	$( document ).on( 'click', '#nvoos-content-graph-fit-btn', function () {
		if ( is3DActive() ) {
			scene3d.fit( theme.motionAllowed( visual ) );
			return;
		}
		if ( ! cy ) {
			return;
		}
		if ( theme.motionAllowed( visual ) ) {
			cy.stop();
			cy.animate( {
				fit:      { eles: cy.elements(), padding: 30 },
				duration: 320,
				easing:   'ease-out-cubic'
			} );
		} else {
			cy.fit( undefined, 30 );
		}
	} );

	$( document ).on( 'click', '#nvoos-content-graph-zoom-in-btn', function () {
		if ( is3DActive() ) {
			scene3d.zoomBy( 1.25 );
			return;
		}
		if ( cy ) {
			cy.zoom( { level: cy.zoom() * 1.25, renderedPosition: { x: cy.width() / 2, y: cy.height() / 2 } } );
		}
	} );

	$( document ).on( 'click', '#nvoos-content-graph-zoom-out-btn', function () {
		if ( is3DActive() ) {
			scene3d.zoomBy( 0.8 );
			return;
		}
		if ( cy ) {
			cy.zoom( { level: cy.zoom() * 0.8, renderedPosition: { x: cy.width() / 2, y: cy.height() / 2 } } );
		}
	} );

	$( document ).on( 'click', '#nvoos-content-graph-fullscreen-btn', function () {
		var wrap = document.querySelector( '.nvoos-content-graph-explorer-wrap' );
		if ( ! wrap ) {
			return;
		}
		if ( document.fullscreenElement ) {
			document.exitFullscreen();
		} else if ( wrap.requestFullscreen ) {
			wrap.requestFullscreen();
		}
	} );

	$( document ).on( 'fullscreenchange', function () {
		if ( is3DActive() ) {
			scene3d.resize( true );
			return;
		}
		if ( cy ) {
			cy.resize();
			cy.fit( undefined, 20 );
		}
	} );

	// Layout preset selector. In 3D the selector lists the two 3D layouts;
	// in 2D it lists the Cytoscape presets plus the 3D layouts (choosing one
	// enters the 3D lens with that layout — no silent no-op).
	$( document ).on( 'change', '#nvoos-content-graph-layout-select', function () {
		var value = $( this ).val();
		if ( value === '3d-force' || value === '3d-layers' ) {
			layout3d = value;
			if ( is3DActive() ) {
				sync3D( true );
				return;
			}
			if ( threeDEnabled() ) {
				enter3D();
			}
			return;
		}
		if ( ! cy ) {
			return;
		}
		cy2dLayout = value;
		var preset = theme.layoutPresets( visual )[ value ];
		if ( preset ) {
			cy.layout( preset.options ).run();
		}
	} );

	// Color-by selector — live preview (persist via Appearance settings).
	$( document ).on( 'change', '#nvoos-content-graph-color-by', function () {
		visual.color_by = $( this ).val();
		restyleNodes();
	} );

	// Edge style selector — live preview.
	$( document ).on( 'change', '#nvoos-content-graph-edge-style', function () {
		visual.edge_style = $( this ).val();
		applyEdgeStyle();
	} );

	$( document ).on( 'click', '#nvoos-content-graph-export-png-btn', function () {
		if ( ! cy ) {
			return;
		}
		var bg = $( '#nvoos-content-graph-export-bg' ).val();
		var scale = parseInt( $( '#nvoos-content-graph-export-scale' ).val(), 10 ) || 2;
		var bgColor;
		if ( bg === 'transparent' ) {
			bgColor = 'transparent';
		} else if ( bg === 'white' ) {
			bgColor = '#ffffff';
		} else {
			bgColor = tokens.canvas || '#0f0f1a';
		}
		var png = cy.png( { output: 'blob', bg: bgColor, full: true, scale: scale } );
		var a = document.createElement( 'a' );
		a.href = URL.createObjectURL( png );
		a.download = 'knowledge-graph.png';
		a.click();
	} );

	$( document ).on( 'input', '#nvoos-content-graph-search', function () {
		if ( ! cy ) {
			return;
		}
		var q = $( this ).val();
		if ( searchTimer ) {
			clearTimeout( searchTimer );
		}
		searchTimer = setTimeout( function () {
			applySearch( q );
		}, 150 );
	} );

	// Enter focuses the first search match with an animated camera glide.
	$( document ).on( 'keydown', '#nvoos-content-graph-search', function ( e ) {
		if ( e.key !== 'Enter' || ! cy ) {
			return;
		}
		e.preventDefault();
		if ( searchMatches && searchMatches.length ) {
			focusNode( searchMatches[ 0 ] );
		}
	} );

	$( document ).on( 'change', '#nvoos-content-graph-type-filter', function () {
		if ( ! cy ) {
			return;
		}
		var type = $( this ).val();
		if ( ! type ) {
			cy.elements().removeClass( 'faded highlighted' );
			return;
		}
		cy.elements().addClass( 'faded' );
		cy.nodes().filter( function ( n ) {
			return n.data( 'type' ) === type;
		} ).removeClass( 'faded' ).addClass( 'highlighted' );
	} );

	// -------------------------------------------------------------------------
	// Lens (present) mode + depth-field focus.
	// -------------------------------------------------------------------------

	var lensActive = false;

	/**
	 * Whether Lens mode is available for this visual config.
	 */
	function lensEnabled() {
		return visual.lens_enabled !== false;
	}

	/**
	 * Resize the Cytoscape viewport after a layout change (lens enter/exit).
	 * Debounced so a fast toggle doesn't thrash the renderer.
	 */
	function settleViewport( delay ) {
		if ( ! cy ) {
			return;
		}
		if ( settleViewport._t ) {
			clearTimeout( settleViewport._t );
		}
		settleViewport._t = setTimeout( function () {
			if ( is3DActive() ) {
				scene3d.resize( true );
				return;
			}
			if ( ! cy ) {
				return;
			}
			cy.resize();
			cy.fit( undefined, 24 );
			markMinimapDirty();
		}, typeof delay === 'number' ? delay : 80 );
	}

	/**
	 * Toggle Lens mode: hide the admin chrome and let the graph fill the
	 * viewport. Keeps the floating pill reachable; focus returns to the
	 * toolbar toggle on exit.
	 */
	function setLensMode( on ) {
		if ( ! lensEnabled() ) {
			return;
		}
		on = !! on;
		if ( lensActive === on ) {
			return;
		}
		lensActive = on;
		document.body.classList.toggle( 'nvoos-cg-lens-active', on );
		$( '#nvoos-content-graph-lens-pill' ).prop( 'hidden', ! on );
		$( '#nvoos-content-graph-lens-btn' ).attr( 'aria-expanded', on ? 'true' : 'false' );
		settleViewport( on ? 60 : 120 );
		if ( ! on ) {
			try {
				$( '#nvoos-content-graph-lens-btn' ).trigger( 'focus' );
			} catch ( err ) {
				/* noop */
			}
		}
	}

	function toggleLensMode() {
		setLensMode( ! lensActive );
	}

	$( document ).on( 'click', '#nvoos-content-graph-lens-btn', function () {
		toggleLensMode();
	} );

	$( document ).on( 'click', '#nvoos-content-graph-lens-pill [data-lens-action]', function ( e ) {
		e.preventDefault();
		var action = $( this ).data( 'lens-action' );
		if ( action === 'exit' ) {
			setLensMode( false );
			return;
		}
		if ( action === 'fit' ) {
			if ( is3DActive() ) {
				scene3d.fit( theme.motionAllowed( visual ) );
				return;
			}
			if ( cy ) {
				cy.fit( undefined, 24 );
				markMinimapDirty();
			}
		}
	} );

	/**
	 * Depth-field focus: on a selected node, dim everything outside its
	 * ego-neighborhood into a faint starfield while keeping the neighborhood
	 * (and the focused node's ring) bright. Disabled under reduced motion or
	 * for very small graphs (everything is foreground when <= 30 nodes).
	 */
	function applyDepthFocus( node ) {
		if ( ! cy || ! node || ! node.length ) {
			return;
		}
		if ( visual.depth_focus === false || cy.nodes().length <= 30 ) {
			sync3D();
			return;
		}
		var near = node.closedNeighborhood();
		cy.batch( function () {
			cy.elements().addClass( 'cg-dim' ).removeClass( 'cg-near cg-focus' );
			near.removeClass( 'cg-dim' ).addClass( 'cg-near' );
			node.addClass( 'cg-focus' );
		} );
		sync3D();
	}

	function clearDepthFocus() {
		if ( ! cy ) {
			return;
		}
		cy.batch( function () {
			cy.elements().removeClass( 'cg-dim cg-near cg-focus' );
		} );
		sync3D();
	}

	// -------------------------------------------------------------------------
	// View presets (perspectives): one named bundle switches layout + encoding
	// + edge style + legend + label zoom together.
	// -------------------------------------------------------------------------

	var viewOrder = [];

	/**
	 * Populate the view selector from the config-provided views.
	 */
	function populateViewSelect() {
		var $select = $( '#nvoos-content-graph-view-select' );
		if ( ! $select.length || ! theme ) {
			return;
		}
		var views = ( config.visual && config.visual.views ) || {};
		viewOrder = [];
		var html = '<option value="">' + ( ( config.i18n && config.i18n.view_placeholder ) || 'View: —' ) + '</option>';
		$.each( views, function ( slug, view ) {
			viewOrder.push( slug );
			var label = view.label || humanizeSlug( slug );
			html += '<option value="' + $( '<div/>' ).text( slug ).html() + '">' +
				$( '<div/>' ).text( label ).html() + '</option>';
		} );
		$select.html( html );
	}

	/**
	 * Apply a named view: set layout, color_by, edge style, label zoom and
	 * edge visibility to the bundle, then re-run the layout.
	 */
	function applyView( slug ) {
		if ( ! cy || ! slug ) {
			return;
		}
		var views = ( config.visual && config.visual.views ) || {};
		var view = views[ slug ];
		if ( ! view ) {
			return;
		}
		if ( view.color_by ) {
			visual.color_by = view.color_by;
			$( '#nvoos-content-graph-color-by' ).val( view.color_by );
			restyleNodes();
		}
		if ( view.edge_style ) {
			visual.edge_style = view.edge_style;
			$( '#nvoos-content-graph-edge-style' ).val( view.edge_style );
			applyEdgeStyle();
		}
		if ( typeof view.min_label_zoom === 'number' ) {
			visual.min_label_zoom = view.min_label_zoom;
		}
		if ( view.show_edges === false ) {
			cy.edges().style( 'display', 'none' );
		} else {
			cy.edges().style( 'display', 'element' );
		}
		$( '#nvoos-content-graph-view-select' ).val( slug );
		if ( view.layout ) {
			applyLayout( view.layout );
		}
		if ( is3DActive() ) {
			// View presets carry a sensible 3D layout (communities -> depth layers,
			// explore/density -> 3D force); fall back by slug for addon views.
			var nextLayout = view.layout3d || ( slug === 'communities' ? '3d-layers' : '3d-force' );
			if ( nextLayout === '3d-layers' || nextLayout === '3d-force' ) {
				layout3d = nextLayout;
			}
			syncLayoutOptionsForMode();
			sync3D( true );
		}
	}

	/**
	 * Cycle to the next view preset (V key / selector).
	 */
	function cycleView() {
		if ( ! viewOrder.length ) {
			return;
		}
		var $select = $( '#nvoos-content-graph-view-select' );
		var current = $select.val();
		var idx = viewOrder.indexOf( current );
		var next = viewOrder[ ( idx + 1 ) % viewOrder.length ];
		applyView( next );
	}

	function applyLayout( slug ) {
		if ( ! cy || ! theme ) {
			return;
		}
		var presets = theme.layoutPresets( visual );
		var preset = presets[ slug ] || presets[ 'fcose-balanced' ];
		if ( preset && cy.layout ) {
			var layout = cy.layout( preset.options );
			layout.run();
		}
		if ( slug && slug.indexOf( '3d-' ) !== 0 && presets[ slug ] ) {
			cy2dLayout = slug;
		}
		$( '#nvoos-content-graph-layout-select' ).val( slug );
		scheduleViewSave();
		sync3D();
	}

	$( document ).on( 'change', '#nvoos-content-graph-view-select', function () {
		applyView( $( this ).val() );
	} );

	// -------------------------------------------------------------------------
	// Sort / encoding basis chips: one tap re-bases color + (where supported)
	// layout. Basis ∈ type | community | degree.
	// -------------------------------------------------------------------------

	$( document ).on( 'click', '.nvoos-cg-basis-chip', function () {
		if ( ! cy ) {
			return;
		}
		var basis = $( this ).data( 'basis' );
		$('.nvoos-cg-basis-chip').attr( 'aria-pressed', 'false' );
		$( this ).attr( 'aria-pressed', 'true' );
		visual.color_by = basis;
		$( '#nvoos-content-graph-color-by' ).val( basis );
		restyleNodes();
		if ( is3DActive() ) {
			// Community basis pairs naturally with the depth-layers z bands.
			if ( basis === 'community' && layout3d !== '3d-layers' ) {
				layout3d = '3d-layers';
				syncLayoutOptionsForMode();
			}
			sync3D( true );
			return;
		}
		// Degree and community bases also re-run the layout where it helps.
		if ( basis === 'degree' || basis === 'community' ) {
			applyLayout( 'concentric' );
		}
	} );

	// -------------------------------------------------------------------------
	// Cluster level-of-detail: below the collapse threshold, dim member nodes
	// and label the community so the graph reads as clusters; above the expand
	// threshold show members again. Class toggles only (no per-node style).
	// -------------------------------------------------------------------------

	// -------------------------------------------------------------------------
	// Label level-of-detail: a throttled screen-space pass keeps only labels
	// that are in view and do not overlap (selected/highlighted/hubs win;
	// ordinary labels are budgeted per viewport area). Cytoscape does not
	// re-evaluate function label styles when the zoom changes, so the pass
	// toggles the cg-label-hidden class the label function reads instead.
	// initCytoscape() binds it to the instance; until then this is a no-op.
	// -------------------------------------------------------------------------

	var scheduleLabelLod = function () {};

	var clusterLoDActive = false;

	function updateClusterLoD() {
		if ( ! cy || ! visual.cluster_mode || visual.cluster_mode === 'off' ) {
			return;
		}
		var zoom = cy.zoom();
		var below = ( typeof visual.cluster_collapse_below === 'number' ) ? visual.cluster_collapse_below : 0.5;
		var above = ( typeof visual.cluster_expand_above === 'number' ) ? visual.cluster_expand_above : 0.8;

		if ( zoom < below && ! clusterLoDActive ) {
			clusterLoDActive = true;
			cy.batch( function () {
				cy.nodes().forEach( function ( n ) {
					if ( n.data( 'community_id' ) ) {
						n.addClass( 'cg-cluster-member' );
					}
				} );
			} );
		} else if ( zoom > above && clusterLoDActive ) {
			clusterLoDActive = false;
			cy.batch( function () {
				cy.nodes().removeClass( 'cg-cluster-member' );
			} );
		}
	}

	// -------------------------------------------------------------------------
	// Auto-pilot tour: focus each top-degree node in turn, sidebar follows.
	// Reduced-motion gated + off by default; cancels on any user input.
	// -------------------------------------------------------------------------

	var tourState = { active: false, timer: null, index: 0, nodes: [] };

	function tourAllowed() {
		// No auto-tour in the 3D lens (Proposal 238 §3.3).
		return visual.tour_enabled === true && theme && theme.motionAllowed( visual ) && ! is3DActive();
	}

	function tourStop() {
		if ( tourState.timer ) {
			clearInterval( tourState.timer );
		}
		tourState.active = false;
		tourState.timer = null;
		tourState.index = 0;
		var $btn = $( '#nvoos-content-graph-tour-btn' );
		$btn.attr( 'aria-pressed', 'false' );
		if ( cy ) {
			cy.nodes().removeClass( 'cg-tour' );
		}
	}

	function tourStep() {
		if ( ! cy || ! tourState.nodes.length ) {
			tourStop();
			return;
		}
		if ( tourState.index >= tourState.nodes.length ) {
			tourState.index = 0;
		}
		var node = cy.$( '#' + tourState.nodes[ tourState.index ] );
		tourState.index++;
		if ( node.length ) {
			cy.nodes().removeClass( 'cg-tour' );
			node.addClass( 'cg-tour' );
			try {
				cy.animate( { center: { eles: node }, zoom: Math.max( cy.zoom(), 0.9 ) }, { duration: 400 } );
			} catch ( err ) {
				cy.center( node );
			}
			loadNodeDetails( node.id() );
		}
	}

	function tourStart() {
		if ( ! tourAllowed() || ! cy ) {
			return;
		}
		if ( tourState.active ) {
			tourStop();
			return;
		}
		tourState.nodes = cy.nodes().sort( function ( a, b ) {
			return ( parseInt( b.data( 'degree' ), 10 ) || 0 ) - ( parseInt( a.data( 'degree' ), 10 ) || 0 );
		} ).slice( 0, 12 ).map( function ( n ) {
			return n.id();
		} );
		tourState.active = true;
		tourState.index = 0;
		$( '#nvoos-content-graph-tour-btn' ).attr( 'aria-pressed', 'true' );
		tourStep();
		tourState.timer = setInterval( tourStep, ( typeof visual.tour_interval_ms === 'number' ? visual.tour_interval_ms : 2500 ) );
	}

	$( document ).on( 'click', '#nvoos-content-graph-tour-btn', function () {
		tourStart();
	} );

	// Any user input (pointer or key) cancels the tour.
	$( document ).on( 'pointerdown keydown', function ( e ) {
		if ( tourState.active && ! $( e.target ).is( '#nvoos-content-graph-tour-btn' ) ) {
			tourStop();
		}
	} );

	// -------------------------------------------------------------------------
	// Keyboard navigation (arrow keys move focus, Enter opens details).
	// -------------------------------------------------------------------------

	$( document ).on( 'keydown', '#nvoos-content-graph-explorer', function ( e ) {
		if ( ! cy ) {
			return;
		}
		var focused = cy.nodes( ':selected' );
		var target = null;

		switch ( e.key ) {
			case 'ArrowUp':
			case 'ArrowDown':
			case 'ArrowLeft':
			case 'ArrowRight':
				e.preventDefault();
				if ( is3DActive() ) {
					// Screen-direction nearest node (the 3D twin of nearestNode).
					var fromId = focused.length ? focused.id() : null;
					var nextId = scene3d.nearest( fromId, e.key );
					if ( nextId ) {
						var nextNode = selectCyNode( nextId );
						if ( nextNode ) {
							applyDepthFocus( nextNode );
							loadNodeDetails( nextId );
							markNodeListSelection();
							sync3D( true );
						}
					}
					break;
				}
				target = nearestNode( focused, e.key );
				if ( target ) {
					focusNode( target );
				}
				break;
			case 'Enter':
			case ' ':
				if ( focused.length ) {
					e.preventDefault();
					focusNode( focused );
				}
				break;
			case 'Escape':
				if ( is3DActive() ) {
					if ( focused.length ) {
						cy.elements().unselect();
						cy.elements().removeClass( 'faded highlighted hover-dimmed hover-focus hover-strong' );
						clearDepthFocus();
						hideTooltip();
						detailRequestSeq++;
						$( '#nvoos-content-graph-sidebar' ).hide();
						markNodeListSelection();
						sync3D( true );
					} else {
						exit3D();
					}
					break;
				}
				if ( lensActive ) {
					setLensMode( false );
					break;
				}
				cy.elements().removeClass( 'faded highlighted hover-dimmed hover-focus hover-strong' );
				clearDepthFocus();
				cy.elements().unselect();
				hideTooltip();
				detailRequestSeq++;
				$( '#nvoos-content-graph-sidebar' ).hide();
				markNodeListSelection();
				break;
			case '+':
			case '=':
				e.preventDefault();
				if ( is3DActive() ) {
					scene3d.zoomBy( 1.25 );
				} else {
					cy.zoom( { level: cy.zoom() * 1.25 } );
				}
				break;
			case '-':
				e.preventDefault();
				if ( is3DActive() ) {
					scene3d.zoomBy( 0.8 );
				} else {
					cy.zoom( { level: cy.zoom() * 0.8 } );
				}
				break;
			case '0':
				if ( is3DActive() ) {
					scene3d.fit( theme.motionAllowed( visual ) );
				} else {
					cy.fit( undefined, 20 );
				}
				break;
			case 'c':
			case 'C':
				e.preventDefault();
				centreOnSelected();
				break;
			case 'd':
			case 'D':
				if ( threeDEnabled() ) {
					e.preventDefault();
					toggle3D();
				}
				break;
			case 'f':
			case 'F':
				if ( lensEnabled() ) {
					e.preventDefault();
					toggleLensMode();
				}
				break;
			case 'v':
			case 'V':
				cycleView();
				break;
		}
	} );

	/**
	 * Find the node nearest (by screen distance) to the focused node in a
	 * cardinal direction. Falls back to the first visible node.
	 */
	function nearestNode( focused, direction ) {
		var origin = focused.length ? focused.position() : null;
		var best = null;
		var bestDist = Infinity;

		cy.nodes().forEach( function ( n ) {
			if ( focused.length && n.id() === focused.id() ) {
				return;
			}
			var p = n.position();
			var dx = p.x - ( origin ? origin.x : 0 );
			var dy = p.y - ( origin ? origin.y : 0 );
			var aligned = false;
			var dist = dx * dx + dy * dy;

			switch ( direction ) {
				case 'ArrowLeft':
					aligned = dx < 0 && Math.abs( dx ) >= Math.abs( dy );
					break;
				case 'ArrowRight':
					aligned = dx > 0 && Math.abs( dx ) >= Math.abs( dy );
					break;
				case 'ArrowUp':
					aligned = dy < 0 && Math.abs( dy ) > Math.abs( dx );
					break;
				case 'ArrowDown':
					aligned = dy > 0 && Math.abs( dy ) > Math.abs( dx );
					break;
			}

			if ( aligned && dist < bestDist ) {
				bestDist = dist;
				best = n;
			}
		} );

		if ( ! best && cy.nodes().length ) {
			best = cy.nodes()[ 0 ];
		}
		return best;
	}

	// -------------------------------------------------------------------------
	// View persistence (zoom/pan/layout per admin page, localStorage).
	// -------------------------------------------------------------------------

	var pendingView = null;

	function viewKey() {
		return 'nvoos-cg-view';
	}

	function scheduleViewSave() {
		if ( viewSaveTimer ) {
			clearTimeout( viewSaveTimer );
		}
		viewSaveTimer = setTimeout( function () {
			viewSaveTimer = null;
			if ( ! cy ) {
				return;
			}
			try {
				var view = {
					zoom: cy.zoom(),
					pan: cy.pan(),
					layout: $( '#nvoos-content-graph-layout-select' ).val()
				};
				window.localStorage.setItem( viewKey(), JSON.stringify( view ) );
			} catch ( e ) {
				// Storage unavailable — ignore.
			}
		}, 500 );
	}

	function restoreView() {
		try {
			var raw = window.localStorage.getItem( viewKey() );
			if ( raw ) {
				pendingView = JSON.parse( raw );
			}
		} catch ( e ) {
			pendingView = null;
		}
	}

	function restorePendingView() {
		if ( ! pendingView || ! cy ) {
			return;
		}
		var v = pendingView;
		pendingView = null;
		if ( v.layout && theme.layoutPresets( visual )[ v.layout ] ) {
			$( '#nvoos-content-graph-layout-select' ).val( v.layout );
		}
		if ( typeof v.zoom === 'number' ) {
			cy.zoom( { level: v.zoom } );
		}
		if ( v.pan && typeof v.pan.x === 'number' ) {
			cy.pan( v.pan );
		}
	}

	// -------------------------------------------------------------------------
	// Memory palace preset — Agent: X / Wing: Y (unchanged behavior).
	// -------------------------------------------------------------------------

	$( document ).on( 'click', '#nvoos-content-graph-memory-preset-btn', function () {
		if ( ! cy ) {
			return;
		}
		var agent = $.trim( $( '#nvoos-content-graph-agent-filter' ).val() || '' );
		var wing  = $.trim( $( '#nvoos-content-graph-wing-filter' ).val() || '' );

		if ( ! agent && ! wing ) {
			cy.elements().removeClass( 'faded highlighted' );
			sync3D();
			return;
		}

		var norm = function ( s ) {
			return ( s || '' ).toString().toLowerCase().trim();
		};
		var agentN = norm( agent );
		var wingN  = norm( wing );

		cy.elements().addClass( 'faded' ).removeClass( 'highlighted' );

		var matched = cy.nodes().filter( function ( n ) {
			if ( n.data( 'type' ) !== 'memory' ) {
				return false;
			}
			if ( agentN && norm( n.data( 'agent_id' ) ) !== agentN ) {
				return false;
			}
			if ( wingN && norm( n.data( 'wing' ) ) !== wingN ) {
				return false;
			}
			return true;
		} );

		matched.removeClass( 'faded' ).addClass( 'highlighted' );
		matched.connectedEdges().removeClass( 'faded' );
		matched.neighborhood().nodes().removeClass( 'faded' );

		cy.nodes().filter( function ( n ) {
			var t = n.data( 'type' );
			if ( wingN && t === 'wing' && norm( n.data( 'label' ) ) === wingN ) {
				return true;
			}
			if ( agentN && t === 'agent' && norm( n.data( 'agent_id' ) ) === agentN ) {
				return true;
			}
			return false;
		} ).removeClass( 'faded' ).addClass( 'highlighted' );
		sync3D();
	} );

	$( document ).on( 'click', '#nvoos-content-graph-memory-clear-btn', function () {
		if ( ! cy ) {
			return;
		}
		$( '#nvoos-content-graph-agent-filter' ).val( '' );
		$( '#nvoos-content-graph-wing-filter' ).val( '' );
		cy.elements().removeClass( 'faded highlighted' );
		sync3D();
	} );

	// -------------------------------------------------------------------------
	// Node list / table view (accessible equivalent of the graph, 2D + 3D).
	// -------------------------------------------------------------------------

	/**
	 * Node rows for the list view, ordered by the active sort.
	 */
	function nodeListItems() {
		var items = [];
		if ( ! cy ) {
			return items;
		}
		var labels = config.type_labels || {};
		cy.nodes().forEach( function ( n ) {
			var d = n.data();
			var type = String( d.type || '' );
			items.push( {
				id: n.id(),
				label: String( d.label || n.id() ),
				type: type,
				typeLabel: labels[ type ] || humanizeSlug( type ),
				degree: parseInt( d.degree, 10 ) || 0,
				community: String( d.community_id || '' )
			} );
		} );
		var key = nodeListSort.key;
		var dir = nodeListSort.dir;
		items.sort( function ( a, b ) {
			var cmp;
			if ( key === 'degree' ) {
				cmp = a.degree - b.degree;
			} else if ( key === 'type' ) {
				cmp = a.typeLabel.localeCompare( b.typeLabel );
			} else if ( key === 'community' ) {
				cmp = a.community.localeCompare( b.community );
			} else {
				cmp = a.label.localeCompare( b.label );
			}
			if ( cmp === 0 ) {
				cmp = a.label.localeCompare( b.label );
			}
			return cmp * dir;
		} );
		return items;
	}

	/**
	 * Reflect the active sort on the table headers (aria-sort).
	 */
	function syncSortHeaders() {
		$( '.nvoos-cg-sort-btn' ).each( function () {
			var $th = $( this ).closest( 'th' );
			if ( $( this ).data( 'sort' ) === nodeListSort.key ) {
				$th.attr( 'aria-sort', nodeListSort.dir === 1 ? 'ascending' : 'descending' );
			} else {
				$th.removeAttr( 'aria-sort' );
			}
		} );
	}

	/**
	 * Rebuild the node list table (no-op while the panel is closed).
	 */
	function renderNodeList() {
		if ( ! nodeListOpen ) {
			return;
		}
		var tbody = document.getElementById( 'nvoos-content-graph-nodelist-body' );
		if ( ! tbody || ! cy ) {
			return;
		}
		// Keep keyboard focus on the same row when the list re-renders (for
		// example after Enter selects a node and loadNodeDetails() refreshes it).
		var activeRow = document.activeElement;
		var focusId = ( activeRow && activeRow.tagName === 'TR' && activeRow.parentNode === tbody )
			? activeRow.getAttribute( 'data-node-id' )
			: null;
		var items = nodeListItems();
		var selected = selectedNodeId();
		var html = '';
		for ( var i = 0; i < items.length; i++ ) {
			var it = items[ i ];
			var isSel = !! selected && it.id === selected;
			html += '<tr class="nvoos-cg-nodelist-row' + ( isSel ? ' is-selected' : '' ) + '" tabindex="0" data-node-id="' +
				escapeHtml( it.id ) + '"' + ( isSel ? ' aria-current="true"' : '' ) + '>' +
				'<td class="nvoos-cg-nodelist-label">' + escapeHtml( it.label ) + '</td>' +
				'<td>' + escapeHtml( it.typeLabel ) + '</td>' +
				'<td class="nvoos-cg-nodelist-num">' + it.degree + '</td>' +
				'<td>' + ( it.community ? escapeHtml( it.community ) : '—' ) + '</td>' +
				'</tr>';
		}
		tbody.innerHTML = html;
		if ( focusId ) {
			var rows = tbody.rows;
			for ( var r = 0; r < rows.length; r++ ) {
				if ( rows[ r ].getAttribute( 'data-node-id' ) === focusId ) {
					rows[ r ].focus();
					break;
				}
			}
		}
		var count = document.getElementById( 'nvoos-content-graph-nodelist-count' );
		if ( count ) {
			var tpl = ( config.i18n && config.i18n.node_list_count ) || '%d nodes';
			count.textContent = tpl.replace( '%d', String( items.length ) );
		}
		syncSortHeaders();
	}

	/**
	 * Toggle the node list panel (toolbar List button).
	 */
	function setNodeListOpen( on ) {
		nodeListOpen = !! on;
		var $panel = $( '#nvoos-content-graph-nodelist-panel' );
		var $btn = $( '#nvoos-content-graph-nodelist-btn' );
		$panel.prop( 'hidden', ! nodeListOpen );
		$btn.attr( 'aria-expanded', nodeListOpen ? 'true' : 'false' );
		if ( nodeListOpen ) {
			renderNodeList();
		}
	}

	$( document ).on( 'click', '#nvoos-content-graph-nodelist-btn', function () {
		setNodeListOpen( ! nodeListOpen );
	} );

	$( document ).on( 'click', '.nvoos-cg-sort-btn', function () {
		var key = $( this ).data( 'sort' );
		if ( nodeListSort.key === key ) {
			nodeListSort.dir = -nodeListSort.dir;
		} else {
			nodeListSort.key = key;
			nodeListSort.dir = key === 'degree' ? -1 : 1;
		}
		renderNodeList();
	} );

	$( document ).on( 'click', '#nvoos-content-graph-nodelist tbody tr', function () {
		activateNode( $( this ).attr( 'data-node-id' ) );
	} );

	$( document ).on( 'keydown', '#nvoos-content-graph-nodelist tbody tr', function ( e ) {
		var $row = $( this );
		if ( e.key === 'Enter' || e.key === ' ' ) {
			e.preventDefault();
			activateNode( $row.attr( 'data-node-id' ) );
			return;
		}
		if ( e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Home' || e.key === 'End' ) {
			e.preventDefault();
			var $rows = $( '#nvoos-content-graph-nodelist tbody tr' );
			var idx = $rows.index( $row );
			var next = idx;
			if ( e.key === 'ArrowDown' ) {
				next = Math.min( $rows.length - 1, idx + 1 );
			} else if ( e.key === 'ArrowUp' ) {
				next = Math.max( 0, idx - 1 );
			} else if ( e.key === 'Home' ) {
				next = 0;
			} else if ( e.key === 'End' ) {
				next = $rows.length - 1;
			}
			$rows.eq( next ).trigger( 'focus' );
		}
	} );

	// -------------------------------------------------------------------------
	// 3D lens (Proposal 238): opt-in, lazily loaded WebGL view of the same model.
	// `cy` stays the source of truth — the renderer receives a plain snapshot.
	// -------------------------------------------------------------------------

	/**
	 * Whether the 3D lens is available on this page (setting + filter + URL).
	 */
	function threeDEnabled() {
		return !! ( dim3d && dim3d.enabled && dim3d.url && window.nvoosContentGraph3D );
	}

	/**
	 * Whether the 3D lens is currently mounted.
	 */
	function is3DActive() {
		return dim3dOn && !! scene3d;
	}

	/**
	 * Announce a one-off state change to assistive tech (never per camera frame).
	 */
	function announce( text ) {
		var el = document.getElementById( 'nvoos-content-graph-status' );
		if ( ! el ) {
			return;
		}
		el.textContent = '';
		setTimeout( function () {
			el.textContent = text || '';
		}, 30 );
	}

	function show3DNotice( text ) {
		var el = document.getElementById( 'nvoos-content-graph-3d-notice' );
		if ( ! el ) {
			return;
		}
		el.textContent = text || '';
		el.hidden = ! text;
	}

	function hide3DNotice() {
		show3DNotice( '' );
	}

	function updateCapNotice( snap ) {
		var el = document.getElementById( 'nvoos-content-graph-3d-cap' );
		if ( ! el || ! snap ) {
			return;
		}
		if ( snap.truncated ) {
			var tpl = ( dim3d.i18n && dim3d.i18n.truncated ) || '3D shows the top %1$d of %2$d nodes — narrow the view in 2D to see the rest.';
			el.textContent = tpl.replace( '%1$d', String( snap.nodes.length ) ).replace( '%2$d', String( snap.total ) );
			el.hidden = false;
		} else {
			el.hidden = true;
			el.textContent = '';
		}
	}

	function set3DHudVisible( on ) {
		var hud = document.getElementById( 'nvoos-content-graph-3d-hud' );
		if ( hud ) {
			hud.hidden = ! on;
		}
	}

	var overlayIsolationTypes = [ 'mousedown', 'mouseup', 'mousemove', 'touchstart', 'pointerdown' ];

	/**
	 * Stop interaction-start events from bubbling out of explorer overlays
	 * (legend, HUD) to Cytoscape, which binds them on the explorer container.
	 * Click events still bubble so delegated overlay handlers keep working.
	 */
	function isolateExplorerOverlay( el ) {
		if ( ! el || el.__nvoosCgIsolated ) {
			return;
		}
		var stop = function ( event ) {
			event.stopPropagation();
		};
		for ( var i = 0; i < overlayIsolationTypes.length; i++ ) {
			el.addEventListener( overlayIsolationTypes[ i ], stop, false );
		}
		el.__nvoosCgIsolated = stop;
	}

	function releaseExplorerOverlay( el ) {
		if ( ! el || ! el.__nvoosCgIsolated ) {
			return;
		}
		var stop = el.__nvoosCgIsolated;
		for ( var i = 0; i < overlayIsolationTypes.length; i++ ) {
			el.removeEventListener( overlayIsolationTypes[ i ], stop, false );
		}
		el.__nvoosCgIsolated = null;
	}

	function isolate3DOverlays() {
		isolateExplorerOverlay( document.getElementById( 'nvoos-content-graph-legend' ) );
	}

	function release3DOverlays() {
		releaseExplorerOverlay( document.getElementById( 'nvoos-content-graph-legend' ) );
	}

	/**
	 * Create the 3D HUD (camera presets) and status regions inside the explorer.
	 * They live beside the legend/minimap, which initCytoscape() re-adds after the
	 * Cytoscape instance takes over the container.
	 */
	function ensure3DHud() {
		var explorer = document.getElementById( 'nvoos-content-graph-explorer' );
		if ( ! explorer || ! threeDEnabled() || document.getElementById( 'nvoos-content-graph-3d-hud' ) ) {
			return;
		}
		var t = dim3d.i18n || {};
		var hud = document.createElement( 'div' );
		hud.id = 'nvoos-content-graph-3d-hud';
		hud.className = 'nvoos-cg-3d-hud';
		hud.hidden = true;
		hud.innerHTML =
			'<span class="nvoos-cg-3d-hud-label" id="nvoos-content-graph-3d-camera-label">' + escapeHtml( t.camera || 'Camera' ) + '</span>' +
			'<span class="nvoos-cg-3d-presets" role="group" aria-labelledby="nvoos-content-graph-3d-camera-label">' +
				'<button type="button" class="nvoos-cg-3d-preset" data-3d-preset="iso" aria-pressed="true">' + escapeHtml( t.iso || 'Iso' ) + '</button>' +
				'<button type="button" class="nvoos-cg-3d-preset" data-3d-preset="top" aria-pressed="false">' + escapeHtml( t.top || 'Top' ) + '</button>' +
				'<button type="button" class="nvoos-cg-3d-preset" data-3d-preset="side" aria-pressed="false">' + escapeHtml( t.side || 'Side' ) + '</button>' +
			'</span>';
		isolateExplorerOverlay( hud );
		explorer.appendChild( hud );

		var notice = document.createElement( 'div' );
		notice.id = 'nvoos-content-graph-3d-notice';
		notice.className = 'nvoos-cg-3d-notice';
		notice.setAttribute( 'role', 'status' );
		notice.hidden = true;
		explorer.appendChild( notice );

		var cap = document.createElement( 'div' );
		cap.id = 'nvoos-content-graph-3d-cap';
		cap.className = 'nvoos-cg-3d-cap';
		cap.setAttribute( 'role', 'status' );
		cap.hidden = true;
		explorer.appendChild( cap );
	}

	/**
	 * Snapshot of what the 2D explorer currently shows, for the 3D renderer.
	 * Respects the visible elements, node cap (min(max_display_nodes, 800)),
	 * active colour basis, node sizes, search/filter dimming and depth focus.
	 *
	 * @return {Object|null} Scene snapshot.
	 */
	function build3DSnapshot() {
		if ( ! cy ) {
			return null;
		}
		var resolved = theme.resolveTheme( visual );
		var cap = Math.min( config.max_nodes || 300, 800 );
		var allNodes = cy.nodes().filter( function ( n ) {
			return ! n.hasClass( 'cg-hidden' );
		} );
		var total = allNodes.length;
		var truncated = total > cap;
		var list = allNodes;
		if ( truncated ) {
			list = allNodes.sort( function ( a, b ) {
				return ( parseInt( b.data( 'degree' ), 10 ) || 0 ) - ( parseInt( a.data( 'degree' ), 10 ) || 0 );
			} ).slice( 0, cap );
		}
		var nodes = [];
		var ids = {};
		var hoveredId = hoverNode ? hoverNode.id() : null;
		list.forEach( function ( n ) {
			var d = n.data();
			var id = n.id();
			var selected = n.selected();
			var highlight = n.hasClass( 'highlighted' ) || n.hasClass( 'cg-near' ) || n.hasClass( 'hover-focus' );
			var dim = n.hasClass( 'faded' ) || n.hasClass( 'cg-dim' ) || n.hasClass( 'hover-dimmed' );
			var degree = parseInt( d.degree, 10 ) || 0;
			var p = n.position();
			ids[ id ] = true;
			nodes.push( {
				id: id,
				label: String( d.label || id ),
				type: String( d.type || '' ),
				degree: degree,
				community: String( d.community_id || '' ),
				color: String( d.color || tokens.muted || '#8b8fa3' ),
				size: Math.max( 4, Number( d.size ) || 14 ),
				x: isFinite( p.x ) ? p.x : 0,
				y: isFinite( p.y ) ? p.y : 0,
				z: 0,
				selected: selected,
				highlight: highlight,
				dim: dim,
				label3d: selected || highlight || degree >= 10 || id === hoveredId
			} );
		} );
		var links = [];
		cy.edges().forEach( function ( e ) {
			if ( e.hasClass( 'cg-hidden' ) ) {
				return;
			}
			var d = e.data();
			var source = String( d.source );
			var target = String( d.target );
			if ( ! ids[ source ] || ! ids[ target ] ) {
				return;
			}
			links.push( {
				id: e.id(),
				source: source,
				target: target,
				relation: String( d.relation || '' ),
				color: String( d.edgeColor || tokens.edge || '#5b6478' ),
				arrow: d.arrow === 'triangle',
				dim: e.hasClass( 'faded' ) || e.hasClass( 'cg-dim' ) || e.hasClass( 'hover-dimmed' )
			} );
		} );
		return {
			nodes: nodes,
			links: links,
			layout: layout3d === '3d-layers' ? 'layers' : 'force',
			zBasis: ( visual.color_by === 'community' ) ? 'community' : 'type',
			selected: selectedNodeId(),
			background: String( tokens.canvas || '#0f0f1a' ),
			labelColor: String( tokens.node_label || '#e0e0ff' ),
			muted: String( tokens.muted || '#8b8fa3' ),
			selection: String( tokens.selection || '#ffffff' ),
			dark: resolved !== 'light',
			minLabelZoom: ( typeof visual.min_label_zoom === 'number' ) ? visual.min_label_zoom : 0.35,
			animate: theme.motionAllowed( visual ),
			hoverFocus: visual.hover_focus !== false,
			edgeOpacity: resolved === 'light' ? 0.55 : 0.42,
			truncated: truncated,
			total: total
		};
	}

	/**
	 * Push the current 2D state into the 3D scene (leading + trailing throttle,
	 * 120 ms; immediate on demand). The profile explorer's scheduleScene3D uses
	 * the same contract: a trailing-only debounce would be reset forever by a
	 * per-frame caller and the 3D scene would stay frozen until it stopped.
	 */
	function sync3D( immediate ) {
		if ( ! is3DActive() ) {
			return;
		}
		var run = function () {
			sync3DLast = Date.now();
			sync3DTimer = null;
			if ( ! is3DActive() ) {
				return;
			}
			var snap = build3DSnapshot();
			if ( snap ) {
				scene3d.update( snap );
				updateCapNotice( snap );
			}
		};
		var since = Date.now() - sync3DLast;
		if ( immediate ) {
			if ( sync3DTimer ) {
				clearTimeout( sync3DTimer );
				sync3DTimer = null;
			}
			run();
			return;
		}
		if ( since >= 120 ) {
			// Leading edge: the first change responds at once.
			if ( sync3DTimer ) {
				clearTimeout( sync3DTimer );
				sync3DTimer = null;
			}
			run();
			return;
		}
		if ( sync3DTimer ) {
			return; // A trailing call is already scheduled inside this window.
		}
		sync3DTimer = setTimeout( run, 120 - since );
	}

	function selectedNodeId() {
		if ( ! cy ) {
			return null;
		}
		var sel = cy.nodes( ':selected' );
		return sel.length ? sel[ 0 ].id() : null;
	}

	function markNodeListSelection() {
		if ( ! nodeListOpen ) {
			return;
		}
		var selected = selectedNodeId();
		$( '#nvoos-content-graph-nodelist tbody tr' ).each( function () {
			var on = !! selected && $( this ).attr( 'data-node-id' ) === selected;
			$( this ).toggleClass( 'is-selected', on );
			if ( on ) {
				$( this ).attr( 'aria-current', 'true' );
			} else {
				$( this ).removeAttr( 'aria-current' );
			}
		} );
	}

	/**
	 * Activate a node from the list: select it, open details, centre in 2D
	 * (the 3D lens never moves the camera on select).
	 */
	function activateNode( id ) {
		if ( ! cy || ! id ) {
			return;
		}
		var node = selectCyNode( id );
		if ( ! node ) {
			return;
		}
		hideTooltip();
		applyDepthFocus( node );
		if ( is3DActive() ) {
			loadNodeDetails( id );
			sync3D( true );
		} else {
			animateCentre( node );
			loadNodeDetails( id );
		}
		markNodeListSelection();
	}

	/**
	 * Turn the orbit target (3D) / camera centre (2D) to a node — the focal
	 * action (`C`, list Enter, sidebar "Centre on «label»"). Never changes the
	 * 3D camera position or distance (Proposal 237 model).
	 */
	function centreOnNode( id ) {
		if ( ! cy || ! id ) {
			return;
		}
		var node = selectCyNode( id );
		if ( ! node ) {
			return;
		}
		var label = node.data( 'label' ) || id;
		var allowMotion = theme.motionAllowed( visual );
		if ( is3DActive() ) {
			scene3d.recentreOn( id, allowMotion );
		} else {
			animateCentre( node );
		}
		var tpl = ( dim3d.i18n && dim3d.i18n.centred ) || 'Centred on “%s”';
		announce( tpl.replace( '%s', label ) );
		markNodeListSelection();
		sync3D( true );
	}

	function centreOnSelected() {
		if ( ! cy ) {
			return;
		}
		var sel = cy.nodes( ':selected' );
		if ( ! sel.length ) {
			return;
		}
		centreOnNode( sel[ 0 ].id() );
	}

	$( document ).on( 'click', '.nvoos-cg-centre-btn', function () {
		centreOnNode( $( this ).attr( 'data-node-id' ) );
	} );

	/**
	 * Layout selector options: the two 3D layouts while 3D is active; the 2D
	 * presets plus the 3D layouts while 2D is active (and 3D is enabled).
	 */
	function layoutOptionHtml( slug, label ) {
		return '<option value="' + escapeHtml( slug ) + '">' + escapeHtml( label ) + '</option>';
	}

	function syncLayoutOptionsForMode() {
		var $layout = $( '#nvoos-content-graph-layout-select' );
		if ( ! $layout.length || ! theme ) {
			return;
		}
		var t = dim3d.i18n || {};
		var forceLabel = t.layout_force || '3D Force';
		var layersLabel = t.layout_layers || '3D Layers';
		var html = '';
		if ( is3DActive() ) {
			html += layoutOptionHtml( '3d-force', forceLabel );
			html += layoutOptionHtml( '3d-layers', layersLabel );
			$layout.html( html ).val( layout3d );
			return;
		}
		$.each( theme.layoutPresets( visual ), function ( slug, preset ) {
			html += layoutOptionHtml( slug, preset.label );
		} );
		if ( threeDEnabled() ) {
			html += layoutOptionHtml( '3d-force', forceLabel );
			html += layoutOptionHtml( '3d-layers', layersLabel );
		}
		$layout.html( html ).val( cy2dLayout || 'fcose-balanced' );
	}

	/**
	 * 3D lens click → shared selection: select the `cy` node, apply depth focus
	 * and open the existing sidebar. Select never moves the 3D camera.
	 */
	function handle3DSelect( id ) {
		if ( ! cy ) {
			return;
		}
		hideTooltip();
		cy.elements().unselect();
		if ( id ) {
			var node = selectCyNode( id );
			if ( node ) {
				applyDepthFocus( node );
				loadNodeDetails( id );
			}
		} else {
			clearDepthFocus();
			cy.elements().removeClass( 'faded highlighted hover-dimmed hover-focus hover-strong' );
			detailRequestSeq++;
			$( '#nvoos-content-graph-sidebar' ).hide();
		}
		markNodeListSelection();
		sync3D( true );
	}

	function handle3DHover( node, pointer ) {
		var explorer = document.getElementById( 'nvoos-content-graph-explorer' );
		if ( node && pointer ) {
			show3DTooltip( node, pointer );
		} else {
			hideTooltip();
		}
		if ( explorer ) {
			explorer.classList.toggle( 'nvoos-cg-node-hover', !! node );
		}
	}

	function handle3DZoom( ratio ) {
		if ( ! is3DActive() ) {
			return;
		}
		var pct = Math.round( ( isFinite( ratio ) ? ratio : 1 ) * 100 );
		if ( pct > 100000 ) {
			pct = 100000;
		}
		$( '#nvoos-content-graph-zoom-badge' ).text( pct + '%' );
	}

	/**
	 * Context lost: fall back to the 2D canvas and keep the paused handle so a
	 * restored context can resume without a reload.
	 */
	function handle3DContextLost() {
		restore3DOnContext = true;
		if ( scene3d ) {
			try {
				scene3d.pause();
			} catch ( err ) {
				/* noop */
			}
			scene3dLost = scene3d;
			scene3d = null;
		}
		dim3dOn = false;
		var explorer = document.getElementById( 'nvoos-content-graph-explorer' );
		if ( explorer ) {
			explorer.classList.remove( 'nvoos-cg-mode-3d' );
		}
		$( '#nvoos-content-graph-3d-btn' ).attr( 'aria-pressed', 'false' );
		$( '#nvoos-content-graph-tour-btn' ).prop( 'disabled', false ).removeAttr( 'aria-disabled' );
		set3DHudVisible( false );
		release3DOverlays();
		syncLayoutOptionsForMode();
		if ( cy ) {
			cy.resize();
			markMinimapDirty();
		}
		show3DNotice( ( dim3d.i18n && dim3d.i18n.context_lost ) || '3D graphics context was lost — switched back to 2D.' );
	}

	/**
	 * Context restored: rebuild the 3D view if it was on when the context dropped.
	 */
	function handle3DContextRestored() {
		if ( ! restore3DOnContext || ! scene3dLost ) {
			return;
		}
		restore3DOnContext = false;
		scene3d = scene3dLost;
		scene3dLost = null;
		dim3dOn = true;
		var explorer = document.getElementById( 'nvoos-content-graph-explorer' );
		if ( explorer ) {
			explorer.classList.add( 'nvoos-cg-mode-3d' );
		}
		$( '#nvoos-content-graph-3d-btn' ).attr( 'aria-pressed', 'true' );
		$( '#nvoos-content-graph-tour-btn' ).prop( 'disabled', true ).attr( 'aria-disabled', 'true' );
		set3DHudVisible( true );
		isolate3DOverlays();
		syncLayoutOptionsForMode();
		hide3DNotice();
		try {
			scene3d.update( build3DSnapshot() );
			scene3d.resume();
			scene3d.fit( theme.motionAllowed( visual ) );
		} catch ( err ) {
			exit3D( true );
			return;
		}
		announce( ( dim3d.i18n && dim3d.i18n.context_restored ) || '3D graphics restored.' );
	}

	/**
	 * First press: WebGL 2 probe BEFORE requesting the bundle, then lazy-load.
	 */
	function enter3D() {
		if ( is3DActive() || ! cy || ! threeDEnabled() || scene3dBusy ) {
			return;
		}
		var api = window.nvoosContentGraph3D;
		if ( ! api.isSupported() ) {
			show3DNotice( ( dim3d.i18n && dim3d.i18n.no_webgl ) || '3D needs WebGL 2 — staying in 2D.' );
			$( '#nvoos-content-graph-3d-btn' ).attr( 'aria-disabled', 'true' ).prop( 'disabled', true );
			return;
		}
		if ( scene3dLost ) {
			try {
				scene3dLost.dispose();
			} catch ( err ) {
				/* noop */
			}
			scene3dLost = null;
		}
		scene3dBusy = true;
		api.load(
			dim3d.url,
			function () {
				scene3dBusy = false;
				mount3D();
			},
			function () {
				scene3dBusy = false;
				if ( window.console && console.warn ) {
					console.warn( 'NV oOS Content Graph: the 3D bundle failed to load — staying in 2D.' );
				}
				show3DNotice( ( dim3d.i18n && dim3d.i18n.load_error ) || 'The 3D view failed to load — staying in 2D.' );
			}
		);
	}

	/**
	 * Mount the 3D lens on the explorer stage and wire every callback.
	 */
	function mount3D() {
		if ( dim3dOn || ! cy || ! window.nvoosContentGraph3D ) {
			return;
		}
		var explorer = document.getElementById( 'nvoos-content-graph-explorer' );
		if ( ! explorer ) {
			return;
		}
		if ( tourState.active ) {
			tourStop();
		}
		var curLayout = $( '#nvoos-content-graph-layout-select' ).val();
		if ( curLayout && curLayout.indexOf( '3d-' ) !== 0 ) {
			cy2dLayout = curLayout;
		}
		hide3DNotice();
		ensure3DHud();
		explorer.classList.add( 'nvoos-cg-mode-3d' );
		dim3dOn = true;
		isolate3DOverlays();
		var snap = build3DSnapshot();
		try {
			scene3d = window.nvoosContentGraph3D.mount( explorer, snap, {
				onSelect: handle3DSelect,
				onHover: handle3DHover,
				onZoom: handle3DZoom,
				onContextLost: handle3DContextLost,
				onContextRestored: handle3DContextRestored
			} );
		} catch ( err ) {
			scene3d = null;
			dim3dOn = false;
			explorer.classList.remove( 'nvoos-cg-mode-3d' );
			if ( window.console && console.warn ) {
				console.warn( 'NV oOS Content Graph: the 3D view failed to start', err );
			}
			show3DNotice( ( dim3d.i18n && dim3d.i18n.start_error ) || 'The 3D view could not start — staying in 2D.' );
			return;
		}
		$( '#nvoos-content-graph-3d-btn' ).attr( 'aria-pressed', 'true' ).removeAttr( 'aria-disabled' ).prop( 'disabled', false );
		$( '#nvoos-content-graph-tour-btn' ).prop( 'disabled', true ).attr( 'aria-disabled', 'true' );
		$( '.nvoos-cg-3d-preset' ).attr( 'aria-pressed', 'false' );
		$( '.nvoos-cg-3d-preset[data-3d-preset="iso"]' ).attr( 'aria-pressed', 'true' );
		set3DHudVisible( true );
		syncLayoutOptionsForMode();
		handle3DZoom( scene3d.getZoomRatio() );
		updateCapNotice( snap );
		markNodeListSelection();
		if ( explorerObserver ) {
			explorerObserver.observe( explorer );
		}
		announce( ( dim3d.i18n && dim3d.i18n.enabled ) || '3D view enabled' );
	}

	/**
	 * Tear the 3D lens down (dispose + drop context) and restore the 2D view.
	 */
	function exit3D( silent ) {
		var wasOn = dim3dOn;
		if ( scene3d ) {
			try {
				scene3d.dispose();
			} catch ( err ) {
				/* noop */
			}
			scene3d = null;
		}
		if ( scene3dLost ) {
			try {
				scene3dLost.dispose();
			} catch ( err ) {
				/* noop */
			}
			scene3dLost = null;
		}
		dim3dOn = false;
		restore3DOnContext = false;
		var explorer = document.getElementById( 'nvoos-content-graph-explorer' );
		if ( explorer ) {
			explorer.classList.remove( 'nvoos-cg-mode-3d' );
		}
		$( '#nvoos-content-graph-explorer' ).removeClass( 'nvoos-cg-node-hover' );
		$( '#nvoos-content-graph-3d-btn' ).attr( 'aria-pressed', 'false' );
		$( '#nvoos-content-graph-tour-btn' ).prop( 'disabled', false ).removeAttr( 'aria-disabled' );
		set3DHudVisible( false );
		release3DOverlays();
		hide3DNotice();
		var cap = document.getElementById( 'nvoos-content-graph-3d-cap' );
		if ( cap ) {
			cap.hidden = true;
			cap.textContent = '';
		}
		syncLayoutOptionsForMode();
		if ( cy ) {
			$( '#nvoos-content-graph-zoom-badge' ).text( Math.round( cy.zoom() * 100 ) + '%' );
		}
		if ( wasOn && ! silent ) {
			announce( ( dim3d.i18n && dim3d.i18n.disabled ) || '3D view disabled' );
		}
	}

	function toggle3D() {
		if ( is3DActive() ) {
			exit3D();
		} else {
			enter3D();
		}
	}

	$( document ).on( 'click', '#nvoos-content-graph-3d-btn', function () {
		toggle3D();
	} );

	$( document ).on( 'click', '.nvoos-cg-3d-preset', function () {
		if ( ! is3DActive() ) {
			return;
		}
		var preset = $( this ).attr( 'data-3d-preset' );
		$( '.nvoos-cg-3d-preset' ).attr( 'aria-pressed', 'false' );
		$( this ).attr( 'aria-pressed', 'true' );
		scene3d.setPreset( preset, theme.motionAllowed( visual ) );
	} );

	/**
	 * Pause the 3D render loop while the explorer is scrolled out of view.
	 */
	function ensureExplorerObserver() {
		if ( explorerObserver || typeof window.IntersectionObserver !== 'function' ) {
			return;
		}
		explorerObserver = new window.IntersectionObserver( function ( entries ) {
			if ( ! is3DActive() ) {
				return;
			}
			for ( var i = 0; i < entries.length; i++ ) {
				if ( entries[ i ].isIntersecting ) {
					scene3d.resume();
				} else {
					scene3d.pause();
				}
			}
		}, { threshold: 0.01 } );
	}

	// -------------------------------------------------------------------------
	// Appearance tab: color pickers + presets
	// -------------------------------------------------------------------------

	/**
	 * Initialise the Appearance tab (wpColorPicker + preset application).
	 */
	function initAppearanceTab() {
		if ( typeof $ !== 'function' ) {
			return;
		}

		var $colorFields = $( '.nvoos-cg-color-field' );
		if ( $colorFields.length && typeof $colorFields.wpColorPicker === 'function' ) {
			$colorFields.wpColorPicker( { defaultColor: false } );
		}

		$( document ).on( 'change', '[name="nvoos_content_graph_settings[visual_preset]"]', function () {
			var slug = $( this ).val();
			var presets = config.presets || {};
			if ( ! slug || ! presets[ slug ] ) {
				return;
			}
			var map = presets[ slug ].visual || {};
			$.each( map, function ( key, value ) {
				var $field = $( '[name="' + 'nvoos_content_graph_settings[' + key + ']' + '"]' );
				if ( ! $field.length ) {
					return;
				}
				if ( $field.is( ':checkbox' ) ) {
					$field.prop( 'checked', value ? true : false );
				} else if ( $field.hasClass( 'nvoos-cg-color-field' ) ) {
					if ( $field.data( 'wpColorPicker' ) && $field.iris ) {
						$field.iris( 'color', value );
					}
					$field.val( value );
				} else {
					$field.val( value );
				}
				$field.trigger( 'change' );
			} );
		} );
	}

	// -------------------------------------------------------------------------
	// Rebuild button
	// -------------------------------------------------------------------------

	$( document ).on( 'click', '#nvoos-content-graph-build-btn', function () {
		var $btn    = $( this );
		var $status = $( '#nvoos-content-graph-build-status' );

		$btn.prop( 'disabled', true ).text( 'Building…' );
		$status.text( '' ).show();

		$.ajax( {
			url:    config.ajax_url,
			method: 'POST',
			data: {
				action:      'nvoos_content_graph_build',
				nonce:       config.ajax_nonce,
				incremental: 0
			}
		} ).done( function ( response ) {
			if ( response.success ) {
				var d = response.data || {};
				var msg = 'Done! ' + ( d.nodes_upserted || 0 ) + ' nodes, ' + ( d.edges_upserted || 0 ) + ' edges.';

				var parts = [];
				if ( typeof d.posts_detected !== 'undefined' ) {
					parts.push( 'posts: ' + ( d.posts_detected || 0 ) );
				}
				if ( typeof d.ccts_detected !== 'undefined' ) {
					parts.push( 'CCTs: ' + ( d.ccts_detected || 0 ) );
				}
				if ( typeof d.terms_detected !== 'undefined' ) {
					parts.push( 'terms: ' + ( d.terms_detected || 0 ) );
				}
				if ( typeof d.users_detected !== 'undefined' ) {
					parts.push( 'users: ' + ( d.users_detected || 0 ) );
				}
				if ( typeof d.media_detected !== 'undefined' ) {
					parts.push( 'media: ' + ( d.media_detected || 0 ) );
				}
				if ( parts.length ) {
					msg += ' Detected — ' + parts.join( ', ' ) + '.';
				}
				if ( d.ccts_skipped_reason ) {
					msg += ' CCTs skipped: ' + d.ccts_skipped_reason + '.';
				}

				$status.text( msg );
				// Reload graph explorer.
				loadGraph();
			} else {
				$status.text( 'Build failed.' );
			}
		} ).fail( function () {
			$status.text( 'Request failed.' );
		} ).always( function () {
			$btn.prop( 'disabled', false ).text( 'Rebuild Graph' );
		} );
	} );

	// -------------------------------------------------------------------------
	// Init
	// -------------------------------------------------------------------------

	$( function () {
		// Explorer.
		if ( $( '#nvoos-content-graph-explorer' ).length ) {
			// Populate the layout selector: 2D presets (+ the 3D layouts when the 3D
			// lens is enabled). Switching to 3D swaps the list to the 3D layouts.
			syncLayoutOptionsForMode();
			ensureExplorerObserver();

			// Live-preview controls start from the saved Appearance settings.
			$( '#nvoos-content-graph-color-by' ).val( visual.color_by || 'type' );
			$( '#nvoos-content-graph-edge-style' ).val( visual.edge_style || 'plain' );
			populateViewSelect();

			loadGraph();
		}

		// Appearance tab.
		if ( $( '.nvoos-cg-color-field' ).length ) {
			initAppearanceTab();
		}
	} );

}( jQuery ) );
