/**
 * @fileoverview Adapter configuration: ~/.config/nvoos-acp/config.json (0600),
 * named profiles, and environment/CLI overrides.
 *
 * The config file is the only place a site credential lives on disk. It is
 * written atomically with mode 0600 (directory 0700); a file readable by group
 * or others is refused on POSIX platforms. Errors never echo file contents or
 * tokens.
 */
import type { AdapterConfig, Backend, CliOverrides, ProfileConfig, ResolvedSettings } from './bridge/types.js';
export declare class ConfigError extends Error {
    constructor(message: string);
}
export declare function configPath(env?: NodeJS.ProcessEnv): string;
export declare function loadConfig(filename?: string): AdapterConfig;
export declare function saveConfig(config: AdapterConfig, filename?: string): void;
export declare function resolveProfileName(overrides?: CliOverrides, env?: NodeJS.ProcessEnv): string;
export declare function saveProfile(profileName: string, profile: ProfileConfig, filename?: string): AdapterConfig;
export declare function updateProfileBackend(profileName: string, backend: Backend, filename?: string): boolean;
export declare function deleteProfileToken(profileName: string, filename?: string): boolean;
/**
 * Resolve one request's effective settings: CLI flags > environment > profile.
 */
export declare function resolveSettings(overrides?: CliOverrides, env?: NodeJS.ProcessEnv): ResolvedSettings;
