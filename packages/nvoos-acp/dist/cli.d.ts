/**
 * @fileoverview Command-line front door.
 *
 * Default mode is the ACP v1 stdio agent: stdin carries newline-delimited
 * JSON-RPC from the editor client and stdout carries strictly NDJSON replies,
 * notifications and server→client requests. Diagnostics never touch stdout.
 * `--setup` and `--check` are terminal-only helpers (terminal auth and
 * connectivity diagnostics) and exit before any stdio service starts.
 */
import type { CliOverrides } from './bridge/types.js';
export interface CliIo {
    stdin?: NodeJS.ReadableStream;
    stdout?: NodeJS.WritableStream;
    stderr?: NodeJS.WritableStream;
}
interface ParsedArgs {
    help: boolean;
    version: boolean;
    setup: boolean;
    check: boolean;
    verbose: boolean;
    overrides: CliOverrides;
}
export declare function parseArgs(argv: string[]): ParsedArgs;
/**
 * Run the adapter CLI. `--setup` and `--check` resolve after their work is
 * done; stdio mode attaches listeners and returns immediately.
 */
export declare function main(argv: string[], io?: CliIo): Promise<void>;
export {};
