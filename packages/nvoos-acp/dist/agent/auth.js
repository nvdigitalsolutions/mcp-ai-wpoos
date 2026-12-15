// SPDX-License-Identifier: MIT
/**
 * @fileoverview Adapter authentication flows: agent-auth loopback page and
 * terminal setup (`nvoos-acp --setup`), plus `--check` diagnostics.
 *
 * The site credential is validated against the host bridge (`initialize`) and
 * persisted to `~/.config/nvoos-acp/config.json` with mode 0600. The loopback
 * server binds `127.0.0.1:0` only. Forms never echo the credential back.
 */
import { spawn } from 'node:child_process';
import http from 'node:http';
import readline from 'node:readline';
import { configPath, loadConfig, resolveProfileName, resolveSettings, saveProfile } from '../config.js';
import { NvOosBridgeClient } from '../bridge/client.js';
import { normalizeSiteUrl } from '../bridge/detect.js';
import { log } from '../log.js';
import { CancelledError, ErrorCodes, JsonRpcError, isAbortError } from '../protocol/errors.js';
import { BRIDGE_VERSION, PROTOCOL_VERSION, VERSION } from '../version.js';
const DEFAULT_SETUP_TIMEOUT_MS = 300000;
function isRecord(value) {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
/**
 * Validate a site URL + credential against the host bridge and verify bridge
 * version 1 is advertised.
 */
export async function validateConnection(input) {
    const siteUrl = normalizeSiteUrl(input.siteUrl, Boolean(input.allowInsecure));
    if (siteUrl === '') {
        throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, 'A site URL is required.');
    }
    if (input.token.trim() === '') {
        throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, 'A credential is required.');
    }
    const client = new NvOosBridgeClient({
        siteUrl,
        token: input.token.trim(),
        backend: input.backend,
        allowInsecure: Boolean(input.allowInsecure),
        fetchImpl: input.fetchImpl,
        timeoutMs: input.timeoutMs ?? 15000,
    });
    const backend = await client.ensureBackend();
    const result = await client.initialize({
        protocolVersion: PROTOCOL_VERSION,
        clientCapabilities: {},
        clientInfo: { name: 'nvoos-acp', version: VERSION },
    });
    const meta = isRecord(result._meta) && isRecord(result._meta.nvoos) ? result._meta.nvoos : undefined;
    const bridgeVersion = meta && typeof meta.bridgeVersion === 'number' ? meta.bridgeVersion : undefined;
    if (bridgeVersion === undefined) {
        throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, 'This host does not advertise the NV oOS ACP bridge v1 (missing _meta.nvoos.bridgeVersion). Update NV oOS on the site.');
    }
    if (bridgeVersion !== BRIDGE_VERSION) {
        throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, `Unsupported ACP bridge version ${bridgeVersion}; this adapter supports bridge version ${BRIDGE_VERSION}.`);
    }
    if (typeof result.protocolVersion !== 'number') {
        throw new JsonRpcError(ErrorCodes.AUTH_REQUIRED, 'Host initialize response did not include protocolVersion.');
    }
    return { backend, bridgeVersion, initializeResult: result };
}
function escapeHtml(value) {
    return value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}
