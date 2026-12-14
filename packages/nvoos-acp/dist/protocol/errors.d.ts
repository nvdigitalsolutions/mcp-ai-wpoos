/**
 * @fileoverview JSON-RPC 2.0 / ACP error helpers.
 *
 * Defines the numeric error codes the adapter emits, the JsonRpcError and
 * CancelledError envelopes, and redaction-safe error normalisation helpers.
 */
export declare const ErrorCodes: {
    readonly PARSE_ERROR: -32700;
    readonly INVALID_REQUEST: -32600;
    readonly METHOD_NOT_FOUND: -32601;
    readonly INVALID_PARAMS: -32602;
    readonly INTERNAL_ERROR: -32603;
    readonly AUTH_REQUIRED: -32000;
    readonly NOT_FOUND: -32002;
    readonly CANCELLED: -32800;
};
export interface JsonRpcErrorObject {
    code: number;
    message: string;
    data?: unknown;
}
export declare class JsonRpcError extends Error {
    readonly code: number;
    readonly data?: unknown;
    constructor(code: number, message: string, data?: unknown);
    toObject(): JsonRpcErrorObject;
}
export declare class CancelledError extends JsonRpcError {
    constructor(message?: string, data?: unknown);
}
export declare function toJsonRpcError(error: unknown): JsonRpcError;
export declare function isAbortError(error: unknown): boolean;
export declare function isCancelledError(error: unknown): boolean;
