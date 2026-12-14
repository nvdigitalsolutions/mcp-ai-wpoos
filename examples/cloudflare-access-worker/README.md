# Cloudflare Access Worker — MCP Gateway private plane

A zero-dependency Cloudflare Worker that sits behind a hostname-based
Cloudflare Access application and forwards authenticated requests to the
public NV oOS MCP Gateway (`https://mcp.nvoos.pro`).

It exists because a Cloudways Velocity app supports one custom domain, and the
gateway already uses `mcp.nvoos.pro`. The private hostname therefore needs a
front door rather than a second app domain. Access runs before the Worker; the
Worker forwards the signed `Cf-Access-Jwt-Assertion` header, and the gateway
verifies it (0.4.0), mapping the caller to `access:<sub>` or
`access:svc:<client-id>`.

**This directory is not imported by the gateway.** It is a separate deployment
artifact.

## Deploy without an API key

1. Create the Worker in the Cloudflare dashboard.
2. Paste `src/index.js` into the editor (Quick Edit). The file is plain ESM
   with no build step.
3. Add a Worker Custom Domain for the private hostname
   (`mcp-private.nvoos.pro`, or the fallback hostname in the owner runbook).
4. Create the hostname-based Access application and policies **first** if you
   can, so the hostname is never exposed without Access.

No `wrangler.toml` is included on purpose: deploying with Wrangler requires an
authenticated write credential. The dashboard paste path needs none. If you
prefer Wrangler for local iteration, `npx wrangler dev` works against
`src/index.js`; keep the deployment decision separate.

## Test

```bash
npm test
```

The suite uses Node's built-in test runner and a fake fetch. It needs no
dependencies, no network, and no Cloudflare account.

Canonical runbook:
[`docs/operations/deployment/mcp-gateway-owner-cutover-checklist.md`](../../docs/operations/deployment/mcp-gateway-owner-cutover-checklist.md).
