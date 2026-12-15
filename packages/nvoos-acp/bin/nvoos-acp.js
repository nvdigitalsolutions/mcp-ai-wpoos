#!/usr/bin/env node
// SPDX-License-Identifier: MIT
/**
 * @fileoverview Executable entry point for the `nvoos-acp` CLI.
 *
 * Thin wrapper that invokes the compiled CLI with the process arguments and
 * maps rejected errors to a single stderr line plus a non-zero exit code.
 */
import { main } from '../dist/cli.js';

main(process.argv.slice(2)).catch((error) => {
	const message = error && typeof error === 'object' && 'message' in error ? String(error.message) : String(error);
	process.stderr.write(`nvoos-acp error: ${message}\n`);
	process.exitCode = 1;
});
