# The FORGE:tokens span is replaced, never merged

`tokens_apply` (and the scaffold) rewrite the region between
`/* FORGE:tokens */` and `/* FORGE:tokens-end */` in `global.css` **wholesale**
from `renderTokenBlock()`:

```ts
const merged = { ...DEFAULT_TOKENS, ...( design ? designToTokens( design ) : {} ), ...( tokens ?? {} ) };
```

Consequences that bite:

- **A token the template declares but `DEFAULT_TOKENS` omits is deleted on the
  first apply.** The template's own `:root` block is not the source of truth —
  `DEFAULT_TOKENS` in `lib/scaffold.ts` is. `--forge-cta`, `--forge-cta-ink`,
  `--forge-cta-pad` and `--forge-cta-radius` shipped in the template's span but
  were absent from the map, so every scaffolded site lost them. The visible
  symptom was a **teal CTA**: `lib/places-ui.ts` paints directory controls with
  `var(--forge-cta, #1a6b5a)`, so an undefined token silently fell through to
  the hardcoded fallback while the rest of the site sheet drew azure.
- **Comments inside the span do not survive.** Only the `name: value` entries
  are emitted; put the rationale in `DEFAULT_TOKENS` or a reference.
- **`auditTokenBlock()` can only report drift for tokens it knows about**, so a
  missing key is invisible to the drift gate as well.

## The rule

Adding a token to a template's span means adding it to `DEFAULT_TOKENS` in the
same change. `tests/tokens-ink.test.ts` ("the template contract") asserts that
every `--forge-*` name declared between the markers is re-emitted by
`renderTokenBlock()`, so the divergence fails in CI rather than in a customer's
palette.

## Fixing a site that already lost the token

`places-ui.ts` and the base sheet both read the token with a fallback, so the
page still builds — it just paints the fallback. Either re-scaffold (which
rewrites the span from the corrected map) or add the declaration to the span by
hand; adding it **outside** the span works too, but the next `tokens_apply`
will not carry it, so prefer the span.

When a site intentionally paints a different CTA than its accent, override
`--forge-cta` / `--forge-cta-ink` in a site sheet with a more specific selector
(`html[data-<site>]`) rather than editing the generated defaults.
