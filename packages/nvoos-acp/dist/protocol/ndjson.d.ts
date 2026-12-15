/**
 * @fileoverview Strict newline-delimited JSON-RPC framing.
 *
 * stdout may contain only single-line JSON-RPC messages. The decoder ignores
 * blank lines, reports malformed lines separately (the peer answers a JSON-RPC
 * parse error), and never throws on bad input.
 */
export type DecodeEvent = {
    type: 'message';
    message: unknown;
} | {
    type: 'parse_error';
    line: string;
} | {
    type: 'empty';
};
export declare class NdjsonDecoder {
    private buffer;
    push(chunk: string | Uint8Array): DecodeEvent[];
    flush(): DecodeEvent[];
}
export declare function decodeLine(line: string): DecodeEvent;
export declare function encodeMessage(message: unknown): string;
