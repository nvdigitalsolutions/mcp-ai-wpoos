# Proposal 225 — Gateway tool-prefix validation: reject names bound to an unbound site

**Status:** ✅ **DELIVERED** — 2026-12-22 (Option A implemented; 3 new gateway tests + tightened shed-client negative test)
**Date:** 2026-12-22
**Priority:** HIGH (authorization-adjacent routing defect; not a data breach today)
**Estimated effort:** 0.5–1 engineer-day (fix + tests + note)
**Scope:** `addons/mcp-gateway/src/routes/mcp.js` (`tools/call` name resolution) + tests; no config or protocol change
**Found in:** Proposal 200 Phase 1 negative gateway test (`addons/shed-client/tests/gateway-negative.test.js`)
**Relates to:** Proposal 055 (gateway) · Proposal 094 (policy/quotas) · Proposal 200 (Shed client — the negative test that surfaced it)
**Explicit non-goals:** changing `tools/list` prefixing, changing the multi-site `-32602` behaviour for bare names, changing OAuth/Access identity binding, or touching `namespacer.js` semantics

---

## 1. The defect (one paragraph)

A gateway key bound to **one** site (`other`) that calls a tool named for a
**different, unbound** site (`shed_shed_whoami`) has that name forwarded to
its own bound site (`other`) verbatim. The prefix is never checked against the
caller's `gatewaySites`. The unbound site (`shed`) is **not** contacted and its
data does not leak — so this is not a breach today — but the request is routed
to the wrong upstream with a name that upstream does not own, and the gateway
returns a misleading result (in my probe, a 500 `internal_error`; in the
gateway-binding harness, `other` answering a `shed_` tool).

## 2. The exact code path

`addons/mcp-gateway/src/routes/mcp.js`, `tools/call` (lines 559–566):

```js
const boundSlugs = new Set( ctx.sites );
let slug;
let toolName = name;
if ( isNamespacedFor( name, boundSlugs ) ) {          // prefix matches a BOUND slug
    const parts = splitToolName( name, boundSlugs );
    slug = parts.slug;
    toolName = parts.tool;
} else if ( 1 === ctx.sites.length ) {                 // ← the hole
    slug = ctx.sites[ 0 ];                             // single-site: bare-name passthrough
} else {
    return rpcError( id, -32602, 'Tool name must be namespaced …' );
}
```

`splitToolName( name, boundSlugs )` (in `src/utils/namespacer.js`) only tries
the **bound** slugs. So for `shed_shed_whoami` under `{ other }`:

1. `isNamespacedFor( 'shed_shed_whoami', {'other'} )` → `false` (no `other_` prefix).
2. `ctx.sites.length === 1` → **true** → `slug = 'other'`, `toolName = 'shed_shed_whoami'`.
3. The name is forwarded to `other` with the full `shed_shed_whoami` name.

`"shed"` is not in the caller's bound sites, so the gateway should have
rejected the call as an unknown/unauthorised tool name — the MCP specification
treats an unknown tool as a **protocol error** (`-32602`), and the gateway's
own multi-site branch already does exactly that for unprefixed names
(`multi-site key rejects unprefixed tool names (no smuggling)` test). The
single-site passthrough is meant for **bare** names (`make_site_a`), not for
names carrying a **foreign site prefix**.

## 3. Why it is a defect, not intended behaviour

- **Single-site passthrough is for bare names.** The existing test
  `single-site key allows bare tool names (passthrough mode)` calls
  `make_site_a` (no prefix). Routing a **prefixed** name to a site that is not
  the prefix owner is a different act.
- **Name ownership is the gateway's contract.** `tools/list` always returns
  `prefixTool(slug, …)` names (`<slug>_<tool>`). A client calling
  `shed_shed_whoami` asserts "this is `shed`'s tool". Forwarding it to `other`
  violates that assertion.
- **It masks an unauthorized attempt.** An attacker with a key bound to
  `other` can probe whether a `shed_`-prefixed name "exists" on `other` (the
  error shape differs) and can cause `other` to run unexpected tool names.
- **The fix is local and small** (§4) and cannot widen any caller's access.

## 4. The fix (options, pick one)

### Option A — reject a foreign prefix in single-site mode (recommended)

Before the `else if ( 1 === ctx.sites.length )` branch, detect a **known**
site prefix that is not in `boundSlugs` and reject it:

