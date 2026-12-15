// SPDX-License-Identifier: MIT
/**
 * @fileoverview JSON-RPC 2.0 / ACP error helpers.
 *
 * Defines the numeric error codes the adapter emits, the JsonRpcError and
 * CancelledError envelopes, and redaction-safe error normalisation helpers.
 */

import { redact } from '../log.js';

export const ErrorCodes = {
	PARSE_ERROR: -32700,
	INVALID_REQUEST: -32600,
	METHOD_NOT_FOUND: -32601,
	INVALID_PARAMS: -32602,
	INTERNAL_ERROR: -32603,
	AUTH_REQUIRED: -32000,
	NOT_FOUND: -32002,
	CANCELLED: -32800,
} as const;

export interface JsonRpcErrorObject {
	code: number;
	message: string;
	data?: unknown;
}

export class JsonRpcError extends Error {
	public readonly code: number;
	public readonly data?: unknown;

	public constructor(code: number, message: string, data?: unknown) {
		super(message);
		this.name = 'JsonRpcError';
		this.code = code;
		if (data !== undefined) {
			this.data = data;
		}
	}

	public toObject(): JsonRpcErrorObject {
		const out: JsonRpcErrorObject = { code: this.code, message: this.message };
		if (this.data !== undefined) {
			out.data = this.data;
		}
		return out;
	}
}

export class CancelledError extends JsonRpcError {
	public constructor(message = 'Request cancelled', data?: unknown) {
		super(ErrorCodes.CANCELLED, message, data);
		this.name = 'CancelledError';
	}
}

export function toJsonRpcError(error: unknown): JsonRpcError {
	if (error instanceof JsonRpcError) {
		return error;
	}
	if (error instanceof Error) {
		return new JsonRpcError(ErrorCodes.INTERNAL_ERROR, redact(error.message));
	}
	return new JsonRpcError(ErrorCodes.INTERNAL_ERROR, 'Internal error');
}

export function isAbortError(error: unknown): boolean {
	if (!(error instanceof Error)) {
		return false;
	}
	return error.name === 'AbortError' || error.message === 'The operation was aborted.' || error.message.includes('aborted');
}

export function isCancelledError(error: unknown): boolean {
	return error instanceof CancelledError || (error instanceof JsonRpcError && error.code === ErrorCodes.CANCELLED);
}
