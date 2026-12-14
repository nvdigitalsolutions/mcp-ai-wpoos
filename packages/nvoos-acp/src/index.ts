// SPDX-License-Identifier: MIT
/**
 * @fileoverview Public API for `@nvdigitalsolutions/nvoos-acp`.
 *
 * Re-exports the stdio agent protocol, authentication/CLI helpers, bridge
 * client, configuration loaders, NDJSON framing and JSON-RPC error types.
 */

export { main, parseArgs, type CliIo } from './cli.js';

export { AcpAgentProtocol, type AgentProtocolOptions } from './agent/protocol-v1.js';
export {
	authenticateConnect,
	checkConnection,
	defaultOpenBrowser,
	setupInteractive,
	validateConnection,
	type CheckResult,
	type ConnectOptions,
	type PromptStreams,
	type SetupOptions,
	type ValidationResult,
} from './agent/auth.js';

export { NvOosBridgeClient, type BridgeClientOptions, type PromptStreamCallbacks } from './bridge/client.js';
export {
	BASE_PATHS,
	bridgeBaseUrl,
	detectBackend,
	inferBackendFromSiteUrl,
	normalizeSiteUrl,
	type DetectOptions,
} from './bridge/detect.js';
export type {
	AdapterConfig,
	Backend,
	BridgeRecord,
	CliOverrides,
	InitializeParams,
	PermissionOption,
	PermissionRequestEvent,
	ProfileConfig,
	RequestPermissionOutcome,
	ResolvedSettings,
} from './bridge/types.js';

export {
	ConfigError,
	configPath,
	deleteProfileToken,
	loadConfig,
	resolveProfileName,
	resolveSettings,
	saveConfig,
	saveProfile,
	updateProfileBackend,
} from './config.js';
export { isVerbose, log, redact, setVerbose } from './log.js';

export { CancelledError, ErrorCodes, JsonRpcError, isAbortError, isCancelledError, toJsonRpcError } from './protocol/errors.js';
export { NdjsonDecoder, decodeLine, encodeMessage, type DecodeEvent } from './protocol/ndjson.js';
export {
	JsonRpcPeer,
	type JsonRpcErrorObject,
	type JsonRpcId,
	type NotificationHandler,
	type PeerOptions,
	type RequestContext,
	type RequestHandler,
} from './protocol/peer.js';

export {
	AGENT_NAME,
	AGENT_TITLE,
	BRIDGE_VERSION,
	PACKAGE_NAME,
	PROTOCOL_VERSION,
	VERSION,
} from './version.js';
