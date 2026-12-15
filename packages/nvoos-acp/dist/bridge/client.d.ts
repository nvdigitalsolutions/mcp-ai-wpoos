/**
 * @fileoverview Private NV oOS ACP bridge client (contract v1).
 *
 * Speaks the three host endpoints: unary JSON-RPC (`POST <base>/acp`), the SSE
 * prompt stream (`POST <base>/acp/prompt`), and permission resolution
 * (`POST <base>/acp/permission`). Every request carries the bearer credential
 * and `X-NVoOS-Bridge-Version: 1`.
 */
import type { Backend, InitializeParams, PermissionRequestEvent, RequestPermissionOutcome } from './types.js';
export interface BridgeClientOptions {
    siteUrl: string;
    token: string;
    backend?: Backend;
    allowInsecure?: boolean;
    fetchImpl?: typeof fetch;
    timeoutMs?: number;
}
interface UnaryOptions {
    signal?: AbortSignal;
    timeoutMs?: number;
}
export interface PromptStreamCallbacks {
    signal?: AbortSignal;
    onUpdate?: (update: Record<string, unknown>) => void;
    onPermission?: (event: PermissionRequestEvent) => Promise<RequestPermissionOutcome> | RequestPermissionOutcome;
}
export declare class NvOosBridgeClient {
    private backend;
    private rpcId;
    private readonly siteUrl;
    private readonly token;
    private readonly fetchImpl;
    private readonly timeoutMs;
    constructor(options: BridgeClientOptions);
    ensureBackend(): Promise<Backend>;
    getBackend(): Backend | undefined;
    getSiteUrl(): string;
    initialize(params?: InitializeParams): Promise<Record<string, unknown>>;
    unary(method: string, params?: Record<string, unknown>, options?: UnaryOptions): Promise<unknown>;
    permission(sessionId: string, requestId: string, outcome: RequestPermissionOutcome, options?: UnaryOptions): Promise<{
        ok: boolean;
    }>;
    cancel(sessionId: string, options?: UnaryOptions): Promise<unknown>;
    /**
     * Run one streaming prompt turn and resolve with its stop reason.
     */
    promptStream(params: {
        sessionId: string;
        prompt: unknown[];
    }, callbacks?: PromptStreamCallbacks): Promise<{
        stopReason: string;
    }>;
    private headers;
}
export {};
