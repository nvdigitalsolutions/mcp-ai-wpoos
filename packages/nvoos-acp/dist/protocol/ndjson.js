// SPDX-License-Identifier: MIT
/**
 * @fileoverview Strict newline-delimited JSON-RPC framing.
 *
 * stdout may contain only single-line JSON-RPC messages. The decoder ignores
 * blank lines, reports malformed lines separately (the peer answers a JSON-RPC
 * parse error), and never throws on bad input.
 */
export class NdjsonDecoder {
    buffer = '';
    push(chunk) {
        const text = typeof chunk === 'string' ? chunk : new TextDecoder().decode(chunk);
        this.buffer += text;
        const events = [];
        let index = this.buffer.indexOf('\n');
        while (index !== -1) {
            const line = this.buffer.slice(0, index).replace(/\r$/, '');
            this.buffer = this.buffer.slice(index + 1);
            events.push(decodeLine(line));
            index = this.buffer.indexOf('\n');
        }
        return events;
    }
    flush() {
        if (this.buffer.trim() === '') {
            this.buffer = '';
            return [];
        }
        const line = this.buffer;
        this.buffer = '';
        return [decodeLine(line)];
    }
}
export function decodeLine(line) {
    const trimmed = line.trim();
    if (trimmed === '') {
        return { type: 'empty' };
    }
    try {
        return { type: 'message', message: JSON.parse(trimmed) };
    }
    catch {
        return { type: 'parse_error', line: trimmed };
    }
}
export function encodeMessage(message) {
    return `${JSON.stringify(message)}\n`;
}
