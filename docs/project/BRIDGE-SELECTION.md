# Which bridge do I need?

Two WordPress plugins accept form submissions from a site that is not
WordPress. They solve different halves of the same problem, and picking the
wrong one is the most common setup mistake.

- **NV oOS Forge Bridge** (`plugins/nvoos-forge-bridge/`) — **free, GPLv3,
  distributed on WordPress.org.** For a rebuilt static site whose forms should
  land in a form plugin the site already runs.
- **NV oOS Astro Bridge** (`addons/nvoos-astro-bridge/`) — **paid,
  proprietary, distributed outside WordPress.org.** For a headless storefront
  that has no form plugin, and needs WordPress to be its store of record.

## The decision

| Your situation | Use |
|---|---|
| Astro/Hugo/Eleventy rebuild of a WordPress site | **Forge Bridge** |
| The site already runs JetFormBuilder or Elementor Pro Forms | **Forge Bridge** |
| You want submissions in an existing plugin's entries screen, with its notifications and integrations | **Forge Bridge** |
| You have no form plugin, or you want no third-party form dependency | **Astro Bridge** |
| You want the bridge to own the store and email you | **Astro Bridge** |
| You need the Payload-compatible `nvoos-commerce/v1` commerce envelope | **Astro Bridge** |
| You need it from WordPress.org, free, with no licence key | **Forge Bridge** |

The short version: **Forms you already have → Forge. Forms you don't have →
Astro.**

## What is identical in both

Both bridges run the *same* public-endpoint ladder, because it lives once in
`lib/forms-core/` (MIT) and both consume it:

1. **Origin** — Fetch Metadata plus an Origin/Referer allowlist, fail closed.
2. **Proxy trust** — resolve the client address, ignoring forwarding headers
   unless the direct peer is a configured trusted proxy.
3. **Rate limit** — per resolved address, per window.
4. **Honeypot** — a filled trap is a silent discard, never an error.
5. **Timestamp** — symmetric freshness window; stale is a replay, future is a
   forgery.
6. **Captcha** — optional, fail closed, action- and hostname-pinned.
7. **Caps** — body size before parsing, then field count.
8. **Idempotency** — one logical submission per key; replay returns the recorded
   outcome.
9. **Redirect** — the no-JS fallback target, validated against the origin
   allowlist.

The **sink** is the only difference. Forge dispatches into a native form
handler; Astro writes its own private post type and notifies you. That split is
why one can be GPL and free on WordPress.org and the other can be commercial:
the paid product's value is the store, not the gate.

The ladder's behaviour is pinned by a single conformance table
(`lib/forms-core/tests/fixtures/verdicts.php`). Both suites assert against it,
so a change in one product that the other does not share fails CI rather than
shipping.

## Support boundary

| Product | Support |
|---|---|
| Forge Bridge (free) | Documentation only — no email support, no guaranteed response |
| Astro Bridge (paid) | Direct support, scoped to the current major version |

Free support has to be zero-cost or the free product subsidises itself
indefinitely. If you need a guaranteed answer, that is what the paid product is
for.

## Managed-proxy runbook

The rate limiter keys on the **resolved client address**, and the resolver
believes a forwarding header only from a trusted peer. Behind a proxy, that
trust must be configured — otherwise every request appears to come from the
proxy and **all visitors share one rate-limit bucket**.

### Symptom

Legitimate submissions start returning HTTP `429` under light traffic,
`Retry-After` keeps appearing, and the limit resets for everyone at once. One
bucket for the whole site is the signature.

### Fix

Register the proxy ranges with the filter, in a small mu-plugin:

```php
add_filter(
	'nvoos_astro_bridge_trusted_proxies',
	static function ( array $proxies ): array {
		$proxies[] = '203.0.113.0/24'; // your proxy range
		return $proxies;
	}
);
```

The Forge Bridge uses `nvoos_forge_bridge_trusted_proxies` with the same
semantics. Both default to **empty**, which is the safe default: an
unconfigured site ignores every forwarding header rather than trusting an
attacker-controlled one.

### Rules that matter

- **CIDR works** and is preferred. `10.0.0.0/8` is one entry, not 16 million.
- **List only the immediate proxy.** Adding ranges you do not control lets
  callers spoof their own address — the exact failure this gate prevents.
- **The chain is walked from the right**, skipping trusted hops, so a
  client-supplied `X-Forwarded-For` prefix cannot win.
- **A malformed hop falls back to the peer**, because a broken chain means it
  was tampered with.

### If you are not behind a proxy

Do nothing. The empty default is correct, and adding an entry you do not need
only weakens the gate.

## See also

- `lib/forms-core/README.md` — the ladder contract and how to add a captcha
  provider.
- `docs/project/proposals/171-bridge-product-architecture-proposal.md` — the
  architecture and its decisions.
