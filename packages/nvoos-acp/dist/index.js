// SPDX-License-Identifier: MIT
/**
 * @fileoverview Public API for `@nvdigitalsolutions/nvoos-acp`.
 *
 * Re-exports the stdio agent protocol, authentication/CLI helpers, bridge
 * client, configuration loaders, NDJSON framing and JSON-RPC error types.
 */
export { main, parseArgs } from './cli.js';
export { AcpAgentProtocol } from './agent/protocol-v1.js';
export { authenticateConnect, checkConnection, defaultOpenBrowser, setupInteractive, validateConnection, } from './agent/auth.js';
export { NvOosBridgeClient } from './bridge/client.js';
export { BASE_PATHS, bridgeBaseUrl, detectBackend, inferBackendFromSiteUrl, normalizeSiteUrl, } from './bridge/detect.js';
export { ConfigError, configPath, deleteProfileToken, loadConfig, resolveProfileName, resolveSettings, saveConfig, saveProfile, updateProfileBackend, } from './config.js';
export { isVerbose, log, redact, setVerbose } from './log.js';
export { CancelledError, ErrorCodes, JsonRpcError, isAbortError, isCancelledError, toJsonRpcError } from './protocol/errors.js';
export { NdjsonDecoder, decodeLine, encodeMessage } from './protocol/ndjson.js';
export { JsonRpcPeer, } from './protocol/peer.js';
export { AGENT_NAME, AGENT_TITLE, BRIDGE_VERSION, PACKAGE_NAME, PROTOCOL_VERSION, VERSION, } from './version.js';
