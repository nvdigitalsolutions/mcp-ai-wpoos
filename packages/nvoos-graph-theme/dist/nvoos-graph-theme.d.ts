/**
 * @package @nvdigitalsolutions/nvoos-graph-theme
 * Rendering-decision engine for the NV oOS Content Graph (theme tokens,
 * color/icon resolution, Cytoscape stylesheet, layout presets).
 */

export interface GraphThemeHost {
	matchMedia?: (query: string) => { matches: boolean };
	icons?: { catalog?: Record<string, string> };
	body?: { className?: string };
}

export interface VisualConfig {
	theme?: string;
	color_by?: string;
	show_icons?: boolean;
	icon_mode?: string;
	node_shapes?: boolean;
	show_legend?: boolean;
	min_label_zoom?: number;
	edge_style?: string;
	edge_labels?: string;
	size_min?: number;
	size_max?: number;
	label_font_size?: number;
	anim_enabled?: boolean;
	hover_focus?: boolean;
	edge_flow?: boolean;
	type_colors?: Record<string, string>;
	type_icons?: Record<string, string>;
	type_palette?: Record<string, string>;
	community_palette?: string[];
	degree_ramp?: string[];
	themes?: Record<string, Record<string, string>>;
	[key: string]: unknown;
}

export function configure(options: GraphThemeHost): typeof defaultExport;
export function resolveTheme(visual: VisualConfig): string;
export function tokens(visual: VisualConfig): Record<string, string>;
export function luminance(hex: string): number;
export function contrastRatio(a: string, b: string): number;
export function ensureContrast(hex: string, canvas: string, min?: number): string;
export function colorForType(type: string, visual: VisualConfig): string;
export function communityColor(id: string, visual: VisualConfig): string;
export function degreeColor(degree: number, maxDegree: number, visual: VisualConfig): string;
export function nodeColor(visual: VisualConfig, data: { type?: string; degree?: number; community_id?: string }, maxDegree: number): string;
export function iconForType(type: string, visual: VisualConfig): string;
export function monogramFor(type: string): string;
export function iconDataUri(visual: VisualConfig, type: string, color: string | null, tokens: Record<string, string>): string;
export function edgeFamilyColor(relation: string, tokens: Record<string, string>, visual: VisualConfig): string;
export function buildStylesheet(visual: VisualConfig, ctx?: { cy?: unknown }): unknown[];
export function applyChrome(container: HTMLElement | null, visual: VisualConfig): void;
export function layoutPresets(visual: VisualConfig): Record<string, { label: string; options: Record<string, unknown> }>;
export function reducedMotion(): boolean;
export function motionAllowed(visual: VisualConfig): boolean;
export function nodeSize(degree: number, maxDegree: number, visual: VisualConfig): number;

declare const defaultExport: Record<string, unknown>;
export default defaultExport;
