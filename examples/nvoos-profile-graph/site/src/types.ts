// SPDX-License-Identifier: MIT
/**
 * @fileoverview Shared data shapes for the explorer (mirror of the builder output).
 *
 * Invariant: these interfaces describe `data/*.json` written by
 * `tool/build-graph.mjs`; a field added there must be added here.
 * No runtime logic lives in this file.
 */

export type NodeType =
	| 'studio'
	| 'product'
	| 'repo'
	| 'toolkit'
	| 'addon'
	| 'example'
	| 'skill'
	| 'agent'
	| 'package'
	| 'proposal'
	| 'doc-area'
	| 'provider'
	| 'listing'
	| 'tool';

export type Basis = 'type' | 'wing' | 'community' | 'degree' | 'recency' | 'status';

export interface GraphNode {
	id: string;
	type: NodeType;
	label: string;
	summary?: string;
	status?: string;
	path?: string;
	url?: string;
	created_at?: string;
	updated_at?: string;
	heat?: number;
	degree: number;
	community?: string;
	wing?: string;
	room?: string;
	metrics?: Record<string, unknown>;
	x: number;
	y: number;
	z: number;
}

export interface GraphEdge {
	source: string;
	target: string;
	type: string;
}

export interface Graph {
	schema: string;
	generated_at: string;
	nodes: GraphNode[];
	edges: GraphEdge[];
}

export interface Counts {
	tools: number;
	tools_base: number;
	tools_pro: number;
	toolkits: number;
	skills: number;
	agents: number;
	packages: number;
	proposals: number;
	providers: number;
	docs: number;
	doc_areas: number;
	listings: number;
	repos: number;
	addons: number;
	examples: number;
	edges: number;
}

export interface Release {
	tag: string;
	name: string;
	published_at: string;
	url: string;
	prerelease: boolean;
}

export interface Activity {
	sha: string;
	date: string;
	subject: string;
	url: string;
}

export interface WpPlugin {
	slug: string;
	name: string;
	version: string;
	active_installs: number | null;
	downloaded: number | null;
	url: string;
}

export interface MetaLive {
	stars: number | null;
	forks: number | null;
	open_issues: number | null;
	followers: number | null;
	public_repos: number | null;
	latest_release: Release | null;
	releases: Release[] | null;
	contributors: { login: string; contributions: number }[] | null;
	commit_activity: number[] | null;
	npm: Record<string, number>;
	npm_weekly_total: number;
	wp: Record<string, WpPlugin>;
	activity: Activity[];
}

export interface Meta {
	schema: string;
	generated_at: string;
	generator: string;
	source: { repo: string; ref: string; sha: string | null; url: string };
	counts: Counts;
	history_window: { sinceDays: number; from: string | null; to: string | null; commits: number };
	live: MetaLive;
	next_rebuild_utc: string;
}

export interface VisualConfig {
	theme?: string;
	color_by?: string;
	show_icons?: boolean;
	icon_mode?: string;
	node_shapes?: boolean;
	min_label_zoom?: number;
	size_min?: number;
	size_max?: number;
	label_font_size?: number;
	anim_enabled?: boolean;
	hover_focus?: boolean;
	shape_map?: Record<string, string>;
	type_palette?: Record<string, string>;
	type_icon_map?: Record<string, string>;
	[key: string]: unknown;
}

export interface ToolEntry {
	slug: string;
	name: string;
}

export interface ToolGroup {
	label: string;
	count: number;
	tools: ToolEntry[];
}

export interface ToolsFile {
	schema: string;
	generated_at: string;
	total: number;
	groups: Record<string, ToolGroup>;
}

export interface HistoryDay {
	date: string;
	stars?: number | null;
	forks?: number | null;
	commits_week?: number | null;
	proposals?: number | null;
	skills?: number | null;
	packages?: number | null;
	toolkits?: number | null;
	tools?: number | null;
	npm_weekly?: number | null;
	wp_installs?: number | null;
	wp_downloads?: number | null;
}

export interface HistoryFile {
	schema: string;
	days: HistoryDay[];
}
