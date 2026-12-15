// SPDX-License-Identifier: MIT
/**
 * @fileoverview Adapter configuration: ~/.config/nvoos-acp/config.json (0600),
 * named profiles, and environment/CLI overrides.
 *
 * The config file is the only place a site credential lives on disk. It is
 * written atomically with mode 0600 (directory 0700); a file readable by group
 * or others is refused on POSIX platforms. Errors never echo file contents or
 * tokens.
 */
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { normalizeSiteUrl } from './bridge/detect.js';
import { ErrorCodes, JsonRpcError } from './protocol/errors.js';
export class ConfigError extends Error {
    constructor(message) {
        super(message);
        this.name = 'ConfigError';
    }
}
export function configPath(env = process.env) {
    const override = env.NVOOS_ACP_CONFIG?.trim();
    if (override) {
        return override;
    }
    return path.join(os.homedir(), '.config', 'nvoos-acp', 'config.json');
}
function emptyConfig() {
    return { version: 1, default_profile: 'default', profiles: {} };
}
function assertPrivateMode(filename) {
    if (process.platform === 'win32') {
        return;
    }
    let stats;
    try {
        stats = fs.statSync(filename);
    }
    catch {
        return;
    }
    const mode = stats.mode & 0o777;
    if ((stats.mode & 0o077) !== 0) {
        throw new ConfigError(`Config file ${filename} is readable by other users (mode ${mode.toString(8)}). Run: chmod 600 ${filename}`);
    }
}
export function loadConfig(filename = configPath()) {
    let raw;
    try {
        raw = fs.readFileSync(filename, 'utf8');
    }
    catch (error) {
        const code = error.code;
        if (code === 'ENOENT') {
            return emptyConfig();
        }
        throw new ConfigError(`Could not read config file ${filename}.`);
    }
    assertPrivateMode(filename);
    let parsed;
    try {
        parsed = JSON.parse(raw);
    }
    catch {
        throw new ConfigError(`Config file ${filename} is not valid JSON.`);
    }
    if (typeof parsed !== 'object' || parsed === null || Array.isArray(parsed)) {
        throw new ConfigError(`Config file ${filename} is malformed.`);
    }
    const record = parsed;
    const profilesRaw = record.profiles;
    const profiles = {};
    if (profilesRaw !== undefined) {
        if (typeof profilesRaw !== 'object' || profilesRaw === null || Array.isArray(profilesRaw)) {
            throw new ConfigError(`Config file ${filename} has an invalid profiles map.`);
        }
        for (const [name, value] of Object.entries(profilesRaw)) {
            if (typeof value === 'object' && value !== null && !Array.isArray(value)) {
                profiles[name] = sanitizeProfile(value);
            }
        }
    }
    return {
        version: typeof record.version === 'number' ? record.version : 1,
        default_profile: typeof record.default_profile === 'string' && record.default_profile !== '' ? record.default_profile : 'default',
        profiles,
    };
}
function sanitizeProfile(record) {
    const profile = {};
    if (typeof record.site_url === 'string') {
        profile.site_url = record.site_url;
    }
    if (record.backend === 'wp' || record.backend === 'laravel') {
        profile.backend = record.backend;
    }
    if (typeof record.assistant_id === 'number' && Number.isInteger(record.assistant_id) && record.assistant_id >= 0) {
        profile.assistant_id = record.assistant_id;
    }
    if (typeof record.token === 'string') {
        profile.token = record.token;
    }
    if (typeof record.cwd === 'string' && record.cwd !== '') {
        profile.cwd = record.cwd;
    }
    return profile;
}
export function saveConfig(config, filename = configPath()) {
    const directory = path.dirname(filename);
    const data = `${JSON.stringify({
        version: 1,
        default_profile: config.default_profile || 'default',
        profiles: config.profiles,
    }, null, 2)}\n`;
    try {
        fs.mkdirSync(directory, { recursive: true, mode: 0o700 });
        if (process.platform !== 'win32') {
            try {
                fs.chmodSync(directory, 0o700);
            }
            catch {
                // Directory ownership rules may forbid chmod; writing with mode 0600 still protects the file.
            }
        }
        const temporary = `${filename}.${process.pid}.${Date.now()}.tmp`;
        fs.writeFileSync(temporary, data, { encoding: 'utf8', mode: 0o600 });
        if (process.platform !== 'win32') {
            fs.chmodSync(temporary, 0o600);
        }
        fs.renameSync(temporary, filename);
        if (process.platform !== 'win32') {
            fs.chmodSync(filename, 0o600);
        }
    }
    catch (error) {
        if (error instanceof ConfigError) {
            throw error;
        }
        throw new ConfigError(`Could not write config file ${filename}.`);
    }
}
export function resolveProfileName(overrides = {}, env = process.env) {
    const filename = overrides.configPath || configPath(env);
    const config = loadConfig(filename);
    const name = overrides.profile || env.NVOOS_PROFILE || config.default_profile || 'default';
    return name.trim() || 'default';
}
export function saveProfile(profileName, profile, filename = configPath()) {
    const config = loadConfig(filename);
    const existing = config.profiles[profileName] ?? {};
    config.profiles[profileName] = { ...existing, ...profile };
    if (!config.default_profile) {
        config.default_profile = 'default';
    }
    saveConfig(config, filename);
    return config;
}
export function updateProfileBackend(profileName, backend, filename = configPath()) {
    try {
        const config = loadConfig(filename);
        if (!config.profiles[profileName]) {
            return false;
        }
        if (config.profiles[profileName]?.backend === backend) {
            return false;
        }
        config.profiles[profileName] = { ...config.profiles[profileName], backend };
        saveConfig(config, filename);
        return true;
    }
    catch {
        return false;
    }
}
export function deleteProfileToken(profileName, filename = configPath()) {
    const config = loadConfig(filename);
    const profile = config.profiles[profileName];
    if (!profile || typeof profile.token !== 'string' || profile.token === '') {
        return false;
    }
    delete profile.token;
    saveConfig(config, filename);
    return true;
}
function parseAssistant(value) {
    if (value === undefined || value === '') {
        return undefined;
    }
    if (typeof value === 'number') {
        return Number.isInteger(value) && value > 0 ? value : undefined;
    }
    const trimmed = value.trim();
    if (!/^\d+$/.test(trimmed)) {
        throw new JsonRpcError(ErrorCodes.INVALID_PARAMS, `Invalid assistant id: ${value}`);
    }
    const id = Number.parseInt(trimmed, 10);
    return id > 0 ? id : undefined;
}
/**
 * Resolve one request's effective settings: CLI flags > environment > profile.
 */
