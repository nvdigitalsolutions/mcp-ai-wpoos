// SPDX-License-Identifier: MIT
/**
 * @fileoverview Golden-ish tests for the tool-type generator (Proposal 174
 * Phase 2). Assertions are substring-based on purpose: the exact whitespace of
 * generated output is not a contract, but the emitted types, optionality,
 * nullability, unions, ref resolution and the no-outputSchema fallback are.
 *
 * The determinism test is the one that matters most — the CI drift gate
 * compares committed output byte-for-byte, so a generator that is not
 * deterministic would fail its own gate on every run.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { build } from '../scripts/generate.mjs';

const here = path.dirname( fileURLToPath( import.meta.url ) );
const fixturePath = path.resolve( here, '../../../tests/fixtures/mcp/tools-example.json' );
const fixture = JSON.parse( readFileSync( fixturePath, 'utf8' ) );

/**
 * Render the fixture in a mode.
 *
 * @param {string} mode types | zod.
 * @return {string} Generated source.
 */
function render( mode ) {
	return build( fixture, 'example', mode, 'tools-example.json' );
}

test( 'types mode: emits a generated-file banner naming the source', () => {
	const out = render( 'types' );
	assert.match( out, /GENERATED FILE — do not edit/ );
	assert.match( out, /tools-example\.json/ );
	assert.match( out, /nvoos-tool-types --input/ );
} );

test( 'types mode: required vs optional properties', () => {
	const out = render( 'types' );
	assert.match( out, /include_groups\?: boolean;/ );
	assert.match( out, /changes: Record<string, string>;/ );
	assert.doesNotMatch( out, /changes\?:/ );
} );

test( 'types mode: carries property descriptions as doc comments', () => {
	assert.match( render( 'types' ), /\/\*\* Include the full group trees\. \*\// );
} );

test( 'types mode: type-array nullability', () => {
	assert.match( render( 'types' ), /active_theme\?: string \| null;/ );
} );

test( 'types mode: anyOf-null nullability', () => {
	assert.match( render( 'types' ), /cursor\?: string \| null;/ );
} );

test( 'types mode: enum becomes a literal union', () => {
	assert.match(
		render( 'types' ),
		/status: "draft" \| "publish" \| "any";/
	);
} );

test( 'types mode: arrays of primitives', () => {
	assert.match( render( 'types' ), /ids\?: number\[\];/ );
} );

test( 'types mode: a map schema keeps its value type', () => {
	assert.match( render( 'types' ), /semantic: Record<string, string>;/ );
} );

test( 'types mode: an untyped property becomes unknown', () => {
	assert.match( render( 'types' ), /meta\?: unknown;/ );
} );

test( 'types mode: $ref resolves to a named local type', () => {
	const out = render( 'types' );
	assert.match( out, /report\?: ChangeReport;/ );
	assert.match( out, /export type ChangeReport = \{/ );
	assert.match( out, /docs: Array<CatalogDoc>|docs: CatalogDoc\[\]/ );
} );

test( 'types mode: a tool with no outputSchema yields unknown, not any', () => {
	const out = render( 'types' );
	assert.match( out, /export type ThemeApplyResult = unknown;/ );
	assert.match( out, /No outputSchema declared/ );
	assert.doesNotMatch( out, /ThemeApplyResult = any;/ );
} );

test( 'types mode: emits a slug union and a slug-to-types map', () => {
	const out = render( 'types' );
	assert.match( out, /export type ExampleToolName =/ );
	for ( const slug of [ 'tokens_get', 'tokens_set', 'theme_apply', 'catalog_query' ] ) {
		assert.match( out, new RegExp( `"${ slug }"` ) );
	}
	assert.match( out, /export interface ExampleToolMap \{/ );
	assert.match( out, /"tokens_get": \{ args: TokensGetArgs; result: TokensGetResult \};/ );
} );

test( 'zod mode: imports zod and emits schemas plus inferred types', () => {
	const out = render( 'zod' );
	assert.match( out, /import \{ z \} from 'zod';/ );
	assert.match( out, /export const TokensGetArgsSchema = z\.object\(/ );
	assert.match( out, /export type TokensGetArgs = z\.infer<typeof TokensGetArgsSchema>;/ );
} );

test( 'zod mode: a map schema becomes z.record', () => {
	assert.match( render( 'zod' ), /semantic: z\.record\(z\.string\(\)\)/ );
} );

test( 'zod mode: optionality, enum, nullability, unknown and strictness', () => {
	const out = render( 'zod' );
	assert.match( out, /\.optional\(\)/ );
	assert.match( out, /z\.enum\(\["draft","publish","any"\]\)/ );
	assert.match( out, /\.nullable\(\)/ );
	assert.match( out, /z\.unknown\(\)/ );
	assert.match( out, /\.strict\(\)/ );
	assert.match( out, /\.int\(\)/ );
} );

test( 'zod mode: descriptions become .describe() calls', () => {
	assert.match( render( 'zod' ), /\.describe\("Include the full group trees\."\)/ );
} );

test( 'generation is deterministic', () => {
	assert.equal( render( 'types' ), render( 'types' ) );
	assert.equal( render( 'zod' ), render( 'zod' ) );
} );

test( 'an empty tool list is an error, not an empty file', () => {
	assert.throws( () => build( { tools: [] }, 'x', 'types', 'f.json' ), /no tools/ );
} );
