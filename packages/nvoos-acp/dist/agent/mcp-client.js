// SPDX-License-Identifier: MIT
/**
 * @fileoverview Minimal stdio MCP client for ACP `session/new` client-supplied
 * MCP servers.
 *
 * ACP v1 requires every agent to accept stdio MCP server entries on
 * `session/new` and connect to them. The NV oOS bridge hosts do not accept
 * client MCP servers, so the adapter launches and initialises them locally
 * here and forwards an empty list to the host. Errors never echo `env` values:
 * they can carry secrets such as the TCK canary.
 */
import { spawn } from 'node:child_process';
import { statSync } from 'node:fs';
import { join } from 'node:path';
import { log } from '../log.js';
import { ErrorCodes, JsonRpcError } from '../protocol/errors.js';
import { VERSION } from '../version.js';
const MCP_PROTOCOL_VERSION = '2025-06-18';
const DEFAULT_INIT_TIMEOUT_MS = 15000;
function isRecord(value) {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
function invalidParams(message) {
    return new JsonRpcError(ErrorCodes.INVALID_PARAMS, message);
}
function isAbsoluteCommand(command) {
    return /^(?:\/|[A-Za-z]:[\\/]|\\\\)/.test(command);
}
function isBareCommand(command) {
    return !command.includes('/') && !command.includes('\\');
}
function getEnv(env, key) {
    if (env[key] !== undefined) {
        return env[key];
    }
    const wanted = key.toLowerCase();
    for (const [name, value] of Object.entries(env)) {
        if (name.toLowerCase() === wanted) {
            return value;
        }
    }
    return undefined;
}
function isRegularFile(candidate) {
    try {
        return statSync(candidate).isFile();
    }
    catch {
        return false;
    }
}
/**
 * Windows clients (Zed included) commonly send bare executable names such as
 * `npx`, `node` or `cmd`. Node's spawn resolves `.exe` via PATH on its own but
 * cannot launch `.cmd`/`.bat` shims without a shell, so resolve bare names
 * against PATH + PATHEXT here.
 */
function resolveWindowsCommand(command, env) {
    if (!isBareCommand(command)) {
        return command;
    }
    const pathValue = getEnv(env, 'PATH') ?? '';
    const extensions = (getEnv(env, 'PATHEXT') ?? '.COM;.EXE;.BAT;.CMD')
        .split(';')
        .map((extension) => extension.trim())
        .filter((extension) => extension !== '');
    const hasExtension = /\.[^./\\]+$/.test(command);
    for (const rawDirectory of pathValue.split(';')) {
        const directory = rawDirectory.trim().replace(/^"(.*)"$/, '$1');
        if (directory === '') {
            continue;
        }
        if (hasExtension) {
            const candidate = join(directory, command);
            if (isRegularFile(candidate)) {
                return candidate;
            }
            continue;
        }
        for (const extension of extensions) {
            const candidate = join(directory, command + extension);
            if (isRegularFile(candidate)) {
                return candidate;
            }
        }
    }
    return command;
}
function quoteWindowsCmdArg(value) {
    if (value === '') {
        return '""';
    }
    return /[ \t"&|<>^()]/.test(value) ? `"${value.replace(/"/g, '""')}"` : value;
}
function spawnSpec(command, args, env) {
    if (process.platform !== 'win32') {
        return { file: command, args, windowsVerbatimArguments: false };
    }
    const resolved = resolveWindowsCommand(command, env);
    if (!/\.(?:cmd|bat)$/i.test(resolved)) {
        return { file: resolved, args, windowsVerbatimArguments: false };
    }
    const comspec = getEnv(env, 'ComSpec') ?? 'cmd.exe';
    const commandLine = [resolved, ...args].map(quoteWindowsCmdArg).join(' ');
    return {
        file: comspec,
        args: ['/d', '/s', '/c', `"${commandLine}"`],
        windowsVerbatimArguments: true,
    };
}
/**
 * Validate and normalise ACP `mcpServers`. Only stdio entries are supported;
 * http/sse/acp transports are rejected because the adapter does not advertise
 * `mcpCapabilities` for them. Error messages never include env values.
 */
export function parseMcpServers(value) {
    if (value === undefined || value === null) {
        return [];
    }
    if (!Array.isArray(value)) {
        throw invalidParams('Invalid params: mcpServers must be an array');
    }
    const configs = [];
    for (const entry of value) {
        if (!isRecord(entry)) {
            throw invalidParams('Invalid params: each MCP server entry must be an object');
        }
        const transport = entry.type;
        if (transport !== undefined && transport !== null) {
            if (typeof transport !== 'string') {
                throw invalidParams('Invalid params: MCP server transport must be a string');
            }
            if (transport !== 'stdio' && transport !== '') {
                // Clients such as Zed forward their HTTP/SSE context servers even
                // when the agent does not advertise them; only stdio servers are
                // launched locally, so skip the rest instead of failing the session.
                log.debug(`Skipping client MCP server with unsupported transport "${transport}"`);
                continue;
            }
        }
        if (typeof entry.command !== 'string' &&
            typeof entry.url === 'string' &&
            entry.url !== '' &&
            (transport === undefined || transport === null || transport === '')) {
            // URL-based entries without an explicit type are remote MCP servers.
            log.debug('Skipping URL-based client MCP server (only stdio is supported locally)');
            continue;
        }
        const name = typeof entry.name === 'string' ? entry.name.trim() : '';
        if (name === '') {
            throw invalidParams('Invalid params: MCP server name is required');
        }
        const command = typeof entry.command === 'string' ? entry.command : '';
        if (command.trim() === '' || /[\r\n\0]/.test(command)) {
            throw invalidParams(`Invalid params: MCP server "${name}" command must be a non-empty executable name or path`);
        }
        if (!isAbsoluteCommand(command) && !isBareCommand(command)) {
            throw invalidParams(`Invalid params: MCP server "${name}" command must be an absolute path or a bare executable name`);
        }
        let args = [];
        if (entry.args !== undefined && entry.args !== null) {
            if (!Array.isArray(entry.args) || !entry.args.every((arg) => typeof arg === 'string')) {
                throw invalidParams(`Invalid params: MCP server "${name}" args must be an array of strings`);
            }
            args = [...entry.args];
        }
        const env = [];
        if (entry.env !== undefined && entry.env !== null) {
            if (!Array.isArray(entry.env)) {
                throw invalidParams(`Invalid params: MCP server "${name}" env must be an array`);
            }
            for (const variable of entry.env) {
                if (!isRecord(variable) ||
                    typeof variable.name !== 'string' ||
                    variable.name.trim() === '' ||
                    typeof variable.value !== 'string') {
                    throw invalidParams(`Invalid params: MCP server "${name}" env entries require string name and value`);
                }
                env.push({ name: variable.name, value: variable.value });
            }
        }
        configs.push({ name, command, args, env });
    }
    return configs;
}
/**
 * One launched stdio MCP server, initialised with an MCP `initialize`
 * handshake and the `notifications/initialized` follow-up.
 */
export class McpStdioClient {
    child;
    name;
    closed = false;
    constructor(child, name) {
        this.child = child;
        this.name = name;
    }
    static connect(config, timeoutMs = DEFAULT_INIT_TIMEOUT_MS) {
        return new Promise((resolve, reject) => {
            const env = { ...process.env };
            for (const variable of config.env) {
                env[variable.name] = variable.value;
            }
            let child;
            try {
                const spec = spawnSpec(config.command, config.args, env);
                child = spawn(spec.file, spec.args, {
                    env,
                    stdio: ['pipe', 'pipe', 'ignore'],
                    windowsHide: true,
                    windowsVerbatimArguments: spec.windowsVerbatimArguments,
                });
            }
            catch {
                reject(invalidParams(`Could not start MCP server "${config.name}"`));
                return;
            }
            let settled = false;
            let buffer = '';
            let timer;
            const cleanup = () => {
                if (timer) {
                    clearTimeout(timer);
                }
                child.stdout?.off('data', onData);
                child.off('error', onError);
                child.off('exit', onExit);
            };
            const fail = (message) => {
                if (settled) {
                    return;
                }
                settled = true;
                cleanup();
                try {
                    child.kill();
                }
                catch {
                    // Already gone.
                }
                reject(invalidParams(message));
            };
            const succeed = () => {
                if (settled) {
                    return;
                }
                settled = true;
                cleanup();
                const client = new McpStdioClient(child, config.name);
                // MCP lifecycle: initialize request/response, then initialized notification.
                try {
                    child.stdin?.write(`${JSON.stringify({ jsonrpc: '2.0', method: 'notifications/initialized' })}\n`);
                }
                catch {
                    // The server may already have closed; initialize succeeded.
                }
                resolve(client);
            };
            const onError = () => {
                fail(`Could not start MCP server "${config.name}"`);
            };
            const onExit = () => {
                fail(`MCP server "${config.name}" exited before initializing`);
            };
            const onData = (chunk) => {
                buffer += typeof chunk === 'string' ? chunk : chunk.toString('utf8');
                let index = buffer.indexOf('\n');
                while (index !== -1) {
                    const line = buffer.slice(0, index).replace(/\r$/, '').trim();
                    buffer = buffer.slice(index + 1);
                    index = buffer.indexOf('\n');
                    if (line === '') {
                        continue;
                    }
                    let message;
                    try {
                        message = JSON.parse(line);
                    }
                    catch {
                        continue;
                    }
                    if (isRecord(message) && message.id === 1) {
                        if (isRecord(message.error)) {
                            fail(`MCP server "${config.name}" refused initialize`);
                        }
                        else if (message.result !== undefined) {
                            succeed();
                        }
                        return;
                    }
                }
            };
            child.stdout?.setEncoding?.('utf8');
            child.stdout?.on('data', onData);
            child.once('error', onError);
            child.once('exit', onExit);
            timer = setTimeout(() => {
                fail(`MCP server "${config.name}" did not initialize in time`);
            }, timeoutMs);
            try {
                child.stdin?.write(`${JSON.stringify({
                    jsonrpc: '2.0',
                    id: 1,
                    method: 'initialize',
                    params: {
                        protocolVersion: MCP_PROTOCOL_VERSION,
                        capabilities: {},
                        clientInfo: { name: 'nvoos-acp', version: VERSION },
                    },
                })}\n`);
            }
            catch {
                fail(`Could not start MCP server "${config.name}"`);
            }
        });
    }
    close() {
        if (this.closed) {
            return;
        }
        this.closed = true;
        try {
            this.child.stdin?.end();
        }
        catch {
            // Ignore.
        }
        try {
            if (this.child.exitCode === null) {
                this.child.kill();
            }
        }
        catch {
            // Already gone.
        }
    }
}
