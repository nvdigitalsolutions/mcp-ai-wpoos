/**
 * @package @nvdigitalsolutions/nvoos-content-graph-client
 */

export interface ContentGraphConfig {
	/** Base URL to the REST namespace, e.g. `https://site/wp-json/nvoos-content-graph/v1`. */
	baseUrl?: string;
	headers?: Record<string, string>;
	fetch?: typeof fetch;
	credentials?: RequestCredentials;
}

export interface VisualConfig {
	theme?: string;
	color_by?: string;
	views?: Record<string, { label: string; layout: string; color_by: string }>;
	[key: string]: unknown;
}

export interface VisualConfigResponse {
	visual: VisualConfig;
	presets: Record<string, unknown>;
	height: string;
	max_nodes: number;
}

export interface NodeRecord {
	node_id: string;
	label: string;
	type: string;
	degree?: number;
	community_id?: string;
	url?: string;
	properties?: unknown;
	[key: string]: unknown;
}

export interface EdgeRecord {
	id: number | string;
	source_node_id: string;
	target_node_id: string;
	relation: string;
	confidence?: number;
	[key: string]: unknown;
}

export function configure(options: ContentGraphConfig): void;
export function getGraph(): Promise<Record<string, unknown>>;
export function getVisualConfig(): Promise<VisualConfigResponse>;
export function listNodes(query?: { per_page?: number; page?: number; type?: string; [key: string]: unknown }): Promise<NodeRecord[]>;
export function getNode(id: string): Promise<{ node: NodeRecord; neighbors: unknown[] }>;
export function listEdges(query?: { per_page?: number; page?: number; [key: string]: unknown }): Promise<EdgeRecord[]>;
export function search(query: { q: string; [key: string]: unknown }): Promise<unknown>;
export function retrieve(body: { question: string; [key: string]: unknown }): Promise<unknown>;
export function resolve(query: { ref: string; [key: string]: unknown }): Promise<unknown>;

declare const defaultExport: {
	configure: typeof configure;
	getGraph: typeof getGraph;
	getVisualConfig: typeof getVisualConfig;
	listNodes: typeof listNodes;
	getNode: typeof getNode;
	listEdges: typeof listEdges;
	search: typeof search;
	retrieve: typeof retrieve;
	resolve: typeof resolve;
};
export default defaultExport;
