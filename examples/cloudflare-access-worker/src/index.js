// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Cloudflare Worker front door for the NV oOS MCP Gateway's
 * private plane.
 *
 * Cloudflare Access authenticates a request before this Worker runs; the
 * Worker forwards the signed `Cf-Access-Jwt-Assertion` header to the public
 * gateway, which verifies it and maps the caller to `access:<sub>` or
 * `access:svc:<client-id>`. The Worker never parses or trusts the token, and
 * it never reads the unsigned `Cf-Access-Authenticated-User-Email` header.
 *
 * Deployment is deliberately credential-free: paste this file into the
 * Cloudflare dashboard's Worker editor (Workers & Pages -> the Worker ->
 * Quick Edit) after adding the private hostname as a Worker Custom Domain.
 * No Wrangler configuration or write API token is required.
 */

const DEFAULT_UPSTREAM = 'https://mcp.nvoos.pro';
const BODYLESS_METHODS = new Set( [ 'GET', 'HEAD' ] );

/**
 * Forward one request to the public gateway, preserving the Access assertion.
 *
 * Exported for tests: `fetchImpl` and `upstreamOrigin` are injectable so the
 * suite can assert header handling without a network call or the Workers
 * runtime.
 *
 * @param {Request} request Incoming request from Cloudflare Access.
 * @param {object}  [options] Injection points.
 * @param {Function} [options.fetchImpl] Fetch implementation.
 * @param {string}  [options.upstreamOrigin] Gateway origin.
 * @return {Promise<Response>} The gateway response, streamed through.
 */
export async function handleRequest(
	request,
	{ fetchImpl = fetch, upstreamOrigin = DEFAULT_UPSTREAM } = {}
) {
	const assertion = request.headers.get( 'cf-access-jwt-assertion' );

	// Fail closed if the Access application is removed by mistake: an
	// unauthenticated request must never reach the public origin.
	if ( ! assertion ) {
		return new Response( 'Access required', { status: 401 } );
	}

	const upstream = new URL( request.url );
	const target = new URL( upstreamOrigin );
	upstream.protocol = target.protocol;
	upstream.host = target.host;

	const headers = new Headers( request.headers );
	// Host and Content-Length are derived from the new URL and body; forwarding
	// them produces an invalid subrequest. The Access cookie is unnecessary on
	// the public origin and must not leak there.
	headers.delete( 'host' );
	headers.delete( 'content-length' );
	headers.delete( 'cookie' );

	const response = await fetchImpl( upstream.toString(), {
		method: request.method,
		headers,
		body: BODYLESS_METHODS.has( request.method ) ? undefined : request.body,
		redirect: 'manual',
	} );

	// Stream the body: a tool call can be long and must not be buffered here.
	return new Response( response.body, response );
}

export default {
	/**
	 * Worker entry point.
	 *
	 * @param {Request} request Incoming request.
	 * @return {Promise<Response>} Proxied response.
	 */
	fetch( request ) {
		return handleRequest( request );
	},
};