export function resolveSettings(overrides = {}, env = process.env) {
    const filename = overrides.configPath || configPath(env);
    const config = loadConfig(filename);
    const profileName = (overrides.profile || env.NVOOS_PROFILE || config.default_profile || 'default').trim() || 'default';
    const profile = config.profiles[profileName] ?? {};
    const rawSite = (overrides.site ?? env.NVOOS_SITE_URL ?? profile.site_url ?? '').trim();
    const rawToken = (overrides.token ?? env.NVOOS_TOKEN ?? profile.token ?? '').trim();
    const rawBackend = (overrides.backend ?? env.NVOOS_BACKEND ?? profile.backend ?? '').trim();
    const rawAssistant = overrides.assistant ?? env.NVOOS_ASSISTANT ?? profile.assistant_id;
    const allowInsecure = Boolean(overrides.allowInsecure);
    if (rawSite === '') {
        throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, 'No NV oOS site is configured. Run `nvoos-acp --setup` or authenticate first.');
    }
    if (rawToken === '') {
        throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, 'No NV oOS credential is configured. Run `nvoos-acp --setup` or authenticate first.');
    }
    let backend;
    if (rawBackend !== '') {
        if (rawBackend !== 'wp' && rawBackend !== 'laravel') {
            throw new JsonRpcError(ErrorCodes.INVALID_PARAMS, `Invalid backend "${rawBackend}". Expected "wp" or "laravel".`);
        }
        backend = rawBackend;
    }
    let siteUrl;
    try {
        siteUrl = normalizeSiteUrl(rawSite, allowInsecure);
    }
    catch (error) {
        throw error instanceof JsonRpcError
            ? error
            : new JsonRpcError(ErrorCodes.AUTH_REQUIRED, 'The configured site URL is invalid.');
    }
    if (siteUrl === '') {
        throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, 'No NV oOS site is configured. Run `nvoos-acp --setup` or authenticate first.');
    }
    let assistantId;
    try {
        assistantId = parseAssistant(rawAssistant);
    }
    catch (error) {
        throw error instanceof JsonRpcError ? error : new JsonRpcError(ErrorCodes.INVALID_PARAMS, 'Invalid assistant id.');
    }
    const resolved = {
        profileName,
        configPath: filename,
        siteUrl,
        token: rawToken,
        allowInsecure,
    };
    if (backend) {
        resolved.backend = backend;
    }
    if (assistantId !== undefined) {
        resolved.assistantId = assistantId;
    }
    const cwd = overrides.cwd ?? profile.cwd;
    if (typeof cwd === 'string' && cwd !== '') {
        resolved.cwd = cwd;
    }
    return resolved;
}
