# @nvdigitalsolutions/nvoos-tool-types

Generate TypeScript types — and optional Zod schemas — from an MCP
`tools/list` payload. Fixture-driven, deterministic, **zero runtime
dependencies**.

It exists so nobody hand-writes the wire again. An MCP tool already declares
`inputSchema` and `outputSchema` as JSON Schema; those declarations *are* the
contract, and a hand-written interface beside them is a second source of truth
that drifts silently.

## Why source generation, not a runtime converter

Zod 4 ships `z.fromJSONSchema()`, but the docs mark it **experimental** and say
it may change shape. A published package should not pin an unstable API. This
tool therefore emits **source text** that you commit:

| Mode | Emits | Runtime dependency |
|---|---|---|
| `types` (default) | Pure TypeScript interfaces | **none** |
| `zod` | Zod schema source + `z.infer` types | `zod` (peer) |

In `zod` mode the type and the validator are the *same object* (`z.infer`), so
they cannot drift apart — which is the whole reason to prefer it when you also
need runtime validation.

## Use

```bash
# Capture a scope's tools first (any MCP client can do this):
#   -> save the tools/list result as tools-<scope>.json

npx nvoos-tool-types --input tools-manage.json --out src/generated --scope manage
npx nvoos-tool-types --input tools-manage.json --out src/generated --scope manage --mode zod
```

```ts
import type { ManageToolName, ManageToolMap } from './generated/manage.types';

type Args = ManageToolMap['tokens_set']['args'];
//   ^ { changes: Record<string, string> }
```

## The drift gate

Generated output is a **committed artefact**, reviewed as a diff. Regenerate in
CI and fail when the committed copy is stale:

```bash
nvoos-tool-types --input tools-manage.json --out src/generated --scope manage --check
```

`--check` writes nothing and exits `1` when the file differs from what the
schemas would now produce. That is the only mechanism that keeps types honest
once the server's schemas move.

## Scope it to an assistant

Generation is **assistant-scoped on purpose**. A single NV oOS site can expose
well over a thousand tools, past the catalog ceilings of at least two major
clients — a types module for the whole catalog would be unusable as well as
unhelpful. Pass `--scope` and a bounded payload.

## What it understands

| JSON Schema | TypeScript | Zod |
|---|---|---|
| `object` + `properties`/`required` | object literal, `?` for optional | `z.object(...)`, `.optional()` |
| `object` + `additionalProperties: {…}` | `Record<string, T>` | `z.record(...)` |
| `string`, `number`, `integer`, `boolean`, `null` | primitives | `z.string()`, `z.number().int()`, … |
| `array` + `items` | `T[]` / `Array<T>` | `z.array(...)` |
| `enum` | literal union | `z.enum([...])` |
| `const` | literal | `z.literal(...)` |
| `anyOf` / `oneOf` | union | `z.union([...])` |
| `type: [..., "null"]` or `anyOf` with `null` | `T \| null` | `.nullable()` |
| `$ref` → `$defs` / `definitions` | named local type | named local schema |
| `description` | `/** … */` | `.describe(...)` |
| `additionalProperties: false` | (structural) | `.strict()` |

**Anything else becomes `unknown`, with a comment.** Guessing a shape is worse
than admitting the schema is richer than the generator.

## A tool with no `outputSchema`

It gets `Result = unknown` and a comment saying why. `any` would silently
infect every caller; `unknown` forces the consumer to narrow, which is the
honest position when the server declares nothing.

## Fixtures

The generator is fixture-driven so CI never needs a live site. Capture a real
`tools/list` result into `tests/fixtures/mcp/tools-<scope>.json` and regenerate.
`tests/fixtures/mcp/tools-example.json` in this repository is **synthetic** — it
exists to exercise every supported shape, not to describe a real site, and says
so in its `_comment`.

## Licence

MIT. Proposal 174, Phase 2.
