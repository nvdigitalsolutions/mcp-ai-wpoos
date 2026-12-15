/**
 * @fileoverview stderr-only logging with credential redaction.
 *
 * stdio ACP owns stdout exclusively: every diagnostic in this package goes to
 * stderr, and every value written there passes through `redact()` so a token
 * never leaks into a client log or a crash report.
 */
export declare function setVerbose(value: boolean): void;
export declare function isVerbose(): boolean;
/**
 * Redact known secrets and token-shaped values from text.
 */
export declare function redact(input: string, knownSecrets?: string[]): string;
export declare const log: {
    debug(...parts: unknown[]): void;
    info(...parts: unknown[]): void;
    warn(...parts: unknown[]): void;
    error(...parts: unknown[]): void;
};
