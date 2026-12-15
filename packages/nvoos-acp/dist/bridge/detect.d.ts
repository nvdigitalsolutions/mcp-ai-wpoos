/**
 * @fileoverview Site URL validation and WordPress/Laravel backend detection.
 *
 * Normalises user-entered site URLs (HTTPS by default, loopback exceptions),
 * builds the versioned bridge base path, and detects whether a site speaks
 * the WordPress or Laravel ACP bridge.
 */
import type { Backend } from './types.js';
export declare const BASE_PATHS: Record<Backend, string>;
/**
 * Validate and normalise a site base URL.
 *
 * HTTPS is required except for loopback hosts (`localhost` / `127.0.0.1` /
 * `::1`), unless `allowInsecure` is explicitly set for development.
 */
export declare function normalizeSiteUrl(input: string, allowInsecure?: boolean): string;
export declare function bridgeBaseUrl(siteUrl: string, backend: Backend): string;
export declare function inferBackendFromSiteUrl(siteUrl: string): Backend | undefined;
export interface DetectOptions {
    siteUrl: string;
    token: string;
    backend?: Backend;
    fetchImpl?: typeof fetch;
    timeoutMs?: number;
}
export declare function detectBackend(options: DetectOptions): Promise<Backend>;
