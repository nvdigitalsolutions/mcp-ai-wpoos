/**
 * @fileoverview JSON-RPC 2.0 peer for the ACP stdio transport.
 *
 * Handles both directions: client→agent requests/notifications and
 * agent→client requests (e.g. `session/request_permission`). Incoming requests
 * receive an `AbortSignal` so `$/cancel_request` can abort the in-flight bridge
 * call and answer `-32800`. stdout is written through one `write` function and
 * always carries strict NDJSON.
 */
export type JsonRpcId = string | number | null;
export interface JsonRpcErrorObject {
    code: number;
    message: string;
    data?: unknown;
}
export interface RequestContext {
    requestId: JsonRpcId;
    signal: AbortSignal;
    isNotification: boolean;
}
export type RequestHandler = (params: Record<string, unknown>, context: RequestContext) => unknown | Promise<unknown>;
export type NotificationHandler = (params: Record<string, unknown>, context: RequestContext) => void | Promise<void>;
export interface PeerOptions {
    write: (message: string) => void;
    onError?: (error: unknown) => void;
}
export declare class JsonRpcPeer {
    private readonly options;
    private nextId;
    private readonly requestHandlers;
    private readonly notificationHandlers;
    private readonly pendingOutgoing;
    private readonly inflightIncoming;
    private closed;
    constructor(options: PeerOptions);
    registerRequestHandler(method: string, handler: RequestHandler): void;
    registerNotificationHandler(method: string, handler: NotificationHandler): void;
    /**
     * Send a server→client request and resolve when the client answers.
     */
    request(method: string, params?: Record<string, unknown>, options?: {
        signal?: AbortSignal;
        timeoutMs?: number;
    }): Promise<unknown>;
    notify(method: string, params?: Record<string, unknown>): void;
    sendError(id: JsonRpcId, code: number, message: string, data?: unknown): void;
    sendParseError(): void;
    handleMessage(message: unknown): void;
    /**
     * Abort every in-flight request and reject pending outgoing calls.
     */
    close(): void;
    private handleRequest;
    private handleNotification;
    private handleResponse;
    private cancelIncoming;
    private sendResult;
    private send;
}
