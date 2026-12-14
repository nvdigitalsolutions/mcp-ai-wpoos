// SPDX-License-Identifier: MIT
/**
 * @fileoverview ACP v1 agent handlers over the private NV oOS bridge.
 *
 * One process serves one editor session. Every session/* method forwards to the
 * site's bridge contract; `session/prompt` opens the host SSE stream, relays
 * `update` events as `session/update` notifications, turns `permission` events
 * into `session/request_permission` server→client requests and posts the
 * client's answer back, and resolves with the host's `stopReason`.
 */
import { authenticateConnect } from './auth.js';
import { McpStdioClient, parseMcpServers } from './mcp-client.js';
import { configPath, deleteProfileToken, resolveProfileName, resolveSettings, ConfigError } from '../config.js';
import { NvOosBridgeClient } from '../bridge/client.js';
import { log } from '../log.js';
import { CancelledError, ErrorCodes, JsonRpcError, isAbortError, isCancelledError } from '../protocol/errors.js';
import { AGENT_NAME, AGENT_TITLE, PROTOCOL_VERSION, VERSION } from '../version.js';
function isRecord(value) {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
function requireString(params, key) {
    const value = params[key];
    if (typeof value !== 'string' || value.trim() === '') {
        throw new JsonRpcError(ErrorCodes.INVALID_PARAMS, `Invalid params: ${key} is required`);
    }
    return value;
}
function isCancelledLike(error) {
    return isCancelledError(error) || isAbortError(error);
}
export class AcpAgentProtocol {
    options;
    initialized = false;
    clientCapabilities = {};
    activeTurns = new Map();
    mcpClients = new Map();
    peer;
    env;
    constructor(options) {
        this.options = options;
        this.peer = options.peer;
        this.env = options.env ?? process.env;
    }
    /**
     * Register all ACP v1 request and notification handlers on the peer.
     */
    register() {
        const methods = {
            initialize: (params) => this.handleInitialize(params),
            authenticate: (params, context) => this.handleAuthenticate(params, context),
            logout: () => this.handleLogout(),
            'session/new': (params) => this.handleSessionNew(params),
            'session/load': (params) => this.handleSessionLoad(params),
            'session/list': (params) => this.handleSessionList(params),
            'session/delete': (params) => this.handleSessionDelete(params),
            'session/resume': (params) => this.handleSimple('session/resume', params),
            'session/close': (params) => this.handleSessionClose(params),
            'session/set_config_option': (params) => this.handleSimple('session/set_config_option', params),
            'session/cancel': (params) => this.handleSessionCancel(params),
            'session/prompt': (params, context) => this.handleSessionPrompt(params, context),
        };
        for (const [method, handler] of Object.entries(methods)) {
            this.peer.registerRequestHandler(method, async (params, context) => {
                if (!this.initialized && method !== 'initialize') {
                    throw new JsonRpcError(ErrorCodes.INVALID_REQUEST, 'Invalid Request: initialize must be called first');
                }
                return handler(params, context);
            });
        }
        // ACP `session/cancel` is a notification. Cancelling is best-effort by
        // nature: a failure must not produce a response the client isn't waiting for.
        this.peer.registerNotificationHandler('session/cancel', async (params) => {
            if (!this.initialized) {
                return;
            }
            try {
                await this.handleSessionCancel(params);
            }
            catch (error) {
                log.debug('session/cancel failed:', error);
            }
        });
    }
    /**
     * Abort any in-flight prompt turns (used when stdin closes).
     */
    close() {
        for (const turn of this.activeTurns.values()) {
            turn.controller.abort();
        }
        this.activeTurns.clear();
        for (const clients of this.mcpClients.values()) {
            for (const client of clients) {
                client.close();
            }
        }
        this.mcpClients.clear();
    }
    closeSessionMcpClients(sessionId) {
        const clients = this.mcpClients.get(sessionId);
        if (!clients) {
            return;
        }
        this.mcpClients.delete(sessionId);
        for (const client of clients) {
            client.close();
        }
    }
    async connectClientMcpServers(sessionId, configs) {
        if (configs.length === 0) {
            return;
        }
        // Real clients (Zed) forward every enabled context server on each
        // session/new. Connect in parallel and skip unreachable entries with a
        // stderr warning: one broken client-side MCP server must not block the
        // ACP session.
        const outcomes = await Promise.all(configs.map(async (config) => {
            try {
                return await McpStdioClient.connect(config);
            }
            catch (error) {
                const message = error instanceof Error ? error.message : String(error);
                log.warn(`Could not connect to client MCP server: ${message}`);
                return null;
            }
        }));
        const connected = outcomes.filter((client) => client !== null);
        this.closeSessionMcpClients(sessionId);
        if (connected.length > 0) {
            this.mcpClients.set(sessionId, connected);
        }
    }
    configFilename() {
        return this.options.configPath ?? this.options.cliOverrides?.configPath ?? configPath(this.env);
    }
    overrides() {
        return { ...(this.options.cliOverrides ?? {}), configPath: this.configFilename() };
    }
    settings() {
        try {
            return resolveSettings(this.overrides(), this.env);
        }
        catch (error) {
            if (error instanceof ConfigError) {
                throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, error.message);
            }
            throw error;
        }
    }
    client(settings) {
        return new NvOosBridgeClient({
            siteUrl: settings.siteUrl,
            token: settings.token,
            backend: settings.backend,
            allowInsecure: settings.allowInsecure,
            fetchImpl: this.options.fetchImpl,
        });
    }
    handleInitialize(params) {
        if (isRecord(params.clientCapabilities)) {
            this.clientCapabilities = params.clientCapabilities;
        }
        this.initialized = true;
        const auth = isRecord(this.clientCapabilities.auth) ? this.clientCapabilities.auth : undefined;
        const terminalSupported = auth?.terminal === true;
        const authMethods = [
            {
                id: 'nvoos-connect',
                name: 'Connect an NV oOS site',
                description: 'Open a local page to enter your site URL and credential',
                type: 'agent',
            },
        ];
        if (terminalSupported) {
            authMethods.push({
                id: 'nvoos-setup',
                name: 'Set up from the terminal',
                description: 'Run the adapter setup flow in a terminal.',
                type: 'terminal',
                args: ['--setup'],
            });
        }
        return {
            protocolVersion: PROTOCOL_VERSION,
            agentCapabilities: {
                loadSession: true,
                promptCapabilities: {
                    embeddedContext: true,
                },
                sessionCapabilities: {
                    list: {},
                    delete: {},
                    resume: {},
                    close: {},
                },
                auth: {
                    logout: {},
                },
            },
            agentInfo: {
                name: AGENT_NAME,
                title: AGENT_TITLE,
                version: VERSION,
            },
            authMethods,
        };
    }
    async handleAuthenticate(params, context) {
        const methodId = typeof params.methodId === 'string' ? params.methodId : '';
        if (methodId !== 'nvoos-connect') {
            throw new JsonRpcError(ErrorCodes.INVALID_PARAMS, 'Unsupported authentication method', { methodId });
        }
        const filename = this.configFilename();
        const profileName = resolveProfileName(this.overrides(), this.env);
        try {
            await authenticateConnect({
                profileName,
                configPath: filename,
                overrides: this.options.cliOverrides ?? {},
                fetchImpl: this.options.fetchImpl,
                timeoutMs: this.options.setupTimeoutMs,
                openBrowser: this.options.openBrowser,
                onInfo: (message) => log.info(message),
                signal: context.signal,
                env: this.env,
            });
        }
        catch (error) {
            if (error instanceof ConfigError) {
                throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, error.message);
            }
            throw error;
        }
        return {};
    }
    handleLogout() {
        const filename = this.configFilename();
        const profileName = resolveProfileName(this.overrides(), this.env);
        try {
            deleteProfileToken(profileName, filename);
        }
        catch (error) {
            if (error instanceof ConfigError) {
                throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, error.message);
            }
            throw error;
        }
        return {};
    }
    async handleSessionNew(params) {
        const settings = this.settings();
        const client = this.client(settings);
        const cwd = typeof params.cwd === 'string' && params.cwd !== '' ? params.cwd : settings.cwd ?? '';
        if (cwd === '') {
            throw new JsonRpcError(ErrorCodes.INVALID_PARAMS, 'Invalid params: cwd is required');
        }
        const mcpConfigs = parseMcpServers(params.mcpServers);
        // Client stdio MCP servers are connected locally by the adapter; the remote
        // NV oOS bridge hosts do not accept client MCP servers.
        const forward = { cwd, mcpServers: [] };
        const meta = isRecord(params._meta) ? { ...params._meta } : {};
        const nvoos = isRecord(meta.nvoos) ? { ...meta.nvoos } : {};
        if (nvoos.assistant_id === undefined && settings.assistantId !== undefined) {
            nvoos.assistant_id = settings.assistantId;
        }
        if (Object.keys(nvoos).length > 0) {
            meta.nvoos = nvoos;
        }
        if (Object.keys(meta).length > 0) {
            forward._meta = meta;
        }
        const result = await client.unary('session/new', forward);
        const normalized = isRecord(result) ? result : {};
        const sessionId = typeof normalized.sessionId === 'string' ? normalized.sessionId : '';
        if (sessionId !== '') {
            try {
                await this.connectClientMcpServers(sessionId, mcpConfigs);
            }
            catch (error) {
                try {
                    await client.unary('session/delete', { sessionId });
                }
                catch {
                    // Best effort cleanup of the orphaned host session.
                }
                throw error;
            }
        }
        return normalized;
    }
    async handleSessionLoad(params) {
        const settings = this.settings();
        const client = this.client(settings);
        const sessionId = requireString(params, 'sessionId');
        const mcpConfigs = parseMcpServers(params.mcpServers);
        const forward = { sessionId };
        if (typeof params.cwd === 'string' && params.cwd !== '') {
            forward.cwd = params.cwd;
        }
        if (params.mcpServers !== undefined) {
            forward.mcpServers = [];
        }
        const result = await client.unary('session/load', forward);
        if (isRecord(result)) {
            const meta = isRecord(result._meta) ? result._meta : undefined;
            const nvoos = meta && isRecord(meta.nvoos) ? meta.nvoos : undefined;
            const replay = nvoos && Array.isArray(nvoos.replay) ? nvoos.replay : [];
            const replaySessionId = typeof result.sessionId === 'string' && result.sessionId !== '' ? result.sessionId : sessionId;
            for (const update of replay) {
                if (isRecord(update)) {
                    this.peer.notify('session/update', { sessionId: replaySessionId, update });
                }
            }
        }
        if (mcpConfigs.length > 0) {
            try {
                await this.connectClientMcpServers(sessionId, mcpConfigs);
            }
            catch (error) {
                throw error;
            }
        }
        return {};
    }
    async handleSessionList(params) {
        const settings = this.settings();
        const client = this.client(settings);
        const forward = {};
        if (typeof params.cwd === 'string' && params.cwd !== '') {
            forward.cwd = params.cwd;
        }
        if (typeof params.cursor === 'string' && params.cursor !== '') {
            forward.cursor = params.cursor;
        }
        if (typeof params.limit === 'number' && Number.isInteger(params.limit) && params.limit > 0) {
            forward.limit = params.limit;
        }
        const raw = await client.unary('session/list', forward);
        const rawSessions = isRecord(raw) && Array.isArray(raw.sessions) ? raw.sessions : [];
        const sessions = [];
        for (const entry of rawSessions) {
            if (!isRecord(entry)) {
                continue;
            }
            const sessionId = typeof entry.sessionId === 'string'
                ? entry.sessionId
                : typeof entry.id === 'string'
                    ? entry.id
                    : '';
            if (sessionId === '') {
                continue;
            }
            const cwd = typeof entry.cwd === 'string' && entry.cwd !== '' ? entry.cwd : '/';
            let updatedAt = typeof entry.updatedAt === 'string' && entry.updatedAt !== '' ? entry.updatedAt : '';
            if (updatedAt === '') {
                const stamp = typeof entry.updated_at === 'number' ? entry.updated_at : Math.floor(Date.now() / 1000);
                updatedAt = new Date(stamp * 1000).toISOString();
            }
            const info = { sessionId, cwd, updatedAt };
            if (typeof entry.title === 'string' && entry.title !== '') {
                info.title = entry.title;
            }
            sessions.push(info);
        }
        const result = { sessions };
        if (isRecord(raw) && typeof raw.nextCursor === 'string' && raw.nextCursor !== '') {
            result.nextCursor = raw.nextCursor;
        }
        return result;
    }
    async handleSessionDelete(params) {
        try {
            return await this.handleSimple('session/delete', params);
        }
        finally {
            if (typeof params.sessionId === 'string' && params.sessionId !== '') {
                this.closeSessionMcpClients(params.sessionId);
            }
        }
    }
    async handleSessionClose(params) {
        try {
            return await this.handleSimple('session/close', params);
        }
        finally {
            if (typeof params.sessionId === 'string' && params.sessionId !== '') {
                this.closeSessionMcpClients(params.sessionId);
            }
        }
    }
    async handleSimple(method, params) {
        const settings = this.settings();
        const client = this.client(settings);
        const result = await client.unary(method, params);
        return result === null || result === undefined ? {} : result;
    }
    async handleSessionCancel(params) {
        const sessionId = requireString(params, 'sessionId');
        const turn = this.activeTurns.get(sessionId);
        try {
            const settings = this.settings();
            await this.client(settings).cancel(sessionId);
        }
        catch (error) {
            log.debug('Host session/cancel failed:', error);
        }
        if (turn) {
            turn.cancelledBySession = true;
            turn.controller.abort();
        }
        return {};
    }
    async handleSessionPrompt(params, context) {
        const sessionId = requireString(params, 'sessionId');
        const prompt = params.prompt;
        if (!Array.isArray(prompt)) {
            throw new JsonRpcError(ErrorCodes.INVALID_PARAMS, 'Invalid params: prompt must be an array of content blocks');
        }
        const settings = this.settings();
        const client = this.client(settings);
        const turn = { controller: new AbortController(), cancelledBySession: false };
        this.activeTurns.set(sessionId, turn);
        if (context.signal.aborted) {
            this.activeTurns.delete(sessionId);
            throw new CancelledError('Request cancelled');
        }
        const onContextAbort = () => {
            turn.controller.abort();
        };
        context.signal.addEventListener('abort', onContextAbort, { once: true });
        try {
            const result = await client.promptStream({ sessionId, prompt }, {
                signal: turn.controller.signal,
                onUpdate: (update) => {
                    this.peer.notify('session/update', { sessionId, update });
                },
                onPermission: (event) => this.requestClientPermission(sessionId, event, turn.controller.signal),
            });
            return { stopReason: result.stopReason };
        }
        catch (error) {
            if (turn.cancelledBySession && isCancelledLike(error)) {
                return { stopReason: 'cancelled' };
            }
            if (context.signal.aborted) {
                throw new CancelledError('Request cancelled');
            }
            throw error;
        }
        finally {
            context.signal.removeEventListener('abort', onContextAbort);
            if (this.activeTurns.get(sessionId) === turn) {
                this.activeTurns.delete(sessionId);
            }
        }
    }
    async requestClientPermission(sessionId, event, signal) {
        const allowedKinds = new Set(['allow_once', 'allow_always', 'reject_once', 'reject_always']);
        const options = event.options
            .filter((option) => typeof option.optionId === 'string' && option.optionId !== '')
            .map((option) => {
            let kind = typeof option.kind === 'string' && allowedKinds.has(option.kind) ? option.kind : '';
            if (kind === '') {
                kind = option.optionId.startsWith('allow') ? 'allow_once' : 'reject_once';
            }
            return {
                optionId: option.optionId,
                name: typeof option.name === 'string' && option.name !== '' ? option.name : option.optionId,
                kind,
            };
        });
        if (options.length === 0) {
            return { outcome: 'cancelled' };
        }
        const allowed = new Set(options.map((option) => option.optionId));
        let response;
        try {
            response = await this.peer.request('session/request_permission', {
                sessionId,
                toolCall: event.toolCall,
                options,
            }, { signal });
        }
        catch (error) {
            log.debug('Client permission request failed; failing closed:', error);
            return { outcome: 'cancelled' };
        }
        if (!isRecord(response) || !isRecord(response.outcome)) {
            return { outcome: 'cancelled' };
        }
        const outcome = response.outcome;
        if (outcome.outcome === 'cancelled') {
            return { outcome: 'cancelled' };
        }
        if (outcome.outcome === 'selected' && typeof outcome.optionId === 'string' && allowed.has(outcome.optionId)) {
            return { outcome: 'selected', optionId: outcome.optionId };
        }
        // Unknown outcome or unknown optionId is never approval.
        return { outcome: 'cancelled' };
    }
}
