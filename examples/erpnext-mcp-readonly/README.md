# ERPNext MCP — read-only facade

A small Streamable-HTTP facade over **`@hvgllc/hvgerp-mcp`** (MIT) that exposes a
**curated read set** of ERPNext tools to NV oOS. It exists because the upstream
ships 147 tools including writes, and the NV oOS MCP app config has no per-tool
allowlist — so a read-only gate has to sit in front of it.

```
NV oOS assistant ──HTTPS──▶ this facade ──stdio──▶ @hvgllc/hvgerp-mcp ──▶ ERPNext REST
                              │
                              └── tools/list filtered, tools/call refused outside the set
```

## Why two controls

| Control | What it proves |
|---|---|
| `ALLOWED_TOOLS` in `server.py` | The assistant never sees or calls a write tool. |
| ERPNext API user role `MCP Read Only` | Even a bypass is refused by ERPNext with **403**. |

Both were verified for V5 (Proposal 187): `tools/list` returned only the 13 read
tools, a `tools/call` for `erpnext_customer_create` was refused with
`-32602`, and a direct `POST /api/resource/Customer` with the same key answered
**403**.

## Audit — 2026-12-07

Every file in this directory and the pinned upstream were checked.

**Upstream `@hvgllc/hvgerp-mcp@3.10.0`** (`npm pack`, integrity checked):

| Check | Result |
|---|---|
| Registry sha512 / sha1 | `sha512-hFbKJq8…gDcmfqW8msTgQ==` / `0ca4fdb…` — both match this README |
| Package contents | 10 files: `hvgerp-mcp.mjs`, 7 `ui-dist/*/index.html`, `package.json`, `README.md` |
| Install scripts | none (`package.json` has no `scripts`) |
| The 13 allowed tools | all present, all `readOnlyHint: true` |
| Their transport calls | `ctx.client.list()`/`.get()` → `GET /api/resource/…`; `doctype_fields` → `callMethodRaw(..., httpMethod: "GET")` |
| Dangerous primitives | `spawn` only in the optional MCP inspector launcher; `new Function` only inside bundled ajv validator codegen |
| Outbound hosts | no telemetry; URLs are schema/docs strings and React error links |
| UI viewers | no external scripts/fetches; `dangerouslySetInnerHTML` hits are React internals |

**This facade** — the audit found and fixed five gaps:

1. **Unbounded request body.** The body was drained before auth with no cap, so an
   unauthenticated `Content-Length: 10 GB` could exhaust memory. It is now
   bounded by `MCP_READONLY_MAX_BODY` (1 MiB default); an oversized body gets
   **413** without being read. The chunked parser is bounded per header, per
   chunk and in total, rejects empty/truncated chunk headers, and bounds trailers.
2. **The child inherited the whole environment**, including `MCP_AUTH_TOKEN` and
   anything else in the parent. It now gets a deny-by-default set: the OS
   variables node/npx need, the `ERPNEXT_*`/`LOG_*` passthrough, and
   `npm_config_ignore_scripts=true`. Verified live: the stub child reported no
   `MCP_AUTH_TOKEN` and no unrelated secret.
3. **No upstream reply timeout.** A hung child held the lock forever and wedged
   every later request. `ERP_MCP_TIMEOUT` (30 s) terminates the child; the call
   returns `-32603` and the next request starts a fresh child (verified).
4. **A refused write still spawned npx.** The allowlist is checked before the
   child is created.
5. **Verbose logging dumped body bytes.** It now logs lengths and headers only —
   tool arguments can carry customer names or document content.

Also: the client-creation path is lock-protected (two threads could previously
spawn two children), and the socket has a read/write timeout so a trickling
client cannot hold a thread.

**Residual, by design:** `erpnext_doc_list`/`erpnext_doc_get` can read any
DocType **the API user can read** — the facade limits *tools*, the ERPNext role
limits *doctypes*. Non-tool JSON-RPC methods (resources, prompts) are forwarded
unchanged; the upstream exposes only tools. `/health` is unauthenticated and
returns only a boolean and the tool count.

## Run

```sh
MCP_AUTH_TOKEN="$(openssl rand -hex 24)" \
ERPNEXT_URL="http://localhost:8090" \
ERPNEXT_API_KEY="…" \
ERPNEXT_API_SECRET="…" \
ERP_MCP_UPSTREAM="node /path/to/hvgerp-mcp.mjs" \
python3 server.py
```

`ERP_MCP_UPSTREAM` defaults to the **pinned** `@hvgllc/hvgerp-mcp@3.10.0`;
point it at an unpacked tarball or a mirror checkout for anything beyond a
smoke test. See "Provenance and pinning" below.

