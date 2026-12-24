# @nvdigitalsolutions/nvoos-content-graph-client

Typed, dependency-free REST client for the NV oOS Content Graph API (`nvoos-content-graph/v1`).

No WordPress globals. Injectable `fetch`, `headers` (e.g. a bearer credential), and `credentials` mode — so it works in the WordPress admin, a Node script, or the Velocity graph showcase.

## Usage

```js
import { configure, getVisualConfig, listNodes, listEdges, retrieve } from '@nvdigitalsolutions/nvoos-content-graph-client';

configure({
  baseUrl: 'https://site.example/wp-json/nvoos-content-graph/v1',
  headers: { Authorization: 'Bearer cred_XXXXX.SECRET' },
  credentials: 'omit',
});

const { visual, views } = await getVisualConfig();
const nodes = await listNodes({ per_page: 300 });
const edges = await listEdges({ per_page: 2000 });
```

## Methods

| Method | Route | Notes |
|---|---|---|
| `getGraph()` | `GET /graph` | metadata + stats |
| `getVisualConfig()` | `GET /graph/visual-config` | `{ visual, presets, height, max_nodes }` (visual carries `views`) |
| `listNodes(query)` | `GET /nodes` | paginated/filterable |
| `getNode(id)` | `GET /nodes/{id}` | node + neighbors |
| `listEdges(query)` | `GET /edges` | paginated |
| `search(query)` | `GET /search?q=` | node search |
| `retrieve(body)` | `POST /retrieve` | `{ question, ... }` |
| `resolve(query)` | `GET /resolve?ref=` | entity resolution |

All read routes accept a WordPress cookie (nonce), an NV oOS assistant credential (`Authorization: Bearer cred_…`), or a guest token (`X-WP-MCP-AI-Guest`). Write routes (`/build`, `/export`, `/sources*`) stay `manage_options` and are intentionally not wrapped by this client.

## Test

```sh
npm test   # node tests/smoke.test.mjs (mock fetch)
```

## License

MIT — see `LICENSE`.
