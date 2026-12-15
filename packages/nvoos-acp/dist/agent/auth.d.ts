/**
 * @fileoverview Adapter authentication flows: agent-auth loopback page and
 * terminal setup (`nvoos-acp --setup`), plus `--check` diagnostics.
 *
 * The site credential is validated against the host bridge (`initialize`) and
 * persisted to `~/.config/nvoos-acp/config.json` with mode 0600. The loopback
 * server binds `127.0.0.1:0` only. Forms never echo the credential back.
 */
import type { Backend, CliOverrides } from '../bridge/types.js';
export interface ValidationResult {
    backend: Backend;
    bridgeVersion: number;
    initializeResult: Record<string, unknown>;
}
/**
 * Validate a site URL + credential against the host bridge and verify bridge
 * version 1 is advertised.
 */
export declare function validateConnection(input: {
    siteUrl: string;
    token: string;
    backend?: Backend;
    allowInsecure?: boolean;
    fetchImpl?: typeof fetch;
    timeoutMs?: number;
}): Promise<ValidationResult>;
export declare function defaultOpenBrowser(url: string): void;
export interface ConnectOptions {
    profileName?: string;
    configPath?: string;
    overrides?: CliOverrides;
    fetchImpl?: typeof fetch;
    timeoutMs?: number;
    openBrowser?: (url: string) => void;
    onInfo?: (message: string) => void;
    signal?: AbortSignal;
    env?: NodeJS.ProcessEnv;
}
/**
 * Agent-auth (`nvoos-connect`): return immediately when the current profile is
 * already configured and valid; otherwise run the 127.0.0.1 loopback form.
 */
export declare function authenticateConnect(options?: ConnectOptions): Promise<{
    profileName: string;
    backend: Backend;
    siteUrl: string;
}>;
export interface PromptStreams {
    input?: NodeJS.ReadableStream;
    output?: NodeJS.WritableStream;
}
export interface SetupOptions {
    profileName?: string;
    configPath?: string;
    overrides?: CliOverrides;
    fetchImpl?: typeof fetch;
    env?: NodeJS.ProcessEnv;
    streams?: PromptStreams;
    allowInsecure?: boolean;
}
/**
 * `nvoos-acp --setup`: terminal auth prompts (site URL, hidden credential,
 * optional assistant), validate against the host, write the 0600 config.
 */
export declare function setupInteractive(options?: SetupOptions): Promise<{
    profileName: string;
    siteUrl: string;
    backend: Backend;
    configPath: string;
}>;
export interface CheckResult {
    siteUrl: string;
    backend: Backend;
    bridgeVersion: number;
    assistantId?: number;
    assistantName?: string;
}
/**
 * `nvoos-acp --check`: connectivity, bridge version, auth and optional
 * assistant lookup (a temporary session is created then deleted).
 */
export declare function checkConnection(options?: {
    overrides?: CliOverrides;
    configPath?: string;
    fetchImpl?: typeof fetch;
    env?: NodeJS.ProcessEnv;
}): Promise<CheckResult>;