| Variable | Required | Purpose |
|---|---|---|
| `MCP_AUTH_TOKEN` | yes | Bearer token NV oOS must present. Generate a fresh one per deployment. |
| `ERPNEXT_URL` | yes | ERPNext base URL the upstream calls. |
| `ERPNEXT_API_KEY` / `ERPNEXT_API_SECRET` | yes | Read-only API user (`Authorization: token k:s`). |
| `ERP_MCP_UPSTREAM` | no | Upstream command. |
| `MCP_READONLY_HOST` / `MCP_READONLY_PORT` | no | Listen address (default `0.0.0.0:8790`). |
| `MCP_READONLY_MAX_BODY` | no | Request-body cap in bytes (default 1 MiB, max 8 MiB). |
| `MCP_READONLY_TIMEOUT` | no | Socket read/write timeout (default 30 s). |
| `ERP_MCP_TIMEOUT` | no | Upstream reply timeout (default 30 s). |

`ERPNEXT_MAX_UPLOAD_BYTES`, `ERPNEXT_METHOD_ALLOWLIST`, `MCP_LOG_LEVEL`,
`LOG_STREAM` and `LOG_TOKENS` are passed to the upstream when set; nothing else
from this process's environment is.

## Verify

```sh
# health (no auth, no secrets)
curl -s http://127.0.0.1:8790/health

# handshake + curated list
curl -s -H "Authorization: Bearer $MCP_AUTH_TOKEN" -H 'Content-Type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list","params":{}}' http://127.0.0.1:8790/

# a refused write
curl -s -H "Authorization: Bearer $MCP_AUTH_TOKEN" -H 'Content-Type: application/json' \
  -d '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"erpnext_customer_create","arguments":{}}}' \
  http://127.0.0.1:8790/
```

The transport is deliberately **not** a general-purpose MCP proxy: it forwards
one request at a time and drops server-originated messages, which is sufficient
for request/response tools and keeps the bridge small.

Tests (no upstream, no network):

```sh
python -m unittest discover -s . -p 'test_*.py' -v
```

They cover the allowlist shape, exact-name matching, tool filtering, the bearer
check (including an empty configured token), the body cap for both framings, the
chunked parser's malformed cases, the child environment, and that a refused
write never starts the upstream.

`test_http.py` starts the real server on a free port with `stub_upstream.py` as
the child and asserts the wire contract: 401 without a bearer, a filtered
`tools/list`, a forwarded read and a refused write, a header-only oversized
request answered **413 without reading the body**, chunked upload, the minimal
child environment, and a hung upstream timing out and recovering (29 tests in
total, ~2 s).

## Provenance and pinning

The upstream is a single-maintainer project (3 stars, 0 forks) and is itself a
fork of `Casys-AI/mcp-erpnext`, whose repository now returns **404**. Two names
in the same family are already gone from npm (`erpnext-mcp` was unpublished on
2026-02-04; `erpnext-mcp-server` was never published). The dependency is
therefore **mirrored and pinned**:

| Thing | Value |
|---|---|
| Mirror | [`nvdigitalsolutions/hvgerp-mcp`](https://github.com/nvdigitalsolutions/hvgerp-mcp) — unmodified fork; `main` tracks upstream |
| Version | `3.10.0` |
| Upstream commit (`gitHead`, also mirror `main`) | `d02abaa39a72e931f26720d36a4c595da3265912` |
| Registry integrity (sha512) | `sha512-hFbKJq8ovaY6//61crq+kfn0vb4p4jVy9CKp5dm/K1zD/J4QUDI45hq7Td2FQdSl1JwvVVvxWgDcmfqW8msTgQ==` |
| Registry shasum (sha1) | `0ca4fdb357754d8726970d655ad9703579297e0b` |
| Licence | MIT — keep the upstream `LICENSE` and notice |
| Provenance | npm attestation, `https://slsa.dev/provenance/v1` |

Rules:

1. **Never float.** `npx -y @hvgllc/hvgerp-mcp` resolves `latest`; pin
   `@3.10.0` (the facade's default), install the pinned tarball, or point
   `ERP_MCP_UPSTREAM` at a mirror checkout.
2. **Verify on deploy.**

   ```sh
   npm view @hvgllc/hvgerp-mcp@3.10.0 dist.integrity
   ```

   must print the sha512 above. A mismatch is a failed deploy, not a warning.
   With a lockfile, `npm audit signatures` also checks the registry signature
   and the SLSA attestation.
3. **If the registry entry disappears**, build from the mirror at `d02abaa…`
   and compare the packed tarball's SHA-1 (`sha1sum` = `0ca4fdb…`) before use.
4. **Do not patch the mirror.** The read-only policy lives in this facade; any
   genuine feature work goes on a branch of the mirror plus an upstream PR, so
   a rebase stays cheap.

## Related

- [`docs/erpnext-mcp.md`](../nvoos-frappe-bridge/docs/erpnext-mcp.md) — the
  operator runbook (registration, auth mapping, rollback).
- [`187-frappe-bridge-bench-validation-plan.md`](../../docs/project/proposals/187-frappe-bridge-bench-validation-plan.md)
  §V5 — the gate this satisfies.