function connectPage(errorMessage = '', siteUrl = '', assistantId = '') {
    const errorBlock = errorMessage !== ''
        ? `<p role="alert" style="color:#b00020">${escapeHtml(errorMessage)}</p>`
        : '';
    return `<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>Connect NV oOS</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
body{font-family:system-ui,-apple-system,sans-serif;max-width:32rem;margin:3rem auto;padding:0 1rem;line-height:1.5;color:#1a1a1a}
label{display:block;margin-top:1rem;font-weight:600}
input{width:100%;box-sizing:border-box;padding:.5rem;margin-top:.25rem;font-size:1rem}
button{margin-top:1.5rem;padding:.6rem 1.2rem;font-size:1rem;cursor:pointer}
small{color:#555}
</style></head>
<body>
<h1>Connect NV oOS</h1>
<p>Enter the site URL and a credential for your NV oOS assistant. The credential is stored locally in <code>~/.config/nvoos-acp/config.json</code> (mode 0600).</p>
${errorBlock}
<form method="post" action="/connect">
<label for="site_url">Site URL</label>
<input id="site_url" name="site_url" type="url" required placeholder="https://example.com" value="${escapeHtml(siteUrl)}">
<label for="token">Credential</label>
<input id="token" name="token" type="password" required autocomplete="off">
<label for="assistant_id">Assistant id <small>(optional)</small></label>
<input id="assistant_id" name="assistant_id" type="text" inputmode="numeric" placeholder="0" value="${escapeHtml(assistantId)}">
<button type="submit">Connect</button>
</form>
</body>
</html>`;
}
function successPage(siteUrl, backend) {
    return `<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>Connected</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>body{font-family:system-ui,-apple-system,sans-serif;max-width:32rem;margin:3rem auto;padding:0 1rem;line-height:1.5}</style>
</head>
<body>
<h1>Connected</h1>
<p>NV oOS ACP is connected to <strong>${escapeHtml(siteUrl)}</strong> (${escapeHtml(backend)} backend). You can close this window and return to your editor.</p>
</body>
</html>`;
}
export function defaultOpenBrowser(url) {
    const platform = process.platform;
    let command;
    let args;
    if (platform === 'darwin') {
        command = 'open';
        args = [url];
    }
    else if (platform === 'win32') {
        command = 'cmd';
        args = ['/c', 'start', '', url];
    }
    else {
        command = 'xdg-open';
        args = [url];
    }
    try {
        const child = spawn(command, args, { stdio: 'ignore', detached: true });
        child.on('error', () => {
            // Tolerated: the URL is always printed to stderr as a fallback.
        });
        child.unref();
    }
    catch {
        // Tolerated: the URL is always printed to stderr as a fallback.
    }
}
/**
 * Agent-auth (`nvoos-connect`): return immediately when the current profile is
 * already configured and valid; otherwise run the 127.0.0.1 loopback form.
 */
