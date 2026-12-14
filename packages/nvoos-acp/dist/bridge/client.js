// SPDX-License-Identifier: MIT
/**
 * @fileoverview Private NV oOS ACP bridge client (contract v1).
 *
 * Speaks the three host endpoints: unary JSON-RPC (`POST <base>/acp`), the SSE
 * prompt stream (`POST <base>/acp/prompt`), and permission resolution
 * (`POST <base>/acp/permission`). Every request carries the bearer credential
 * and `X-NVoOS-Bridge-Version: 1`.
 */
import { log, redact } from '../log.js';
import { CancelledError, ErrorCodes, JsonRpcError, isAbortError } from '../protocol/errors.js';
import { BRIDGE_VERSION, PROTOCOL_VERSION, VERSION } from '../version.js';
import { bridgeBaseUrl, detectBackend, normalizeSiteUrl } from './detect.js';
function isRecord(value) {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
function asString(value) {
    return typeof value === 'string' ? value : undefined;
}
function asNumber(value, fallback) {
    return typeof value === 'number' && Number.isFinite(value) ? value : fallback;
}
/**
 * Combine an optional caller signal with an optional request timeout.
 */
function combinedSignal(signal, timeoutMs) {
    if (!timeoutMs || timeoutMs <= 0) {
        return { signal, cleanup: () => undefined };
    }
    const controller = new AbortController();
    const onAbort = () => controller.abort();
    signal?.addEventListener('abort', onAbort, { once: true });
    const timer = setTimeout(() => controller.abort(), timeoutMs);
    return {
        signal: controller.signal,
        cleanup: () => {
            clearTimeout(timer);
            signal?.removeEventListener('abort', onAbort);
        },
    };
}
function transportError(error, siteUrl) {
    if (error instanceof JsonRpcError) {
        return error;
    }
    if (isAbortError(error)) {
        return new CancelledError('Request cancelled');
    }
    const message = error instanceof Error ? redact(error.message) : 'network error';
    return new JsonRpcError(ErrorCodes.AUTH_REQUIRED, `Could not reach ${siteUrl}: ${message}`);
}
function mapHttpError(status, parsed, fallbackText) {
    if (isRecord(parsed) && isRecord(parsed.error)) {
        const code = asNumber(parsed.error.code, ErrorCodes.INTERNAL_ERROR);
        const message = asString(parsed.error.message) ?? `Host error (HTTP ${status}).`;
        return new JsonRpcError(code, message, parsed.error.data);
    }
    if (status === 404) {
        if (isRecord(parsed) && parsed.code === 'acp_disabled') {
            return new JsonRpcError(ErrorCodes.AUTH_REQUIRED, 'ACP is disabled on this host. Enable "Enable ACP Server" (enable_acp_server) on the site.');
        }
        return new JsonRpcError(ErrorCodes.AUTH_REQUIRED, 'ACP bridge endpoint was not found on this host (HTTP 404).');
    }
    if (status === 401 || status === 403) {
        const detail = isRecord(parsed) && typeof parsed.message === 'string' ? ` ${parsed.message}` : '';
        return new JsonRpcError(ErrorCodes.AUTH_REQUIRED, `Authentication failed (HTTP ${status}). Check the NV oOS credential.${detail}`);
    }
    if (status === 429) {
        const detail = isRecord(parsed) && typeof parsed.message === 'string' ? parsed.message : fallbackText;
        return new JsonRpcError(ErrorCodes.AUTH_REQUIRED, `Host rate limit: ${detail || 'Too many requests.'}`);
    }
    const message = isRecord(parsed) && typeof parsed.message === 'string'
        ? parsed.message
        : fallbackText.trim() !== ''
            ? fallbackText.trim().slice(0, 200)
            : `Host error (HTTP ${status}).`;
    return new JsonRpcError(ErrorCodes.INTERNAL_ERROR, `Host error (HTTP ${status}): ${message}`);
}
function isOutcome(value) {
    if (!isRecord(value) || typeof value.outcome !== 'string') {
        return false;
    }
    if (value.outcome === 'cancelled') {
        return true;
    }
    return value.outcome === 'selected' && typeof value.optionId === 'string' && value.optionId !== '';
}
export class NvOosBridgeClient {
    backend;
    rpcId = 1;
    siteUrl;
    token;
    fetchImpl;
    timeoutMs;
    constructor(options) {
        this.siteUrl = normalizeSiteUrl(options.siteUrl, Boolean(options.allowInsecure));
        this.token = options.token;
        this.backend = options.backend;
        this.timeoutMs = options.timeoutMs && options.timeoutMs > 0 ? options.timeoutMs : 30000;
        const impl = options.fetchImpl ?? ((input, init) => globalThis.fetch(input, init));
        if (typeof globalThis.fetch !== 'function' && !options.fetchImpl) {
            throw new JsonRpcError(ErrorCodes.INTERNAL_ERROR, 'This Node.js runtime has no global fetch (Node 18+ required).');
        }
        this.fetchImpl = impl;
    }
    async ensureBackend() {
        if (this.backend) {
            return this.backend;
        }
        const detected = await detectBackend({
            siteUrl: this.siteUrl,
            token: this.token,
            backend: this.backend,
            fetchImpl: this.fetchImpl,
            timeoutMs: Math.min(this.timeoutMs, 15000),
        });
        this.backend = detected;
        return detected;
    }
    getBackend() {
        return this.backend;
    }
    getSiteUrl() {
        return this.siteUrl;
    }
    async initialize(params = {}) {
        const result = await this.unary('initialize', {
            protocolVersion: params.protocolVersion ?? PROTOCOL_VERSION,
            clientCapabilities: params.clientCapabilities ?? {},
            clientInfo: params.clientInfo ?? { name: 'nvoos-acp', version: VERSION },
        });
        return isRecord(result) ? result : {};
    }
    async unary(method, params = {}, options = {}) {
        const backend = await this.ensureBackend();
        const base = bridgeBaseUrl(this.siteUrl, backend);
        const timeoutMs = options.timeoutMs ?? this.timeoutMs;
        const { signal, cleanup } = combinedSignal(options.signal, timeoutMs);
        try {
            let response;
            try {
                response = await this.fetchImpl(`${base}/acp`, {
                    method: 'POST',
                    headers: this.headers('application/json'),
                    body: JSON.stringify({
                        jsonrpc: '2.0',
                        id: `acp-${this.rpcId++}`,
                        method,
                        params,
                    }),
                    signal,
                });
            }
            catch (error) {
                throw transportError(error, this.siteUrl);
            }
            const text = await response.text();
            let parsed;
            try {
                parsed = text.trim() === '' ? undefined : JSON.parse(text);
            }
            catch {
                parsed = undefined;
            }
            if (response.status === 204) {
                return null;
            }
            if (!response.ok) {
                throw mapHttpError(response.status, parsed, text);
            }
            if (!isRecord(parsed)) {
                throw new JsonRpcError(ErrorCodes.INTERNAL_ERROR, 'Host returned an invalid JSON-RPC response.');
            }
            if (isRecord(parsed.error)) {
                const code = asNumber(parsed.error.code, ErrorCodes.INTERNAL_ERROR);
                const message = asString(parsed.error.message) ?? 'Host returned an error.';
                throw new JsonRpcError(code, message, parsed.error.data);
            }
            if (Object.prototype.hasOwnProperty.call(parsed, 'result')) {
                return parsed.result;
            }
            throw new JsonRpcError(ErrorCodes.INTERNAL_ERROR, 'Host response did not contain a result.');
        }
        finally {
            cleanup();
        }
    }
    async permission(sessionId, requestId, outcome, options = {}) {
        const backend = await this.ensureBackend();
        const base = bridgeBaseUrl(this.siteUrl, backend);
        const { signal, cleanup } = combinedSignal(options.signal, options.timeoutMs ?? this.timeoutMs);
        try {
            let response;
            try {
                response = await this.fetchImpl(`${base}/acp/permission`, {
                    method: 'POST',
                    headers: this.headers('application/json'),
                    body: JSON.stringify({ sessionId, requestId, outcome }),
                    signal,
                });
            }
            catch (error) {
                throw transportError(error, this.siteUrl);
            }
            const text = await response.text();
            let parsed;
            try {
                parsed = text.trim() === '' ? undefined : JSON.parse(text);
            }
            catch {
                parsed = undefined;
            }
            if (!response.ok) {
                throw mapHttpError(response.status, parsed, text);
            }
            if (isRecord(parsed) && parsed.ok === false) {
                throw mapHttpError(response.status, parsed, text);
            }
            return { ok: true };
        }
        finally {
            cleanup();
        }
    }
    async cancel(sessionId, options = {}) {
        return this.unary('session/cancel', { sessionId }, { timeoutMs: 5000, ...options });
    }
    /**
     * Run one streaming prompt turn and resolve with its stop reason.
     */
    async promptStream(params, callbacks = {}) {
        const backend = await this.ensureBackend();
        const base = bridgeBaseUrl(this.siteUrl, backend);
        const sessionId = params.sessionId;
        const signal = callbacks.signal;
        if (signal?.aborted) {
            throw new CancelledError('Request cancelled');
        }
        let response;
        try {
            response = await this.fetchImpl(`${base}/acp/prompt`, {
                method: 'POST',
                headers: this.headers('text/event-stream'),
                body: JSON.stringify({ sessionId, prompt: params.prompt }),
                signal,
            });
        }
        catch (error) {
            throw transportError(error, this.siteUrl);
        }
        const contentType = response.headers.get('content-type') ?? '';
        if (!response.ok) {
            const text = await response.text();
            let parsed;
            try {
                parsed = text.trim() === '' ? undefined : JSON.parse(text);
            }
            catch {
                parsed = undefined;
            }
            throw mapHttpError(response.status, parsed, text);
        }
        if (!contentType.toLowerCase().includes('text/event-stream')) {
            const text = await response.text();
            let parsed;
            try {
                parsed = text.trim() === '' ? undefined : JSON.parse(text);
            }
            catch {
                parsed = undefined;
            }
            if (isRecord(parsed) && isRecord(parsed.error)) {
                throw new JsonRpcError(asNumber(parsed.error.code, ErrorCodes.INTERNAL_ERROR), asString(parsed.error.message) ?? 'Host rejected the prompt.', parsed.error.data);
            }
            throw new JsonRpcError(ErrorCodes.INTERNAL_ERROR, 'Host did not return an event stream for the prompt turn.');
        }
        if (!response.body) {
            throw new JsonRpcError(ErrorCodes.INTERNAL_ERROR, 'Host returned an empty prompt stream.');
        }
        const decoder = new TextDecoder();
        let buffer = '';
        let stopReason;
        let streamError;
        let finished = false;
        const processBlock = async (rawBlock) => {
            const lines = rawBlock.split(/\r?\n/);
            let event = 'message';
            const dataLines = [];
            for (const rawLine of lines) {
                if (rawLine === '' || rawLine.startsWith(':')) {
                    continue;
                }
                const colon = rawLine.indexOf(':');
                const field = colon === -1 ? rawLine : rawLine.slice(0, colon);
                let value = colon === -1 ? '' : rawLine.slice(colon + 1);
                if (value.startsWith(' ')) {
                    value = value.slice(1);
                }
                if (field === 'event') {
                    event = value;
                }
                else if (field === 'data') {
                    dataLines.push(value);
                }
            }
            if (dataLines.length === 0) {
                return false;
            }
            let payload;
            try {
                payload = JSON.parse(dataLines.join('\n'));
            }
            catch {
                log.debug('Ignoring malformed SSE data frame from host.');
                return false;
            }
            if (event === 'update') {
                if (isRecord(payload)) {
                    callbacks.onUpdate?.(payload);
                }
                return false;
            }
            if (event === 'permission') {
                if (!isRecord(payload) || typeof payload.requestId !== 'string' || !isRecord(payload.toolCall)) {
                    return false;
                }
                const options = [];
                if (Array.isArray(payload.options)) {
                    for (const option of payload.options) {
                        if (isRecord(option) && typeof option.optionId === 'string' && option.optionId !== '') {
                            const clean = { optionId: option.optionId };
                            if (typeof option.name === 'string') {
                                clean.name = option.name;
                            }
                            if (typeof option.kind === 'string') {
                                clean.kind = option.kind;
                            }
                            options.push(clean);
                        }
                    }
                }
                const eventPayload = {
                    requestId: payload.requestId,
                    toolCall: payload.toolCall,
                    options,
                };
                let outcome = { outcome: 'cancelled' };
                try {
                    const answer = callbacks.onPermission
                        ? await callbacks.onPermission(eventPayload)
                        : { outcome: 'cancelled' };
                    outcome = isOutcome(answer) ? answer : { outcome: 'cancelled' };
                    if (outcome.outcome === 'selected') {
                        const selectedId = outcome.optionId;
                        if (!options.some((option) => option.optionId === selectedId)) {
                            outcome = { outcome: 'cancelled' };
                        }
                    }
                }
                catch (error) {
                    log.debug('Permission request failed; failing closed:', error);
                    outcome = { outcome: 'cancelled' };
                }
                try {
                    await this.permission(sessionId, eventPayload.requestId, outcome);
                }
                catch (error) {
                    log.debug('Could not post the permission answer:', error);
                }
                return false;
            }
            if (event === 'done') {
                stopReason = isRecord(payload) && typeof payload.stopReason === 'string' ? payload.stopReason : 'end_turn';
                return true;
            }
            if (event === 'error') {
                const code = isRecord(payload) && typeof payload.code === 'number' ? payload.code : ErrorCodes.INTERNAL_ERROR;
                const message = isRecord(payload) && typeof payload.message === 'string' ? payload.message : 'Host reported an error.';
                streamError = new JsonRpcError(code, message, isRecord(payload) ? payload.data : undefined);
                return true;
            }
            return false;
        };
        const processBuffer = async () => {
            let match = /\r?\n\r?\n/.exec(buffer);
            while (match) {
                const block = buffer.slice(0, match.index);
                buffer = buffer.slice(match.index + match[0].length);
                if (await processBlock(block)) {
                    return true;
                }
                match = /\r?\n\r?\n/.exec(buffer);
            }
            return false;
        };
        const reader = response.body.getReader();
        try {
            while (!finished) {
                if (signal?.aborted) {
                    throw new CancelledError('Request cancelled');
                }
                let chunk;
                try {
                    chunk = await reader.read();
                }
                catch (error) {
                    if (signal?.aborted || isAbortError(error)) {
                        throw new CancelledError('Request cancelled');
                    }
                    throw transportError(error, this.siteUrl);
                }
                if (chunk.done) {
                    break;
                }
                buffer += decoder.decode(chunk.value, { stream: true });
                finished = await processBuffer();
            }
            if (!finished) {
                buffer += decoder.decode();
                if (buffer.trim() !== '') {
                    finished = await processBuffer();
                    if (!finished && buffer.trim() !== '') {
                        await processBlock(buffer);
                    }
                }
            }
        }
        finally {
            try {
                await reader.cancel();
            }
            catch {
                // The stream may already be closed.
            }
        }
        if (streamError) {
            throw streamError;
        }
        if (stopReason !== undefined) {
            return { stopReason };
        }
        if (signal?.aborted) {
            throw new CancelledError('Request cancelled');
        }
        throw new JsonRpcError(ErrorCodes.INTERNAL_ERROR, 'Prompt stream ended without a completion event.');
    }
    headers(accept) {
        return {
            Authorization: `Bearer ${this.token}`,
            'Content-Type': 'application/json',
            Accept: accept,
            'X-NVoOS-Bridge-Version': String(BRIDGE_VERSION),
            'User-Agent': `nvoos-acp/${VERSION}`,
        };
    }
}
