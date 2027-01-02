// SPDX-License-Identifier: MIT
/**
 * @fileoverview Builds the `visual` config consumed by @nvdigitalsolutions/nvoos-graph-theme.
 *
 * Invariant: the same JSON is used by the README SVG renderer and the browser
 * explorer, so palette, contrast corrections and icon mapping never drift.
 * Not a theme implementation — the theme package owns the rendering decisions.
 */

import { NODE_TYPES } from './schema.mjs';

/** Okabe-Ito-derived categorical palette: colourblind-safe by construction. */
export const TYPE_PALETTE = {
  studio: '#7c9ff2',
  product: '#56B4E9',
  repo: '#009E73',
  toolkit: '#E69F00',
  addon: '#9d7fe8',
  example: '#a8c256',
  skill: '#F0E442',
  agent: '#CC79A7',
  package: '#0072B2',
  proposal: '#D55E00',
  'doc-area': '#9aa1b2',
  provider: '#76b7b2',
  listing: '#edc948',
  tool: '#d37295',
};

export const TYPE_ICON_MAP = Object.fromEntries(
  Object.entries(NODE_TYPES).map(([type, meta]) => [type, meta.icon])
);

export const SHAPE_MAP = {
  studio: 'round-rectangle',
  product: 'hexagon',
  repo: 'round-rectangle',
  toolkit: 'round-hexagon',
  addon: 'round-pentagon',
  example: 'cut-rectangle',
  skill: 'ellipse',
  agent: 'round-diamond',
  package: 'rectangle',
  proposal: 'round-tag',
  'doc-area': 'round-octagon',
  provider: 'pentagon',
  listing: 'octagon',
  tool: 'ellipse',
};

const THEMES = {
  dark: {
    canvas: '#0b2123',
    surface: '#143536',
    node_label: '#e2f2ef',
    edge: '#4f7c77',
    edge_hierarchy: '#7c9ff2',
    edge_similarity: '#2ecc9e',
    edge_reference: '#e0a94f',
    edge_authorship: '#b58ce0',
    edge_label: '#a9c4c0',
    border: '#215250',
    selection: '#ffffff',
    accent: '#7c9ff2',
    muted: '#8aa9a5',
  },
  light: {
    canvas: '#f7f8fa',
    surface: '#ffffff',
    node_label: '#1e293b',
    edge: '#9aa1b2',
    edge_hierarchy: '#3f5fae',
    edge_similarity: '#0f8a6d',
    edge_reference: '#a06c14',
    edge_authorship: '#7c4dbb',
    edge_label: '#4b5563',
    border: '#d7dbe4',
    selection: '#2271b1',
    accent: '#2271b1',
    muted: '#6b7280',
  },
};

export const EDGE_FAMILIES = {
  hierarchical: ['contains', 'owns', 'belongs_to', 'depends_on'],
  similarity: ['related_to'],
  reference: ['documents', 'published_as', 'uses', 'implements'],
};

export function buildVisualConfig({ theme = 'dark' } = {}) {
  return {
    version: '1',
    theme,
    color_by: 'type',
    show_icons: true,
    icon_mode: 'filled',
    node_shapes: true,
    show_legend: true,
    min_label_zoom: 0.45,
    edge_style: 'plain',
    edge_labels: 'hover',
    size_min: 14,
    size_max: 52,
    label_font_size: 11,
    anim_enabled: true,
    hover_focus: true,
    edge_flow: false,
    type_colors: {},
    type_icons: {},
    type_palette: TYPE_PALETTE,
    type_icon_map: TYPE_ICON_MAP,
    community_palette: [
      '#4e79a7', '#f28e2b', '#e15759', '#76b7b2', '#59a14f', '#edc948',
      '#b07aa1', '#ff9da7', '#9c755f', '#bab0ac', '#86bcb6', '#d37295',
    ],
    degree_ramp: ['#440154', '#3b528b', '#21918c', '#5ec962', '#fde725'],
    fallback_palette: ['#E69F00', '#56B4E9', '#009E73', '#F0E442', '#0072B2', '#D55E00', '#CC79A7', '#000000'],
    themes: THEMES,
    edge_families: EDGE_FAMILIES,
    shape_map: SHAPE_MAP,
  };
}
