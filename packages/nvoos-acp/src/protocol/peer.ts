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

interface PendingOutgoing {
	resolve: (value: unknown) => void;
	reject: (reason: unknown) => void;
	cleanup: () => void;
}

interface InflightIncoming {
	controller: AbortController;
	cancelled: boolean;
}

function isRecord(value: unknown): value is Record<string, unknown> {
	return typeof value === 'object' && value !== null && !Array.isArray(value);
}

export class JsonRpcPeer {
	private nextId = 1;

	private readonly requestHandlers = new Map<string, RequestHandler>();

	private readonly notificationHandlers = new Map<string, NotificationHandler>();

	private readonly pendingOutgoing = new Map<JsonRpcId, PendingOutgoing>();

	private readonly inflightIncoming = new Map<JsonRpcId, InflightIncoming>();

	private closed = false;

	public constructor(private readonly options: PeerOptions) {
	}

	public registerRequestHandler(method: string, handler: RequestHandler): void {
		this.requestHandlers.set(method, handler);
	}

	public registerNotificationHandler(method: string, handler: NotificationHandler): void {
		this.notificationHandlers.set(method, handler);
	}

	/**
	 * Send a server→client request and resolve when the client answers.
	 */
	public request(
		method: string,
		params?: Record<string, unknown>,
		options: { signal?: AbortSignal; timeoutMs?: number } = {},
	): Promise<unknown> {
		if (this.closed) {
			return Promise.reject(new CancelledError('Connection closed'));
		}

		const id = `srv-${this.nextId++}`;

		return new Promise<unknown>((resolve, reject) => {
			const signal = options.signal;

			if (signal?.aborted) {
				reject(new CancelledError('Request cancelled'));
				return;
			}

			let timer: ReturnType<typeof setTimeout> | undefined;

			const cleanup = (): void => {
				if (timer) {
					clearTimeout(timer);
				}
				if (signal) {
					signal.removeEventListener('abort', onAbort);
				}
			};

			const onAbort = (): void => {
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

	public notify(method: string, params?: Record<string, unknown>): void {
		if (this.closed) {
			return;
		}
		const message: Record<string, unknown> = { jsonrpc: '2.0', method };
		if (params !== undefined) {
			message.params = params;
		}
		this.send(message);
	}

	public sendError(id: JsonRpcId, code: number, message: string, data?: unknown): void {
		const error: JsonRpcErrorObject = { code, message: redact(message) };
		if (data !== undefined) {
			error.data = data;
		}
		this.send({ jsonrpc: '2.0', id, error });
	}

	public sendParseError(): void {
		this.sendError(null, ErrorCodes.PARSE_ERROR, 'Parse error');
	}

	public handleMessage(message: unknown): void {
		if (this.closed) {
			return;
		}

		if (Array.isArray(message)) {
			this.sendError(null, ErrorCodes.INVALID_REQUEST, 'Invalid Request: batch requests are not supported');
			return;
		}

		if (!isRecord(message) || message.jsonrpc !== '2.0') {
			const id = isRecord(message) && isValidId(message.id) ? (message.id as JsonRpcId) : null;
			this.sendError(id, ErrorCodes.INVALID_REQUEST, 'Invalid Request: jsonrpc must be "2.0"');
			return;
		}

		const hasId = Object.prototype.hasOwnProperty.call(message, 'id');
		const rawId = hasId ? message.id : null;

		if (hasId && !isValidId(rawId)) {
			this.sendError(null, ErrorCodes.INVALID_REQUEST, 'Invalid Request: id must be a string, number or null');
			return;
		}

		const id = rawId as JsonRpcId;

		if (typeof message.method === 'string' && message.method !== '') {
			const params = isRecord(message.params) ? message.params : {};
			if (hasId) {
				this.handleRequest(id, message.method, params);
			} else {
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
	public close(): void {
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

	private handleRequest(id: JsonRpcId, method: string, params: Record<string, unknown>): void {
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
		const entry: InflightIncoming = { controller, cancelled: false };
		this.inflightIncoming.set(id, entry);

		const context: RequestContext = {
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
			} catch (error) {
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
				} else {
					this.options.onError?.(error);
					this.sendError(id, rpcError.code, rpcError.message);
				}
			} finally {
				if (this.inflightIncoming.get(id) === entry) {
					this.inflightIncoming.delete(id);
				}
			}
		})();
	}

	private handleNotification(method: string, params: Record<string, unknown>): void {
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

		const context: RequestContext = {
			requestId: null,
			signal: new AbortController().signal,
			isNotification: true,
		};

		void Promise.resolve()
			.then(() => handler(params, context))
			.catch((error: unknown) => {
				this.options.onError?.(error);
			});
	}

	private handleResponse(id: JsonRpcId, message: Record<string, unknown>): void {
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

	private cancelIncoming(id: JsonRpcId): void {
		const entry = this.inflightIncoming.get(id);

		if (!entry) {
			return;
		}

		entry.cancelled = true;
		entry.controller.abort();
	}

	private sendResult(id: JsonRpcId, result: unknown): void {
		this.send({ jsonrpc: '2.0', id, result });
	}

	private send(message: Record<string, unknown>): void {
		if (this.closed) {
			return;
		}
		try {
			this.options.write(encodeMessage(message));
		} catch (error) {
			this.options.onError?.(error);
		}
	}
}

function isValidId(value: unknown): value is JsonRpcId {
	return value === null || typeof value === 'string' || (typeof value === 'number' && Number.isFinite(value));
}
