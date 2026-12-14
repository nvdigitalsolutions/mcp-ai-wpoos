/**
 * @fileoverview Shared types for the private NV oOS ACP bridge contract v1.
 *
 * Covers profiles and resolved adapter settings, backend identifiers, the
 * prompt-stream permission request/outcome shapes, and initialise payloads.
 */
export type Backend = 'wp' | 'laravel';
export interface ProfileConfig {
    site_url?: string;
    backend?: Backend;
    assistant_id?: number;
    token?: string;
    cwd?: string;
}
export interface AdapterConfig {
    version: number;
    default_profile: string;
    profiles: Record<string, ProfileConfig>;
}
export interface CliOverrides {
    profile?: string;
    site?: string;
    token?: string;
    backend?: string;
    assistant?: string | number;
    allowInsecure?: boolean;
    configPath?: string;
    cwd?: string;
}
export interface ResolvedSettings {
    profileName: string;
    configPath: string;
    siteUrl: string;
    token: string;
    backend?: Backend;
    assistantId?: number;
    cwd?: string;
    allowInsecure: boolean;
}
export interface PermissionOption {
    optionId: string;
    name?: string;
    kind?: string;
}
export interface PermissionRequestEvent {
    requestId: string;
    toolCall: Record<string, unknown>;
    options: PermissionOption[];
}
export type RequestPermissionOutcome = {
    outcome: 'selected';
    optionId: string;
} | {
    outcome: 'cancelled';
};
export interface InitializeParams {
    protocolVersion?: number;
    clientCapabilities?: Record<string, unknown>;
    clientInfo?: Record<string, unknown>;
}
export type BridgeRecord = Record<string, unknown>;