```js
const allSlugs = new Set( ctx.cfg.sites.keys() );
const foreign = splitToolName( name, allSlugs );   // prefix is a REAL, other site
if ( foreign && ! boundSlugs.has( foreign.slug ) ) {
    return rpcError(
        id,
        -32602,
        `Tool "${ name }" is bound to site "${ foreign.slug }", which this key cannot reach.`
    );
}
```

- **Rejects** `shed_shed_whoami` from an `other`-bound key (the defect).
- **Still allows** bare `make_site_a` in single-site mode (existing test kept).
- **Still allows** `other_*` from an `other`-bound key (keeps working).
- **No change** to multi-site behaviour.
- **Cost:** one `splitToolName(name, allSlugs)` call only when the name is not
  namespaced for any bound site — trivial.

### Option B — validate against all sites everywhere

Replace `isNamespacedFor(name, boundSlugs)` with `isNamespacedFor(name, allSlugs)`
and then check `boundSlugs.has(slug)`. More uniform, but it changes the
`tools/list`/`tools/call` symmetry contract and risks regressing the multi-site
message. **Not recommended** for a focused fix.

### Option C — document as known behaviour

Cheapest, but leaves a name-ownership hole and a misleading error. **Rejected.**

**Decision:** **Option A.**

## 5. Tests (must accompany the fix)

Add to `addons/mcp-gateway/src/routes/mcp.test.js`:

| Test | Assertion |
|---|---|
| `single-site key rejects a foreign site prefix` | key bound to `site-a`, call `site-b_x` → `-32602`, message names the foreign site, upstream **not** called |
| `single-site key still allows bare tool names` | existing test unchanged, passes |
| `single-site key still allows its own prefix` | key bound to `site-a`, call `site-a_x` → forwarded |
| `multi-site key unchanged` | existing `-32602` for bare name unchanged |

The `addons/shed-client/tests/gateway-negative.test.js` test
("a key bound to another site cannot call shed_shed_* tools") can be tightened
from "shed site not reached" to "the gateway rejects the foreign prefix with
`-32602`" once the fix lands.

## 6. Risks & mitigations

| Risk | Mitigation |
|---|---|
| A legitimate single-site bare-name caller uses a name that happens to start with a real slug prefix | The check only fires when the prefix is a **configured** site slug; bare names that don't match any configured slug pass through unchanged. Document the edge. |
| Changes the error a misconfigured client sees (500 → -32602) | Behaviour improvement; add a changelog note and a test that pins -32602. |
| Regression in multi-site path | Keep the existing multi-site tests untouched; they must still pass. |

## 7. Validation

- Run `addons/mcp-gateway` suite (`node --test src/**/*.test.js`) → must be green (37/37 baseline).
- Run `addons/shed-client` suite → must stay green (14/14), and tighten the negative test per §5.
- `bin/check-license-boundary.sh` unaffected (no new files).

### 7.1 Delivered (2026-12-22)

| Change | Where |
|---|---|
| Option A fix (`foreign` prefix check before the single-site branch) | `addons/mcp-gateway/src/routes/mcp.js` (`tools/call`) |
| 3 new tests: foreign prefix rejected + upstream not called; own prefix still allowed; multi-site unchanged | `addons/mcp-gateway/src/routes/mcp.test.js` |
| Negative test tightened to assert `-32602` + `bound to site "shed"` | `addons/shed-client/tests/gateway-negative.test.js` |

Validation run: gateway mcp **21/21**; gateway health+auth+namespacer **31/31**; shed-client **14/14**; licence boundary intact.

## 8. References

- `addons/mcp-gateway/src/routes/mcp.js` `tools/call` name resolution (~L556–573).
- `addons/mcp-gateway/src/utils/namespacer.js` `splitToolName` / `isNamespacedFor`.
- `addons/mcp-gateway/src/routes/mcp.test.js` — `multi-site key rejects unprefixed tool names (no smuggling)`; `single-site key allows bare tool names (passthrough mode)`.
- MCP spec 2025-06-18, Server Features → Tools: unknown tool is a protocol error (`-32602`); Servers **MUST** implement proper access controls; tool names are the unique identifier.
- Proposal 200 implementation plan §5 (risk row: "Gateway single-site routing gap"), surfaced by `addons/shed-client/tests/gateway-negative.test.js`.
