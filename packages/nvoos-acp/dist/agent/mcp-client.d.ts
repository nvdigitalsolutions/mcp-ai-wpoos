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
export interface McpEnvVariable {
    name: string;
    value: string;
}
export interface McpServerConfig {
    name: string;
    command: string;
    args: string[];
    env: McpEnvVariable[];
}
/**
 * Validate and normalise ACP `mcpServers`. Only stdio entries are supported;
 * http/sse/acp transports are rejected because the adapter does not advertise
 * `mcpCapabilities` for them. Error messages never include env values.
 */
export declare function parseMcpServers(value: unknown): McpServerConfig[];
/**
 * One launched stdio MCP server, initialised with an MCP `initialize`
 * handshake and the `notifications/initialized` follow-up.
 */
export declare class McpStdioClient {
    private readonly child;
    readonly name: string;
    private closed;
    private constructor();
    static connect(config: McpServerConfig, timeoutMs?: number): Promise<McpStdioClient>;
    close(): void;
}
