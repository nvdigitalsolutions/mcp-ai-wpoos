# @nvdigitalsolutions/nvoos-graph-theme

Rendering-decision engine for the NV oOS Content Graph — the shared visual system consumed by the WordPress plugin explorer and by any out-of-WordPress renderer (e.g. the Velocity graph showcase).

- **Theme tokens** — dark/light/auto/admin resolution with WCAG 2.2 contrast math (`ensureContrast`, `contrastRatio`).
- **Colorblind-safe type palettes** — curated palette + deterministic algorithmic fallback for unknown node types.
- **Icons** — inline-SVG icon resolution per node type (with a monogram fallback).
- **Cytoscape stylesheet builder** — `buildStylesheet(visual, ctx)`, including the lens/depth-focus/cluster/tour classes (`cg-dim`, `cg-near`, `cg-focus`, `cg-cluster-member`, `cg-tour`).
- **Layout presets** — `fcose-balanced`, `fcose-compact`, `circle`, `grid`, `concentric`, `breadthfirst`.

Zero dependencies. No WordPress globals. ES module + `.d.ts`.

## Usage

```js
import { configure, tokens, buildStylesheet, nodeColor } from '@nvdigitalsolutions/nvoos-graph-theme';

// Inject the host (optional — defaults to browser window/document when present).
configure({ matchMedia: window.matchMedia.bind(window), icons: window.nvoosContentGraphIcons });

const visual = await fetch('/wp-json/nvoos-content-graph/v1/graph/visual-config')
  .then((r) => r.json())
  .then((d) => d.visual);

const style = buildStylesheet(visual, { cy: null });
const color = nodeColor(visual, { type: 'post', degree: 4 }, 20);
```

## Build

```sh
npm run build   # node adapt-for-npm.cjs → dist/nvoos-graph-theme.js + .d.ts
npm test        # node tests/smoke.test.mjs
```

Source lives at `plugins/nvoos-content-graph/assets/js/content-graph-theme.js`; `adapt-for-npm.cjs` converts the browser IIFE to an ES module with injectable host globals (so it runs in Node/workers/tests too).

## License

MIT — see `LICENSE`.
