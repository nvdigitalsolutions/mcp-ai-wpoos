/**
 * @package @nvdigitalsolutions/nvoos-content-graph-client
 * Typed, dependency-free REST client for the NV oOS Content Graph API
 * (namespace `nvoos-content-graph/v1`).
 *
 * No WordPress globals. Configure endpoints, headers (e.g. a bearer
 * credential), a fetch implementation, and credentials mode.
 */

let _config = {
	baseUrl: '',
	headers: {},
	fetch: null,
	credentials: 'same-origin',
};

/**
 * Configure the client.
 *
 * @param {{
 *   baseUrl?: string,
 *   headers?: Record<string,string>,
 *   fetch?: Function,
 *   credentials?: RequestCredentials
 * }} options
 */
export function configure(options) {
	options = options || {};
	if (typeof options.baseUrl === 'string') _config.baseUrl = options.baseUrl.replace(/\/+$/, '');
	if (options.headers) _config.headers = Object.assign({}, _config.headers, options.headers);
	if (typeof options.fetch === 'function') _config.fetch = options.fetch;
	if (options.credentials) _config.credentials = options.credentials;
}

function getFetch() {
	if (typeof _config.fetch === 'function') return _config.fetch;
	if (typeof globalThis !== 'undefined' && typeof globalThis.fetch === 'function') {
		return globalThis.fetch.bind(globalThis);
	}
	throw new Error('nvoos-content-graph-client: no fetch implementation. Pass configure({ fetch }).');
}

function buildUrl(path, query) {
	const base = _config.baseUrl + path;
	if (!query) return base;
	const params = Object.keys(query)
		.filter((k) => query[k] !== undefined && query[k] !== null && query[k] !== '')
		.map((k) => encodeURIComponent(k) + '=' + encodeURIComponent(query[k]))
		.join('&');
	if (!params) return base;
	return base + (base.indexOf('?') === -1 ? '?' : '&') + params;
}

async function request(method, path, options) {
	options = options || {};
	const url = buildUrl(path, options.query);
	const headers = Object.assign({ Accept: 'application/json' }, _config.headers, options.headers || {});
	let body;
	if (options.body && typeof options.body === 'object') {
		headers['Content-Type'] = 'application/json';
		body = JSON.stringify(options.body);
	} else {
		body = options.body;
	}
	const response = await getFetch()(url, {
		method,
		credentials: _config.credentials,
		headers,
		body,
	});
	const text = await response.text();
	let data = null;
	try {
		data = text ? JSON.parse(text) : null;
	} catch (e) {
		data = text;
	}
	if (!response.ok) {
		const error = new Error((data && (data.message || data.code)) || ('HTTP ' + response.status));
		error.status = response.status;
		error.data = data;
		throw error;
	}
	return data;
}

/** GET /graph — the full graph payload. */
export function getGraph() {
	return request('GET', '/graph');
}

/** GET /graph/visual-config — { visual, presets, height, max_nodes, views }. */
export function getVisualConfig() {
	return request('GET', '/graph/visual-config');
}

/** GET /nodes — paginated nodes. */
export function listNodes(query) {
	return request('GET', '/nodes', { query });
}

/** GET /nodes/{id} — a single node + neighbors. */
export function getNode(id) {
	return request('GET', '/nodes/' + encodeURIComponent(id));
}

/** GET /edges — paginated edges. */
export function listEdges(query) {
	return request('GET', '/edges', { query });
}

/** GET /search?q= — node search. */
export function search(query) {
	return request('GET', '/search', { query });
}

/** POST /retrieve — semantic retrieval ({ question, ... }). */
export function retrieve(body) {
	return request('POST', '/retrieve', { body });
}

/** GET /resolve?ref= — entity resolution. */
export function resolve(query) {
	return request('GET', '/resolve', { query });
}

export default {
	configure,
	getGraph,
	getVisualConfig,
	listNodes,
	getNode,
	listEdges,
	search,
	retrieve,
	resolve,
};
