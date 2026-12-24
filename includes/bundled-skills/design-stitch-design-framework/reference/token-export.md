# Token export — DESIGN.md → tokens → CSS / DTCG / theme.json

Stage 5 of the skill lands the curated framework as machine-readable tokens.

**The authoritative format is the official DESIGN.md spec** (Google Labs,
`google-labs-code/design.md`, Apache-2.0, **alpha**). Its CLI emits the
mechanical formats — prefer it over hand-writing tokens:

```sh
npx -p @google/design.md designmd lint   DESIGN.md            # validate (11 rules)
npx -p @google/design.md designmd export --format dtcg         DESIGN.md > tokens.json
npx -p @google/design.md designmd export --format css-tailwind DESIGN.md > theme.css
npx -p @google/design.md designmd spec                         # print the spec (for prompts)
```

On Windows invoke the dot-free **`designmd`** alias (the `design.md` bin name
collides with the Markdown file association); elsewhere the direct form
`npx @google/design.md <cmd> …` works. `lint` exits `1` on errors and runs 11
rules incl. `broken-ref`, `contrast-ratio` (WCAG-AA component pairs),
`missing-primary`, `orphaned-tokens`, `section-order`.

The sections below are the **parts the CLI does not cover** (WordPress
`theme.json`) plus the checks to run before committing.

## 1. Role naming

Use the DESIGN.md role names verbatim as the token names, so the mapping is
mechanical:

| DESIGN.md role | CSS custom property | DTCG token path |
|---|---|---|
| `primary` | `--color-primary` | `color.primary` |
| `on-primary` | `--color-on-primary` | `color.on-primary` |
| `surface` | `--color-surface` | `color.surface` |
| `on-surface` | `--color-on-surface` | `color.on-surface` |
| `surface-raised` | `--color-surface-raised` | `color.surface-raised` |
| `border` | `--color-border` | `color.border` |
| `success` / `warning` / `danger` | `--color-success` / `…` | `color.success` / `…` |
| `display` … `small` | `--font-size-display` … | `font.size.display` … |
| spacing steps | `--space-4` … `--space-64` | `space.4` … `space.64` |
| radii | `--radius-sm` … `--radius-full` | `radius.sm` … `radius.full` |
| elevation | `--shadow-1`, `--shadow-2` | `shadow.1`, `shadow.2` |

Prefix by category (`color-`, `font-size-`, `space-`, `radius-`, `shadow-`) and
keep the role as the suffix — never `--primary-color` + a second `--color-primary`
spelling in the same file.

## 2. CSS custom properties

The CLI's `--format css-tailwind` emits a Tailwind v4 `@theme { … }` block (with
`--color-*`, `--font-*`, `--text-*`, `--radius-*`, `--spacing-*` namespaces).
For the repo's plain `--color-*` convention (see `design-color-systems`), emit a
`:root` block with the same role names; add a `@media (prefers-color-scheme: dark)`
or `[data-theme="dark"]` block only if the brief asked for dark mode.

Rules:
- Values come from the **curated** framework, not raw Stitch HTML output.
- Use `rem` for size/spacing in product UI; `px` is acceptable for radii/borders.
- Do not add a token without a consumer in the component inventory.

## 3. WordPress `theme.json` (theme target)

The CLI does not emit WordPress `theme.json` — hand-map the curated tokens into
`settings` for a block theme:

```json
{
  "version": 3,
  "settings": {
    "color": {
      "palette": [
        { "slug": "primary", "color": "#2563EB", "name": "Primary" },
        { "slug": "on-primary", "color": "#FFFFFF", "name": "On primary" },
        { "slug": "surface", "color": "#FFFFFF", "name": "Surface" },
        { "slug": "on-surface", "color": "#171717", "name": "On surface" },
        { "slug": "border", "color": "#E5E5E5", "name": "Border" }
      ]
    },
    "typography": {
      "fontFamilies": [
        { "slug": "heading", "fontFamily": "Inter, system-ui, sans-serif", "name": "Heading" },
        { "slug": "body", "fontFamily": "Inter, system-ui, sans-serif", "name": "Body" }
      ],
      "fontSizes": [
        { "slug": "display", "size": "3rem", "name": "Display" },
        { "slug": "h1", "size": "2rem", "name": "Heading 1" },
        { "slug": "body", "size": "1rem", "name": "Body" }
      ]
    },
    "spacing": {
      "units": ["px", "rem"],
      "spacingSizes": [
        { "slug": "16", "size": "1rem", "name": "16" },
        { "slug": "24", "size": "1.5rem", "name": "24" },
        { "slug": "32", "size": "2rem", "name": "32" }
      ]
    },
    "layout": { "contentSize": "720px", "wideSize": "1120px" }
  }
}
```

- Slugs are lowercase, hyphenated role names (`on-primary`), matching the CSS
  custom-property suffixes.
- `version` matches the theme's declared `theme.json` schema version (currently
  `3` for modern block themes); if the theme already has one, merge into it and
  keep the existing `version`.
- Elementor/classic targets do not read `theme.json` — use the CSS output and
  the `design-figma-to-elementor` handoff instead.

## 4. Contrast + validation before commit

- Run `designmd lint DESIGN.md` and clear its **errors**; wire the contrast rule
  (WCAG 2.2 AA: 4.5:1 body text, 3:1 large text and UI boundaries) into the
  review — Stitch does not guarantee AA.
- Token names and values match across outputs (CSS ↔ DTCG ↔ theme.json).
- No component references a raw hex that is not also a token.
- `DESIGN.md` stays the source of truth: update it first, then re-emit.
