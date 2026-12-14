/**
 * @fileoverview ACP v1 agent handlers over the private NV oOS bridge.
 *
 * One process serves one editor session. Every session/* method forwards to the
 * site's bridge contract; `session/prompt` opens the host SSE stream, relays
 * `update` events as `session/update` notifications, turns `permission` events
 * into `session/request_permission` server→client requests and posts the
 * client's answer back, and resolves with the host's `stopReason`.
 */
import type { CliOverrides } from '../bridge/types.js';
import type { JsonRpcPeer } from '../protocol/peer.js';
export interface AgentProtocolOptions {
    peer: JsonRpcPeer;
    configPath?: string;
    cliOverrides?: CliOverrides;
    fetchImpl?: typeof fetch;
    setupTimeoutMs?: number;
    openBrowser?: (url: string) => void;
    env?: NodeJS.ProcessEnv;
}
export declare class AcpAgentProtocol {
    private readonly options;
    private initialized;
    private clientCapabilities;
    private readonly activeTurns;
    private readonly mcpClients;
    private readonly peer;
    private readonly env;
    constructor(options: AgentProtocolOptions);
    /**
     * Register all ACP v1 request and notification handlers on the peer.
     */
    register(): void;
    /**
     * Abort any in-flight prompt turns (used when stdin closes).
     */
    close(): void;
    private closeSessionMcpClients;
    private connectClientMcpServers;
    private configFilename;
    private overrides;
    private settings;
    private client;
    private handleInitialize;
    private handleAuthenticate;
    private handleLogout;
    private handleSessionNew;
    private handleSessionLoad;
    private handleSessionList;
    private handleSessionDelete;
    private handleSessionClose;
    private handleSimple;
    private handleSessionCancel;
    private handleSessionPrompt;
    private requestClientPermission;
}
