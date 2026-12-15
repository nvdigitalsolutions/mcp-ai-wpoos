// SPDX-License-Identifier: MIT
/**
 * @fileoverview Command-line front door.
 *
 * Default mode is the ACP v1 stdio agent: stdin carries newline-delimited
 * JSON-RPC from the editor client and stdout carries strictly NDJSON replies,
 * notifications and server→client requests. Diagnostics never touch stdout.
 * `--setup` and `--check` are terminal-only helpers (terminal auth and
 * connectivity diagnostics) and exit before any stdio service starts.
 */
import { checkConnection, setupInteractive } from './agent/auth.js';
import { AcpAgentProtocol } from './agent/protocol-v1.js';
import { log, setVerbose } from './log.js';
import { NdjsonDecoder } from './protocol/ndjson.js';
import { JsonRpcPeer } from './protocol/peer.js';
import { PACKAGE_NAME, VERSION } from './version.js';
class CliUsageError extends Error {
    constructor(message) {
        super(message);
        this.name = 'CliUsageError';
    }
}
const VALUE_FLAGS = new Set([
    '--profile',
    '--site',
    '--token',
    '--backend',
    '--assistant',
    '--config',
    '--cwd',
]);
export function parseArgs(argv) {
    const parsed = {
        help: false,
        version: false,
        setup: false,
        check: false,
        verbose: false,
        overrides: {},
    };
    for (let index = 0; index < argv.length; index++) {
        const raw = argv[index] ?? '';
        let name = raw;
        let inlineValue;
        const equals = raw.indexOf('=');
        if (raw.startsWith('--') && equals !== -1) {
            name = raw.slice(0, equals);
            inlineValue = raw.slice(equals + 1);
        }
        const takeValue = () => {
            if (inlineValue !== undefined) {
                return inlineValue;
            }
            const next = argv[index + 1];
            if (next === undefined) {
                throw new CliUsageError(`Option ${name} requires a value.`);
            }
            index++;
            return next;
        };
        switch (name) {
            case '--help':
            case '-h':
                parsed.help = true;
                break;
            case '--version':
            case '-v':
                parsed.version = true;
                break;
            case '--setup':
                parsed.setup = true;
                break;
            case '--check':
                parsed.check = true;
                break;
            case '--verbose':
            case '--debug':
                parsed.verbose = true;
                break;
            case '--allow-insecure':
                parsed.overrides.allowInsecure = true;
                break;
            case '--profile':
                parsed.overrides.profile = takeValue();
                break;
            case '--site':
                parsed.overrides.site = takeValue();
                break;
            case '--token':
                parsed.overrides.token = takeValue();
                break;
            case '--backend':
                parsed.overrides.backend = takeValue();
                break;
            case '--assistant':
                parsed.overrides.assistant = takeValue();
                break;
            case '--config':
                parsed.overrides.configPath = takeValue();
                break;
            case '--cwd':
                parsed.overrides.cwd = takeValue();
                break;
            default:
                if (VALUE_FLAGS.has(name)) {
                    throw new CliUsageError(`Option ${name} requires a value.`);
                }
                throw new CliUsageError(`Unknown option: ${raw}`);
        }
        if (inlineValue !== undefined && !VALUE_FLAGS.has(name)) {
            throw new CliUsageError(`Option ${name} does not take a value.`);
        }
    }
    return parsed;
}
function helpText() {
    return `nvoos-acp ${VERSION} — ACP v1 stdio adapter for NV oOS (${PACKAGE_NAME})

Usage:
  nvoos-acp                       Run the ACP agent over stdio (default)
  nvoos-acp --setup               Connect a site and save credentials
  nvoos-acp --check               Verify connectivity and configuration
  nvoos-acp --help                Show this help
  nvoos-acp --version             Print the version

Options:
  --profile <name>       Profile to use (default: "default")
  --site <url>           Site URL (https://…, or http://localhost)
  --token <credential>   Credential (prefer NVOOS_TOKEN or --setup)
  --backend <wp|laravel> Force the host backend
  --assistant <id>       Default assistant id
  --config <path>        Config file (default: ~/.config/nvoos-acp/config.json)
  --cwd <path>           Default working directory for new sessions
  --allow-insecure       Allow http:// for non-localhost hosts (development only)
  --verbose              Verbose diagnostics on stderr
  --debug                Alias for --verbose

Environment:
  NVOOS_SITE_URL, NVOOS_TOKEN, NVOOS_BACKEND, NVOOS_ASSISTANT,
  NVOOS_PROFILE, NVOOS_ACP_CONFIG, NVOOS_ACP_DEBUG
`;
}
function writeLine(stream, text) {
    stream.write(`${text}\n`);
}
function errorMessage(error) {
    return error instanceof Error ? error.message : String(error);
}
function attachStreamGuards(stdout) {
    if (typeof stdout.on === 'function') {
        stdout.on('error', (error) => {
            // A client closing its end of the pipe is a normal shutdown, not a crash.
            if (error.code !== 'EPIPE') {
                log.debug('stdout error:', error);
            }
        });
    }
    process.on('SIGPIPE', () => {
        // Node ignores SIGPIPE by default; registering a no-op keeps it ignored.
    });
}
function dispatchEvents(peer, events) {
    for (const event of events) {
        if (event.type === 'message') {
            peer.handleMessage(event.message);
        }
        else if (event.type === 'parse_error') {
            peer.sendParseError();
        }
    }
}
function runStdioAgent(parsed, stdin, stdout) {
    attachStreamGuards(stdout);
    const decoder = new NdjsonDecoder();
    const peer = new JsonRpcPeer({
        write: (message) => {
            stdout.write(message);
        },
        onError: (error) => {
            log.debug('peer error:', error);
        },
    });
    const protocol = new AcpAgentProtocol({
        peer,
        configPath: parsed.overrides.configPath,
        cliOverrides: parsed.overrides,
        env: process.env,
    });
    protocol.register();
    const input = stdin;
    if (typeof input.setEncoding === 'function') {
        input.setEncoding('utf8');
    }
    input.on('data', (chunk) => {
        try {
            dispatchEvents(peer, decoder.push(chunk));
        }
        catch (error) {
            log.debug('input dispatch error:', error);
        }
    });
    input.on('error', (error) => {
        log.debug('stdin error:', error);
    });
    let shutdownStarted = false;
    const shutdown = () => {
        if (shutdownStarted) {
            return;
        }
        shutdownStarted = true;
        try {
            dispatchEvents(peer, decoder.flush());
        }
        catch (error) {
            log.debug('flush error:', error);
        }
        protocol.close();
        peer.close();
        // Let pending stdout writes drain naturally; force exit if a socket
        // lingers after the client closed stdin.
        const force = setTimeout(() => {
            process.exit(0);
        }, 2000);
        if (typeof force.unref === 'function') {
            force.unref();
        }
    };
    input.on('end', shutdown);
    input.on('close', () => {
        if (!shutdownStarted) {
            shutdown();
        }
    });
    if (typeof input.resume === 'function') {
        input.resume();
    }
}
/**
 * Run the adapter CLI. `--setup` and `--check` resolve after their work is
 * done; stdio mode attaches listeners and returns immediately.
 */
