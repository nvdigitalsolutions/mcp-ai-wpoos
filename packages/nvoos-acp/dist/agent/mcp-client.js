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
import { ErrorCodes, JsonRpcError } from '../protocol/errors.js';
import { VERSION } from '../version.js';
const MCP_PROTOCOL_VERSION = '2025-06-18';
const DEFAULT_INIT_TIMEOUT_MS = 5000;
function isRecord(value) {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
function invalidParams(message) {
    return new JsonRpcError(ErrorCodes.INVALID_PARAMS, message);
}
function isAbsoluteCommand(command) {
    return /^(?:\/|[A-Za-z]:[\\/]|\\\\)/.test(command);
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
            if (typeof transport !== 'string' || (transport !== 'stdio' && transport !== '')) {
                throw invalidParams(`Invalid params: unsupported MCP server transport "${String(transport)}"; only stdio is supported`);
            }
        }
        const name = typeof entry.name === 'string' ? entry.name.trim() : '';
        if (name === '') {
            throw invalidParams('Invalid params: MCP server name is required');
        }
        const command = typeof entry.command === 'string' ? entry.command : '';
        if (command === '' || !isAbsoluteCommand(command)) {
            throw invalidParams(`Invalid params: MCP server "${name}" command must be an absolute path`);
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
                child = spawn(config.command, config.args, {
                    env,
                    stdio: ['pipe', 'pipe', 'ignore'],
                    windowsHide: true,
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
