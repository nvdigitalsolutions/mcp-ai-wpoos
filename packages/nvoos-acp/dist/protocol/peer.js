// SPDX-License-Identifier: MIT
/**
 * @fileoverview JSON-RPC 2.0 peer for the ACP stdio transport.
 *
 * Handles both directions: client→agent requests/notifications and
 * agent→client requests (e.g. `session/request_permission`). Incoming requests
 * receive an `AbortSignal` so `$/cancel_request` can abort the in-flight bridge
 * call and answer `-32800`. stdout is written through one `write` function and
 * always carries strict NDJSON.
 */
import { CancelledError, ErrorCodes, JsonRpcError, toJsonRpcError } from './errors.js';
import { encodeMessage } from './ndjson.js';
import { redact } from '../log.js';
function isRecord(value) {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
export class JsonRpcPeer {
    options;
    nextId = 1;
    requestHandlers = new Map();
    notificationHandlers = new Map();
    pendingOutgoing = new Map();
    inflightIncoming = new Map();
    closed = false;
    constructor(options) {
        this.options = options;
    }
    registerRequestHandler(method, handler) {
        this.requestHandlers.set(method, handler);
    }
    registerNotificationHandler(method, handler) {
        this.notificationHandlers.set(method, handler);
    }
    /**
     * Send a server→client request and resolve when the client answers.
     */
    request(method, params, options = {}) {
        if (this.closed) {
            return Promise.reject(new CancelledError('Connection closed'));
        }
        const id = `srv-${this.nextId++}`;
        return new Promise((resolve, reject) => {
            const signal = options.signal;
            if (signal?.aborted) {
                reject(new CancelledError('Request cancelled'));
                return;
            }
            let timer;
            const cleanup = () => {
                if (timer) {
                    clearTimeout(timer);
                }
                if (signal) {
                    signal.removeEventListener('abort', onAbort);
                }
            };
            const onAbort = () => {
                if (!this.pendingOutgoing.has(id)) {
                    return;
                }
                this.pendingOutgoing.delete(id);
                cleanup();
                reject(new CancelledError('Request cancelled'));
            };
            if (options.timeoutMs && options.timeoutMs > 0) {
                timer = setTimeout(() => {
                    if (!this.pendingOutgoing.has(id)) {
                        return;
                    }
                    this.pendingOutgoing.delete(id);
                    cleanup();
                    reject(new JsonRpcError(ErrorCodes.AUTH_REQUIRED, 'Request timed out'));
                }, options.timeoutMs);
            }
            signal?.addEventListener('abort', onAbort, { once: true });
            this.pendingOutgoing.set(id, { resolve, reject, cleanup });
            this.send({ jsonrpc: '2.0', id, method, params: params ?? {} });
        });
    }
    notify(method, params) {
        if (this.closed) {
            return;
        }
        const message = { jsonrpc: '2.0', method };
        if (params !== undefined) {
            message.params = params;
        }
        this.send(message);
    }
    sendError(id, code, message, data) {
        const error = { code, message: redact(message) };
        if (data !== undefined) {
            error.data = data;
        }
        this.send({ jsonrpc: '2.0', id, error });
    }
    sendParseError() {
        this.sendError(null, ErrorCodes.PARSE_ERROR, 'Parse error');
    }
    handleMessage(message) {
        if (this.closed) {
            return;
        }
        if (Array.isArray(message)) {
            this.sendError(null, ErrorCodes.INVALID_REQUEST, 'Invalid Request: batch requests are not supported');
            return;
        }
        if (!isRecord(message) || message.jsonrpc !== '2.0') {
            const id = isRecord(message) && isValidId(message.id) ? message.id : null;
            this.sendError(id, ErrorCodes.INVALID_REQUEST, 'Invalid Request: jsonrpc must be "2.0"');
            return;
        }
        const hasId = Object.prototype.hasOwnProperty.call(message, 'id');
        const rawId = hasId ? message.id : null;
        if (hasId && !isValidId(rawId)) {
            this.sendError(null, ErrorCodes.INVALID_REQUEST, 'Invalid Request: id must be a string, number or null');
            return;
        }
        const id = rawId;
        if (typeof message.method === 'string' && message.method !== '') {
            const params = isRecord(message.params) ? message.params : {};
            if (hasId) {
                this.handleRequest(id, message.method, params);
            }
            else {
                this.handleNotification(message.method, params);
            }
            return;
        }
        if (hasId && (Object.prototype.hasOwnProperty.call(message, 'result') || Object.prototype.hasOwnProperty.call(message, 'error'))) {
            this.handleResponse(id, message);
            return;
        }
        if (hasId) {
            this.sendError(id, ErrorCodes.INVALID_REQUEST, 'Invalid Request: method is required');
        }
    }
    /**
     * Abort every in-flight request and reject pending outgoing calls.
     */
    close() {
        if (this.closed) {
            return;
        }
        this.closed = true;
        for (const entry of this.inflightIncoming.values()) {
            entry.cancelled = true;
            entry.controller.abort();
        }
        this.inflightIncoming.clear();
        for (const [id, pending] of this.pendingOutgoing) {
            this.pendingOutgoing.delete(id);
            pending.cleanup();
            pending.reject(new CancelledError('Connection closed'));
        }
    }
    handleRequest(id, method, params) {
        if (method === '$/cancel_request') {
            const target = params.id;
            if (typeof target === 'string' || typeof target === 'number') {
                this.cancelIncoming(target);
            }
            this.sendResult(id, {});
            return;
        }
        const handler = this.requestHandlers.get(method);
        if (!handler) {
            this.sendError(id, ErrorCodes.METHOD_NOT_FOUND, `Method not found: ${method}`);
            return;
        }
        const controller = new AbortController();
        const entry = { controller, cancelled: false };
        this.inflightIncoming.set(id, entry);
        const context = {
            requestId: id,
            signal: controller.signal,
            isNotification: false,
        };
        void (async () => {
            try {
                const result = await handler(params, context);
                const current = this.inflightIncoming.get(id);
                if (entry.cancelled || controller.signal.aborted) {
                    this.sendError(id, ErrorCodes.CANCELLED, 'Request cancelled');
                    return;
                }
                if (this.closed) {
                    return;
                }
                this.sendResult(id, result === undefined ? {} : result);
            }
            catch (error) {
                if (entry.cancelled || controller.signal.aborted) {
                    this.sendError(id, ErrorCodes.CANCELLED, 'Request cancelled');
                    return;
                }
                if (this.closed) {
                    return;
                }
                const rpcError = toJsonRpcError(error);
                if (error instanceof JsonRpcError) {
                    this.sendError(id, error.code, error.message, error.data);
                }
                else {
                    this.options.onError?.(error);
                    this.sendError(id, rpcError.code, rpcError.message);
                }
            }
            finally {
                if (this.inflightIncoming.get(id) === entry) {
                    this.inflightIncoming.delete(id);
                }
            }
        })();
    }
    handleNotification(method, params) {
        if (method === '$/cancel_request') {
            const target = params.id;
            if (typeof target === 'string' || typeof target === 'number') {
                this.cancelIncoming(target);
            }
            return;
        }
        const handler = this.notificationHandlers.get(method);
        if (!handler) {
            return;
        }
        const context = {
            requestId: null,
            signal: new AbortController().signal,
            isNotification: true,
        };
        void Promise.resolve()
            .then(() => handler(params, context))
            .catch((error) => {
            this.options.onError?.(error);
        });
    }
    handleResponse(id, message) {
        const pending = this.pendingOutgoing.get(id);
        if (!pending) {
            return;
        }
        this.pendingOutgoing.delete(id);
        pending.cleanup();
        if (isRecord(message.error)) {
            const code = typeof message.error.code === 'number' ? message.error.code : ErrorCodes.INTERNAL_ERROR;
            const text = typeof message.error.message === 'string' ? message.error.message : 'Client returned an error';
            if (code === ErrorCodes.CANCELLED) {
                pending.reject(new CancelledError(text, message.error.data));
                return;
            }
            pending.reject(new JsonRpcError(code, text, message.error.data));
            return;
        }
        pending.resolve(Object.prototype.hasOwnProperty.call(message, 'result') ? message.result : {});
    }
    cancelIncoming(id) {
        const entry = this.inflightIncoming.get(id);
        if (!entry) {
            return;
        }
        entry.cancelled = true;
        entry.controller.abort();
    }
    sendResult(id, result) {
        this.send({ jsonrpc: '2.0', id, result });
    }
    send(message) {
        if (this.closed) {
            return;
        }
        try {
            this.options.write(encodeMessage(message));
        }
        catch (error) {
            this.options.onError?.(error);
        }
    }
}
function isValidId(value) {
    return value === null || typeof value === 'string' || (typeof value === 'number' && Number.isFinite(value));
}