export async function main(argv, io = {}) {
    const stdin = io.stdin ?? process.stdin;
    const stdout = io.stdout ?? process.stdout;
    const stderr = io.stderr ?? process.stderr;
    let parsed;
    try {
        parsed = parseArgs(argv);
    }
    catch (error) {
        if (error instanceof CliUsageError) {
            writeLine(stderr, `nvoos-acp error: ${error.message}`);
            writeLine(stderr, 'Run `nvoos-acp --help` for usage.');
            process.exitCode = 2;
            return;
        }
        throw error;
    }
    setVerbose(parsed.verbose || Boolean(process.env.NVOOS_ACP_DEBUG));
    if (parsed.help) {
        stdout.write(helpText());
        return;
    }
    if (parsed.version) {
        writeLine(stdout, `nvoos-acp ${VERSION}`);
        return;
    }
    if (parsed.setup && parsed.check) {
        writeLine(stderr, 'nvoos-acp error: --setup and --check cannot be combined.');
        process.exitCode = 2;
        return;
    }
    if (parsed.overrides.token !== undefined) {
        log.warn('Passing a token on the command line exposes it in shell history and process listings; prefer NVOOS_TOKEN or --setup.');
    }
    if (parsed.setup) {
        try {
            await setupInteractive({
                overrides: parsed.overrides,
                configPath: parsed.overrides.configPath,
                allowInsecure: parsed.overrides.allowInsecure,
                env: process.env,
            });
        }
        catch (error) {
            writeLine(stderr, `nvoos-acp error: ${errorMessage(error)}`);
            process.exitCode = 1;
        }
        return;
    }
    if (parsed.check) {
        try {
            const result = await checkConnection({
                overrides: parsed.overrides,
                configPath: parsed.overrides.configPath,
                env: process.env,
            });
            writeLine(stderr, `site: ${result.siteUrl}`);
            writeLine(stderr, `backend: ${result.backend}`);
            writeLine(stderr, `bridgeVersion: ${result.bridgeVersion}`);
            if (result.assistantId !== undefined) {
                const label = result.assistantName ? `${result.assistantId} (${result.assistantName})` : String(result.assistantId);
                writeLine(stderr, `assistant: ${label}`);
            }
        }
        catch (error) {
            writeLine(stderr, `nvoos-acp error: ${errorMessage(error)}`);
            process.exitCode = 1;
        }
        return;
    }
    runStdioAgent(parsed, stdin, stdout);
}
