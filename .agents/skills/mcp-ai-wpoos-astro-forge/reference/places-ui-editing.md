# Editing and validating the generated Places UI (2026-12-05)

`lib/places-ui.ts` emits Astro source **as template literals**. These are the
traps that cost time while adding the directory-parity layer; the feature
contracts live in `places-preset.md`.

## Template-literal syntax

- **No literal backticks in generated comments.** The outer template ends at
  the first backtick, so a comment such as ``// card is `unknown` `` breaks the
  module. Write `unknown` without backticks.
- **No raw `${...}` in generated markup.** The generator would interpolate it
  at build time, and `tests/places-scaffold.test.ts` asserts the generated
  files contain no `${`. Use an Astro style object instead:
  `style={{ width: bar.percent + '%' }}`.
- **Escape regexes once for the outer literal.** A generated `\d` is written
  `\\d` in `places-ui.ts`. After changing a generated script, `node --check`
  the emitted module.

## Fuzzy-edit hazard

Several component generators start with the same header shape:

```
function placeCard(): string {
function placeFacts(): string {
function placeReviews(): string {
```

An edit anchored only on `function placeFacts(): string {` fuzzy-matched
`placeCard` and spliced two templates together (2026-12-05), producing
duplicate functions and a missing header. Anchor on the function name **plus
its first generated import or tag**, for example
`function placeFacts(): string {\n\treturn \`---\nimport type { PlacesRecord }`.
After any large insertion:

1. list the headers (`grep "^function "`),
2. run `npm run typecheck`, and
3. parse every generated `.astro` file before continuing.

## Build-harness requirements

A minimal Astro build for the Places components needs more than the pages:

- `src/forge/places.ts` — the vendored library the components import.
- `src/lib/places.generated.ts` — `PlaceMap.astro` reads `placesConfig` for
  tile and attribution settings; a component-only harness can stub it
  (`export const placesConfig = {};`).
- `src/scripts/place-open.js` — `PlaceCard.astro` imports it. Omitting it
  fails with `Could not resolve '../../scripts/place-open.js'` before any
  component logic runs.
- The component set under test (`PlaceCard`, `PlaceMap`, `PlaceReviews`,
  `Catalogue`, `Rating`, `Breadcrumbs`). Copy the whole small set rather than
  hand-picking imports.

## Validation ladder

1. `npx vitest run tests/places.test.ts tests/places-scaffold.test.ts tests/places-migration.test.ts`
2. `npm run typecheck`
3. Parse every generated `.astro` with `@astrojs/compiler-rs` (temporary
   harness; `parse(source)` takes one argument).
4. `node --check` the emitted `place-open.js`; extract the `<script is:inline>`
   block from `Catalogue.astro` and `node --check` that too.
5. One real `astro build` per new component family (card/catalogue, map,
   reviews, booking) and assert the emitted HTML, not just the source strings.
