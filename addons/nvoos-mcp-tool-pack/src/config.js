// SPDX-License-Identifier: MIT
/**
 * @fileoverview Environment configuration for the tool pack.
 *
 * Two decisions are deliberate and worth stating:
 *
 *   - **The token is required, always.** Not "required in production" — that
 *     gate is one forgotten environment variable away from serving an
 *     unauthenticated tool surface, and the failure is silent. A server with no
 *     token has no useful mode, so it refuses to start instead.
 *   - **The default bind is `127.0.0.1`.** The transport specification says a
 *     locally running server SHOULD bind only to loopback rather than every
 *     interface; the default is the safe value, and exposing the server is an
 *     explicit act.
 */

/** Default HTTP port. */
const DEFAULT_PORT = 3000;

/** Default bind address — loopback, per the transport specification. */
const DEFAULT_HOST = '127.0.0.1';

/** Default body cap: 1 MiB, comfortably above any tool argument we define. */
const DEFAULT_MAX_BODY_BYTES = 1024 * 1024;

/**
 * Read a positive integer, falling back when absent or nonsensical.
 *
 * @param {string|undefined} raw Raw value.
 * @param {number}           fallback Value to use when invalid.
 * @return {number} Parsed value.
 */
function positiveInt( raw, fallback ) {
	const parsed = Number.parseInt( raw ?? '', 10 );
	return Number.isFinite( parsed ) && parsed > 0 ? parsed : fallback;
}

/**
 * Read a boolean that defaults to true unless explicitly disabled.
 *
 * @param {string|undefined} raw Raw value.
 * @return {boolean} Parsed flag.
 */
function unlessDisabled( raw ) {
	return ! [ '0', 'false', 'no', 'off' ].includes( String( raw ?? '' ).toLowerCase() );
}

/**
 * Build the origins a browser is allowed to present.
 *
 * With no explicit allow-list, the only origins accepted are the loopback
 * forms of the port we actually bound. A browser at `https://evil.example`
 * cannot produce any of them, which is the whole point: the `Origin` check
 * exists to defeat DNS rebinding, not to authenticate clients.
 *
 * @param {string|undefined} raw  Comma-separated `MCP_TOOLPACK_ALLOWED_ORIGINS`.
 * @param {string}           host Bound host.
 * @param {number}           port Bound port.
 * @return {string[]} Lower-cased origins.
 */
function readAllowedOrigins( raw, host, port ) {
	const configured = String( raw ?? '' )
		.split( ',' )
		.map( ( entry ) => entry.trim().toLowerCase() )
		.filter( ( entry ) => '' !== entry );

	if ( configured.length > 0 ) {
		return configured;
	}

	// A non-loopback bind has no default origin: an operator who exposes the
	// server chooses the origins it may be reached from.
	if ( ! [ '127.0.0.1', 'localhost', '::1' ].includes( host ) ) {
		return [];
	}

	return [
		`http://127.0.0.1:${ port }`,
		`http://localhost:${ port }`,
		`http://[::1]:${ port }`,
	];
}

/**
 * Read configuration from an environment map.
 *
 * @param {Record<string, string|undefined>} [env] Environment.
 * @return {object} Config.
 */
export function loadConfig( env = process.env ) {
	const port = positiveInt( env.PORT, DEFAULT_PORT );
	const host = env.HOST ?? DEFAULT_HOST;

	return {
		port,
		host,
		token: env.MCP_TOOLPACK_TOKEN ?? '',
		previousToken: env.MCP_TOOLPACK_TOKEN_PREVIOUS ?? '',
		allowedOrigins: readAllowedOrigins( env.MCP_TOOLPACK_ALLOWED_ORIGINS, host, port ),
		maxBodyBytes: positiveInt( env.MCP_TOOLPACK_MAX_BODY_BYTES, DEFAULT_MAX_BODY_BYTES ),
		allowLegacy: unlessDisabled( env.MCP_TOOLPACK_ALLOW_LEGACY ),
		logLevel: env.LOG_LEVEL ?? 'info',
	};
}

/**
 * Fail fast when the process cannot serve safely.
 *
 * @param {object} config Loaded config.
 * @return {void}
 * @throws {Error} When no token is configured.
 */
export function assertStartable( config ) {
	if ( '' === config.token ) {
		throw new Error(
			'MCP_TOOLPACK_TOKEN is required — refusing to start an unauthenticated tool surface.'
		);
	}
}
