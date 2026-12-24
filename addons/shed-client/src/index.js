// SPDX-License-Identifier: MIT
/**
 * @fileoverview Public entry point for `@nvdigitalsolutions/nvoos-shed-client`.
 *
 * The ShedCloud MCP client: a stdio transport over `npx shedcloud mcp`, the
 * tool policy mirror (read vs write), the write gate, and the stdio→HTTP shim
 * the NV oOS gateway binds as an upstream site.
 */

export * from './shed-tools.js';
export * from './policy.js';
export * from './stdio-transport.js';
export * from './shim.js';