export async function authenticateConnect(options = {}) {
    const env = options.env ?? process.env;
    const filename = options.configPath ?? options.overrides?.configPath ?? configPath(env);
    const profileName = options.profileName ?? resolveProfileName({ ...options.overrides, configPath: filename }, env);
    const info = options.onInfo ?? ((message) => log.info(message));
    if (options.signal?.aborted) {
        throw new CancelledError('Authentication cancelled');
    }
    // Already configured and accepted by the host → nothing to do.
    try {
        const settings = resolveSettings({ ...options.overrides, profile: profileName, configPath: filename }, env);
        const validation = await validateConnection({
            siteUrl: settings.siteUrl,
            token: settings.token,
            backend: settings.backend,
            allowInsecure: settings.allowInsecure,
            fetchImpl: options.fetchImpl,
            timeoutMs: 15000,
        });
        return { profileName, backend: validation.backend, siteUrl: settings.siteUrl };
    }
    catch (error) {
        if (options.signal?.aborted || isAbortError(error)) {
            throw new CancelledError('Authentication cancelled');
        }
        log.debug('Existing NV oOS configuration is missing or not valid; starting the connect flow.');
    }
    return runLoopbackConnect({
        profileName,
        configPath: filename,
        fetchImpl: options.fetchImpl,
        timeoutMs: options.timeoutMs,
        openBrowser: options.openBrowser,
        onInfo: info,
        signal: options.signal,
    });
}
function runLoopbackConnect(options) {
    const timeoutMs = options.timeoutMs && options.timeoutMs > 0 ? options.timeoutMs : DEFAULT_SETUP_TIMEOUT_MS;
    const openBrowser = options.openBrowser ?? defaultOpenBrowser;
    return new Promise((resolve, reject) => {
        let settled = false;
        let timer;
        const server = http.createServer((req, res) => {
            void handleRequest(req, res);
        });
        const finish = (callback) => {
            if (settled) {
                return;
            }
            settled = true;
            if (timer) {
                clearTimeout(timer);
            }
            options.signal?.removeEventListener('abort', onAbort);
            server.close();
            callback();
        };
        const onAbort = () => {
            finish(() => reject(new CancelledError('Authentication cancelled')));
        };
        const handleRequest = async (req, res) => {
            const method = req.method ?? 'GET';
            const url = req.url ?? '/';
            if (method === 'GET' && (url === '/' || url.startsWith('/?'))) {
                res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' });
                res.end(connectPage());
                return;
            }
            if (method === 'POST' && url === '/connect') {
                const rawBody = await readBody(req);
                if (rawBody === null) {
                    res.writeHead(413, { 'Content-Type': 'text/plain; charset=utf-8' });
                    res.end('Request too large.');
                    return;
                }
                const contentType = String(req.headers['content-type'] ?? '').toLowerCase();
                const fields = parseBody(rawBody, contentType);
                const siteUrlInput = (fields.site_url ?? '').trim();
                const tokenInput = (fields.token ?? '').trim();
                const assistantInput = (fields.assistant_id ?? '').trim();
                if (siteUrlInput === '' || tokenInput === '') {
                    res.writeHead(400, { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' });
                    res.end(connectPage('Site URL and credential are required.', siteUrlInput, assistantInput));
                    return;
                }
                let assistantId;
                if (assistantInput !== '') {
                    if (!/^\d+$/.test(assistantInput)) {
                        res.writeHead(400, { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' });
                        res.end(connectPage('Assistant id must be a number.', siteUrlInput, assistantInput));
                        return;
                    }
                    const parsed = Number.parseInt(assistantInput, 10);
                    if (parsed > 0) {
                        assistantId = parsed;
                    }
                }
                try {
                    const validation = await validateConnection({
                        siteUrl: siteUrlInput,
                        token: tokenInput,
                        fetchImpl: options.fetchImpl,
                        timeoutMs: 15000,
                    });
                    const profile = {
                        site_url: validation.initializeResult ? normalizeSiteUrl(siteUrlInput) : siteUrlInput,
                        token: tokenInput,
                        backend: validation.backend,
                    };
                    if (assistantId !== undefined) {
                        profile.assistant_id = assistantId;
                    }
                    saveProfile(options.profileName, profile, options.configPath);
                    res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' });
                    res.end(successPage(profile.site_url ?? siteUrlInput, validation.backend));
                    const result = {
                        profileName: options.profileName,
                        backend: validation.backend,
                        siteUrl: profile.site_url ?? normalizeSiteUrl(siteUrlInput),
                    };
                    finish(() => resolve(result));
                }
                catch (error) {
                    const message = error instanceof JsonRpcError || error instanceof Error
                        ? error.message
                        : 'Could not connect to the NV oOS site.';
                    res.writeHead(400, { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' });
                    res.end(connectPage(message, siteUrlInput, assistantInput));
                }
                return;
            }
            res.writeHead(404, { 'Content-Type': 'text/plain; charset=utf-8' });
            res.end('Not found');
        };
        server.on('error', (error) => {
            finish(() => reject(new JsonRpcError(ErrorCodes.AUTH_REQUIRED, `Could not start the local sign-in server: ${error.message}`)));
        });
        server.listen(0, '127.0.0.1', () => {
            if (settled) {
                return;
            }
            const address = server.address();
            if (address === null || typeof address === 'string') {
                finish(() => reject(new JsonRpcError(ErrorCodes.INTERNAL_ERROR, 'Could not determine loopback port.')));
                return;
            }
            const url = `http://127.0.0.1:${address.port}/`;
            options.onInfo(`Open this URL to connect NV oOS: ${url}`);
            try {
                openBrowser(url);
            }
            catch {
                // Tolerated; the URL was printed to stderr.
            }
            timer = setTimeout(() => {
                finish(() => reject(new JsonRpcError(ErrorCodes.AUTH_REQUIRED, 'Authentication timed out. Run `nvoos-acp --setup` in a terminal instead.')));
            }, timeoutMs);
            if (options.signal) {
                if (options.signal.aborted) {
                    onAbort();
                }
                else {
                    options.signal.addEventListener('abort', onAbort, { once: true });
                }
            }
        });
    });
}
function readBody(req) {
    return new Promise((resolve) => {
        const chunks = [];
        let size = 0;
        req.on('data', (chunk) => {
            size += chunk.length;
            if (size > 16384) {
                req.destroy();
                resolve(null);
                return;
            }
            chunks.push(chunk);
        });
        req.on('end', () => resolve(Buffer.concat(chunks).toString('utf8')));
        req.on('error', () => resolve(''));
    });
}
function parseBody(raw, contentType) {
    if (contentType.includes('application/json')) {
        try {
            const parsed = JSON.parse(raw);
            if (isRecord(parsed)) {
                const out = {};
                for (const [key, value] of Object.entries(parsed)) {
                    if (typeof value === 'string' || typeof value === 'number') {
                        out[key] = String(value);
                    }
                }
                return out;
            }
        }
        catch {
            return {};
        }
    }
    const params = new URLSearchParams(raw);
    const out = {};
    for (const [key, value] of params.entries()) {
        out[key] = value;
    }
    return out;
}
async function promptLine(question, hidden = false, streams = {}) {
    const input = (streams.input ?? process.stdin);
    const output = (streams.output ?? process.stderr);
    output.write(question);
    if (hidden && input.isTTY) {
        return new Promise((resolve, reject) => {
            const wasRaw = Boolean(input.isRaw);
            input.setRawMode(true);
            input.resume();
            input.setEncoding('utf8');
            let value = '';
            const cleanup = () => {
                input.removeListener('data', onData);
                input.setRawMode(wasRaw);
                input.pause();
            };
            const onData = (chunk) => {
                for (const character of chunk) {
                    if (character === '\u0003') {
                        cleanup();
                        output.write('\n');
                        reject(new CancelledError('Setup cancelled'));
                        return;
                    }
                    if (character === '\r' || character === '\n') {
                        cleanup();
                        output.write('\n');
                        resolve(value);
                        return;
                    }
                    if (character === '\u007f' || character === '\b') {
                        value = value.slice(0, -1);
                        continue;
                    }
                    if (character >= ' ') {
                        value += character;
                    }
                }
            };
            input.on('data', onData);
        });
    }
    return new Promise((resolve) => {
        const rl = readline.createInterface({
            input,
            output: hidden ? undefined : output,
            terminal: Boolean(!hidden && input.isTTY),
        });
        rl.question('', (answer) => {
            rl.close();
            resolve(answer);
        });
    });
}
/**
 * One readline interface shared across every prompt, so a piped stdin that
 * delivers multiple lines in a single chunk never loses buffered lines.
 */
function createPipedLineReader(input, output) {
    const rl = readline.createInterface({ input, terminal: false });
    const iterator = rl[Symbol.asyncIterator]();
    return {
        async ask(question, _hidden) {
            output.write(question);
            const next = await iterator.next();
            return next.done ? '' : String(next.value);
        },
        close() {
            rl.close();
        },
    };
}
/**
 * `nvoos-acp --setup`: terminal auth prompts (site URL, hidden credential,
 * optional assistant), validate against the host, write the 0600 config.
 */
export async function setupInteractive(options = {}) {
    const env = options.env ?? process.env;
    const filename = options.configPath ?? options.overrides?.configPath ?? configPath(env);
    const profileName = options.profileName ?? resolveProfileName({ ...options.overrides, configPath: filename }, env);
    const streams = options.streams ?? {};
    let existingProfile = {};
    try {
        existingProfile = loadConfig(filename).profiles[profileName] ?? {};
    }
    catch (error) {
        log.warn(error instanceof Error ? error.message : 'Existing config file could not be read.');
    }
    const inputSiteDefault = options.overrides?.site ?? env.NVOOS_SITE_URL ?? existingProfile.site_url ?? '';
    const flagToken = options.overrides?.token ?? '';
    const envToken = env.NVOOS_TOKEN ?? '';
    let token = flagToken !== '' ? flagToken : envToken;
    if (flagToken !== '') {
        log.warn('Passing a token on the command line exposes it in shell history and process listings; prefer NVOOS_TOKEN or the hidden prompt.');
    }
    const assistantDefault = options.overrides?.assistant !== undefined
        ? String(options.overrides.assistant)
        : env.NVOOS_ASSISTANT !== undefined
            ? String(env.NVOOS_ASSISTANT)
            : existingProfile.assistant_id !== undefined
                ? String(existingProfile.assistant_id)
                : '';
    const input = streams.input ?? process.stdin;
    const output = streams.output ?? process.stderr;
    const isTTY = Boolean(input.isTTY);
    const piped = isTTY ? undefined : createPipedLineReader(input, output);
    const ask = (question, hidden) => piped ? piped.ask(question, hidden) : promptLine(question, hidden, streams);
    let siteInput = (options.overrides?.site ?? env.NVOOS_SITE_URL ?? existingProfile.site_url ?? '').trim();
    let assistantInput = assistantDefault;
    let lastError;
    try {
        for (let attempt = 0; attempt < 5; attempt++) {
            if (siteInput === '') {
                siteInput = (await ask(inputSiteDefault !== '' ? `Site URL [${inputSiteDefault}]: ` : 'Site URL: ', false)).trim();
                if (siteInput === '') {
                    siteInput = inputSiteDefault;
                }
            }
            if (token === '') {
                token = (await ask('Credential (hidden): ', true)).trim();
            }
            const assistantAnswer = assistantInput !== ''
                ? assistantInput
                : (await ask('Assistant id (optional, blank for site default): ', false)).trim();
            assistantInput = assistantAnswer;
            if (siteInput === '' || token === '') {
                lastError = new Error('Site URL and credential are required.');
                log.error('Site URL and credential are required.');
                if (!isTTY) {
                    throw lastError;
                }
                siteInput = '';
                token = '';
                continue;
            }
            let assistantId;
            if (assistantInput !== '' && assistantInput !== '0') {
                if (!/^\d+$/.test(assistantInput)) {
                    log.error('Assistant id must be a number.');
                    if (!isTTY) {
                        throw new Error('Assistant id must be a number.');
                    }
                    assistantInput = '';
                    continue;
                }
                const parsed = Number.parseInt(assistantInput, 10);
                if (parsed > 0) {
                    assistantId = parsed;
                }
            }
            try {
                const validation = await validateConnection({
                    siteUrl: siteInput,
                    token,
                    fetchImpl: options.fetchImpl,
                    allowInsecure: Boolean(options.allowInsecure),
                });
                const profile = {
                    site_url: normalizeSiteUrl(siteInput, Boolean(options.allowInsecure)),
                    token,
                    backend: validation.backend,
                };
                if (assistantId !== undefined) {
                    profile.assistant_id = assistantId;
                }
                saveProfile(profileName, profile, filename);
                output.write(`nvoos-acp: connected to ${profile.site_url} (${validation.backend} backend); profile "${profileName}" saved to ${filename}.\n`);
                return {
                    profileName,
                    siteUrl: profile.site_url ?? siteInput,
                    backend: validation.backend,
                    configPath: filename,
                };
            }
            catch (error) {
                lastError = error;
                log.error(error instanceof Error ? error.message : 'Connection validation failed.');
                if (!isTTY) {
                    throw error;
                }
                // Reset prompted values for another attempt, keeping flag/env inputs.
                if (options.overrides?.site === undefined && env.NVOOS_SITE_URL === undefined) {
                    siteInput = '';
                }
                if (flagToken === '' && envToken === '') {
                    token = '';
                }
                assistantInput = assistantDefault;
            }
        }
        throw lastError instanceof Error ? lastError : new Error('Setup failed.');
    }
    finally {
        piped?.close();
    }
}
/**
 * `nvoos-acp --check`: connectivity, bridge version, auth and optional
 * assistant lookup (a temporary session is created then deleted).
 */
export async function checkConnection(options = {}) {
    const env = options.env ?? process.env;
    const overrides = { ...(options.overrides ?? {}) };
    if (options.configPath) {
        overrides.configPath = options.configPath;
    }
    const settings = resolveSettings(overrides, env);
    const validation = await validateConnection({
        siteUrl: settings.siteUrl,
        token: settings.token,
        backend: settings.backend,
        allowInsecure: settings.allowInsecure,
        fetchImpl: options.fetchImpl,
    });
    const result = {
        siteUrl: settings.siteUrl,
        backend: validation.backend,
        bridgeVersion: validation.bridgeVersion,
    };
    if (settings.assistantId !== undefined) {
        const client = new NvOosBridgeClient({
            siteUrl: settings.siteUrl,
            token: settings.token,
            backend: validation.backend,
            allowInsecure: settings.allowInsecure,
            fetchImpl: options.fetchImpl,
        });
        const created = await client.unary('session/new', {
            cwd: settings.cwd ?? '/',
            mcpServers: [],
            _meta: { nvoos: { assistant_id: settings.assistantId } },
        });
        result.assistantId = settings.assistantId;
        if (isRecord(created) && Array.isArray(created.configOptions)) {
            for (const option of created.configOptions) {
                if (!isRecord(option) || option.id !== 'assistant' || !Array.isArray(option.options)) {
                    continue;
                }
                for (const entry of option.options) {
                    if (isRecord(entry) && String(entry.value) === String(settings.assistantId) && typeof entry.name === 'string') {
                        result.assistantName = entry.name;
                    }
                }
            }
        }
        if (isRecord(created) && typeof created.sessionId === 'string' && created.sessionId !== '') {
            try {
                await client.unary('session/delete', { sessionId: created.sessionId });
            }
            catch {
                log.debug('Could not remove the temporary check session.');
            }
        }
    }
    return result;
}
