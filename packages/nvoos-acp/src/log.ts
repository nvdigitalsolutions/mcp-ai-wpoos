// SPDX-License-Identifier: MIT
/**
 * @fileoverview stderr-only logging with credential redaction.
 *
 * stdio ACP owns stdout exclusively: every diagnostic in this package goes to
 * stderr, and every value written there passes through `redact()` so a token
 * never leaks into a client log or a crash report.
 */

const TOKEN_PATTERNS: Array<[RegExp, string]> = [
	[/\bcred_[A-Za-z0-9]+\.[A-Za-z0-9_\-\.]+/g, 'cred_[redacted]'],
	[/\bBearer\s+[A-Za-z0-9._\-]{8,}/gi, 'Bearer [redacted]'],
	[/\bsk-[A-Za-z0-9_\-]{8,}/g, 'sk-[redacted]'],
	[/\bAIza[0-9A-Za-z_\-]{20,}/g, '[redacted]'],
];

let verbose = false;

export function setVerbose(value: boolean): void {
	verbose = value;
}

export function isVerbose(): boolean {
	return verbose || Boolean(process.env.NVOOS_ACP_DEBUG);
}

/**
 * Redact known secrets and token-shaped values from text.
 */
export function redact(input: string, knownSecrets: string[] = []): string {
	let output = input;

	for (const secret of knownSecrets) {
		if (typeof secret === 'string' && secret.length >= 4) {
			output = output.split(secret).join('[redacted]');
		}
	}

	for (const [pattern, replacement] of TOKEN_PATTERNS) {
		output = output.replace(pattern, replacement);
	}

	return output;
}

function stringify(value: unknown): string {
	if (typeof value === 'string') {
		return value;
	}
	if (value instanceof Error) {
		return value.message;
	}
	try {
		return JSON.stringify(value);
	} catch {
		return String(value);
	}
}

function write(level: string, parts: unknown[]): void {
	const envToken = process.env.NVOOS_TOKEN ? [process.env.NVOOS_TOKEN] : [];
	const message = parts.map(stringify).join(' ');
	process.stderr.write(`nvoos-acp ${level}: ${redact(message, envToken)}\n`);
}

export const log = {
	debug(...parts: unknown[]): void {
		if (isVerbose()) {
			write('debug', parts);
		}
	},
	info(...parts: unknown[]): void {
		write('info', parts);
	},
	warn(...parts: unknown[]): void {
		write('warn', parts);
	},
	error(...parts: unknown[]): void {
		write('error', parts);
	},
};
