# Graph Showcase — forge template (Proposal 231, Track B)

A single-route, full-bleed **continuous stage** that renders a Content Graph as an
ambient lens. Built on the two Proposal 065 npm packages:

- `@nvdigitalsolutions/nvoos-content-graph-client` — typed, read-only REST data
- `@nvdigitalsolutions/nvoos-graph-theme` — the same theme/stylesheet engine the plugin uses

It is a **presentational showcase**, not a replacement for the plugin's admin explorer. It ships nothing into the `nvoos-content-graph` WordPress.org plugin ZIP.

## Configure

The page reads runtime config from `window.NVOOS_GRAPH_SHOWCASE`, injected via public env vars at build time:

| Env var | Purpose |
|---|---|
| `PUBLIC_CONTENT_GRAPH_ENDPOINT` | REST namespace base, e.g. `https://site/wp-json/nvoos-content-graph/v1` |
| `PUBLIC_CONTENT_GRAPH_TOKEN` | Optional **read-only, site-scoped** bearer credential (`cred_…`). Never commit. |
| `PUBLIC_CONTENT_GRAPH_TOUR` | `1` to auto-start the reduced-motion-gated tour |
| `PUBLIC_CONTENT_GRAPH_MAX_NODES` / `_MAX_EDGES` | Caps (default 400 / 2000) |

The credential is passed to `configure({ headers: { Authorization: 'Bearer …' } })` on the client. Use a **read-only** credential (the read routes accept assistant credentials; write routes `/build` `/export` `/sources*` stay `manage_options` and this template never calls them). For an explicitly public demo, the base plugin's guest-token path is also supported.

## Stage UX

- Full-bleed canvas; `F` toggles **Lens** (chrome recedes), `Esc` exits.
- Director rail: **view presets** (Explore / Communities / Density), **Tour** (`T`), **Lens**.
- The tour is **off by default** and disabled under `prefers-reduced-motion`.
- Keyboard parity on every control; visible focus.

## Scaffold + deploy (Velocity static tier)

```sh
# From a site profile whose url points at the WordPress site:
node scripts/forge.mjs site.json --template templates/graph-showcase --target ./showcase
cd showcase && npm install && npm run build
```

Deploy follows the `nvoos-forge-deploy` **static** contract: mirror branch `site/<name>`, flat `dist/` at repo root, `deploy.json` `{ runtime: 'static', outputDirectory: '.' }`, Velocity app (Framework `Astro-csr`, output `.`, build `npm run build`). Set `PUBLIC_CONTENT_GRAPH_ENDPOINT` + `PUBLIC_CONTENT_GRAPH_TOKEN` as the app env; `NVOOS_FORGE_NOINDEX=1` on staging.

## Notes

- Data is fetched at **runtime** (client island), so the showcase is never stale.
- Only **published** data should be exposed; the read routes already require a valid credential/guest token.
- No camera hand-tracking, no sound packs, no reel HUD — the de-novelised subset of the continuous-UI reference.

## Checks & CI

`npm run check` runs a two-step gate:

1. **`scripts/check-deps.mjs`** — preflight: both Proposal 065 packages are declared, installed, and export what the stage imports (`buildStylesheet`, `nodeColor`, `layoutPresets`, `reducedMotion` / `configure`, `getVisualConfig`, `listNodes`, `listEdges`).
2. **`astro check`** — Astro typecheck (`@astrojs/check` + `typescript` are devDependencies).

```sh
npm install
npm run check    # preflight + astro check
npm run build    # astro build (static → dist/)
```

**Local dev with `file:` pins:** a checkout that points the two packages at the
monorepo (`"file:../../../packages/nvoos-graph-theme"`) still passes — the
preflight only **warns** on a `file:` range. In CI the preflight is **strict**:
`CI=true npm run check` exits 1 if either package is still on a `file:` path, so
a shipped showcase must consume a registry range (e.g. `^1.1.0`).

**CI workflow sketch** (suggested, drop into the repo's workflow for this
template):

```yaml
- name: Graph Showcase — check + build
  working-directory: examples/nvoos-astro-forge/templates/graph-showcase
  env:
    CI: 'true'
  run: |
    npm ci
    npm run check
    npm run build
```

`astro build` emits a single static route (`dist/index.html` + `dist/_astro/*.js`).
Expect a Vite “>500 kB chunk” notice — Cytoscape is the bulk; it is expected.
