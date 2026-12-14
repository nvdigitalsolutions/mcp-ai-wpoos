// SPDX-License-Identifier: MIT
/**
 * @fileoverview Site URL validation and WordPress/Laravel backend detection.
 *
 * Normalises user-entered site URLs (HTTPS by default, loopback exceptions),
 * builds the versioned bridge base path, and detects whether a site speaks
 * the WordPress or Laravel ACP bridge.
 */
import { ErrorCodes, JsonRpcError } from '../protocol/errors.js';
import { BRIDGE_VERSION, PROTOCOL_VERSION, VERSION } from '../version.js';
export const BASE_PATHS = {
    wp: '/wp-json/mcp-ai/v1',
    laravel: '/api/v1',
};
const LOCAL_HOSTS = new Set(['localhost', '127.0.0.1', '::1', '[::1]']);
/**
 * Validate and normalise a site base URL.
 *
 * HTTPS is required except for loopback hosts (`localhost` / `127.0.0.1` /
 * `::1`), unless `allowInsecure` is explicitly set for development.
 */
export function normalizeSiteUrl(input, allowInsecure = false) {
    const trimmed = input.trim();
    if (trimmed === '') {
        return '';
    }
    let url;
    try {
        url = new URL(trimmed);
    }
    catch {
        throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, `Invalid site URL: ${trimmed}`);
    }
    if (url.protocol !== 'https:' && url.protocol !== 'http:') {
        throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, 'The site URL must use https:// (or http:// for localhost).');
    }
    if (url.protocol === 'http:') {
        const host = url.hostname.toLowerCase();
        if (!LOCAL_HOSTS.has(host) && !allowInsecure) {
            throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, `HTTPS is required for ${host}. Use --allow-insecure only for local development.`);
        }
    }
    if (url.username !== '' || url.password !== '') {
        throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, 'Credentials must not be embedded in the site URL.');
    }
    url.hash = '';
    url.search = '';
    let pathname = url.pathname.replace(/\/+$/, '');
    // Accept a pasted bridge base path and normalise it to the site root.
    for (const suffix of [BASE_PATHS.wp, BASE_PATHS.laravel]) {
        if (pathname.endsWith(suffix)) {
            pathname = pathname.slice(0, -suffix.length);
        }
    }
    pathname = pathname.replace(/\/+$/, '');
    return `${url.protocol}//${url.host}${pathname}`;
}
export function bridgeBaseUrl(siteUrl, backend) {
    return `${siteUrl}${BASE_PATHS[backend]}`;
}
export function inferBackendFromSiteUrl(siteUrl) {
    if (siteUrl.endsWith(BASE_PATHS.wp)) {
        return 'wp';
    }
    if (siteUrl.endsWith(BASE_PATHS.laravel)) {
        return 'laravel';
    }
    return undefined;
}
function defaultFetch() {
    const impl = globalThis.fetch;
    if (typeof impl !== 'function') {
        throw new JsonRpcError(ErrorCodes.INTERNAL_ERROR, 'This Node.js runtime has no global fetch (Node 18+ required).');
    }
    return impl;
}
async function probeBackend(fetchImpl, siteUrl, backend, token, timeoutMs) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeoutMs);
    try {
        const response = await fetchImpl(`${bridgeBaseUrl(siteUrl, backend)}/acp`, {
            method: 'POST',
            headers: {
                Authorization: `Bearer ${token}`,
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-NVoOS-Bridge-Version': String(BRIDGE_VERSION),
                'User-Agent': `nvoos-acp/${VERSION}`,
            },
            body: JSON.stringify({
                jsonrpc: '2.0',
                id: 'probe',
                method: 'initialize',
                params: { protocolVersion: PROTOCOL_VERSION },
            }),
            signal: controller.signal,
        });
        // Any answer other than 404 proves the route is mounted on that host;
        // 401/403 is "mounted but credential refused", which still identifies it.
        return response.status !== 404;
    }
    catch {
        return false;
    }
    finally {
        clearTimeout(timer);
    }
}
export async function detectBackend(options) {
    if (options.backend) {
        if (options.backend !== 'wp' && options.backend !== 'laravel') {
            throw new JsonRpcError(ErrorCodes.INVALID_PARAMS, `Invalid backend "${String(options.backend)}".`);
        }
        return options.backend;
    }
    const fetchImpl = options.fetchImpl ?? defaultFetch();
    const timeoutMs = options.timeoutMs && options.timeoutMs > 0 ? options.timeoutMs : 15000;
    // Distinguish "unreachable" from "both 404" for an actionable error.
    try {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), timeoutMs);
        try {
            // A cheap reachability check via the WordPress probe is folded in below;
            // a thrown fetch there is a network failure, not a 404.
            const response = await fetchImpl(`${bridgeBaseUrl(options.siteUrl, 'wp')}/acp`, {
                method: 'POST',
                headers: {
                    Authorization: `Bearer ${options.token}`,
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-NVoOS-Bridge-Version': String(BRIDGE_VERSION),
                    'User-Agent': `nvoos-acp/${VERSION}`,
                },
                body: JSON.stringify({
                    jsonrpc: '2.0',
                    id: 'probe-wp',
                    method: 'initialize',
                    params: { protocolVersion: PROTOCOL_VERSION },
                }),
                signal: controller.signal,
            });
            if (response.status !== 404) {
                return 'wp';
            }
        }
        catch (error) {
            throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, `Could not reach ${options.siteUrl}: ${error instanceof Error ? error.message : 'network error'}`);
        }
        finally {
            clearTimeout(timer);
        }
    }
    catch (error) {
        if (error instanceof JsonRpcError) {
            throw error;
        }
        throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, `Could not reach ${options.siteUrl}.`);
    }
    const laravel = await probeBackend(fetchImpl, options.siteUrl, 'laravel', options.token, timeoutMs);
    if (laravel) {
        return 'laravel';
    }
    throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, `No NV oOS ACP bridge was found at ${options.siteUrl} (checked /wp-json/mcp-ai/v1/acp and /api/v1/acp).`);
}
