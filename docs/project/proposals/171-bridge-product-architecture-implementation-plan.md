# Implementation Plan — Bridge Product Architecture (Proposal 171)

**Related (174):** [174-polyglot-boundary-and-cross-language-sdk-proposal.md](./174-polyglot-boundary-and-cross-language-sdk-proposal.md) — the bridge product consumes the same three-tier licence model.

**Companion to:** [`171-bridge-product-architecture-proposal.md`](./171-bridge-product-architecture-proposal.md) · [`171-bridge-product-architecture-research.md`](./171-bridge-product-architecture-research.md)
**Date:** 2026-11-29

---

## 0. Shape of the work

Five phases. Phase 1 is the only one that touches production behaviour in a single release; Phase 2 is the structural change; Phases 3–4 are packaging and documentation and can proceed in parallel once Phase 2 lands.

The ordering is deliberate: **close the two material findings before refactoring**, so that if extraction slips, the security posture is already correct.

| Phase | Deliverable | Risk | Blocks |
|---|---|---|---|
| 0 | Baseline + gates wired | none | 1, 2 |
| 1 | F-1 / F-2 / F-3 fixed in place | low | — |
| 2 | `lib/forms-core/` extracted, both adapters migrated | medium | — |
| 3 | Packaging + licensing + channels | low | 4 |
| 4 | Docs, positioning, support boundary | none | — |

---

## Phase 0 — Baseline and gates

**Goal:** make every claim in the proposal executable before changing anything.

1. **Capture the current verdict tables.** For each bridge, run its existing form suite and record the observed verdict for every fixture in proposal §6.4. Where a fixture has no test, add one **without changing behaviour** — including the ones that record *current* defects (specifically: an Astro test asserting that a spoofed `X-Nvoos-Client-IP` changes the rate-limit bucket, marked `@group known-issue` and pointing at F-1). Encoding the defect is what makes the fix provable.

2. **Wire `lib/forms-core/` into the licence gate.** Extend `bin/check-license-boundary.sh` with the new MIT root and its two permitted consumers:

   ```text
   lib/forms-core/src/     MIT        consumable by plugins/ and addons/
   ```

   Add the reverse assertion: no file under `plugins/nvoos-forge-bridge/` or `addons/nvoos-astro-bridge/includes/` may carry an MIT header, and no file under `lib/forms-core/` may carry GPL or proprietary.

3. **Wire `bin/check-domain-purity.php`** over `lib/forms-core/src/` — it must already pass on an empty directory, so the gate is green before the first real class is added.

4. **Add a wp.org compliance grep** to the Forge Bridge packaging step: fail if any rendered control path contains a licence-check, expiry, quota, or "upgrade to unlock" string. A pragmatic allowlist keeps documentation strings out of the failure.

**Exit criteria:** all three gates run in `composer run ci:all`; both form suites green; the known-issue fixture exists and fails in the way the proposal says it fails.

---

## Phase 1 — Close the findings in place

**Goal:** correct security posture in each product without a shared dependency. This is the phase that must ship even if Phase 2 never happens.

### 1.1 F-1 — trusted-proxy gate in the Astro Bridge (P1)

Port `client_ip()` from `plugins/nvoos-forge-bridge/includes/rest/class-nvoos-forge-bridge-forms.php` (~lines 282–333) into `addons/nvoos-astro-bridge/includes/REST/FormsController.php`.

- Add `ip_in_list()` / `ip_in_cidr()` (forge lines 345–407) to the Astro controller, or to a small shared trait if Phase 2 starts early.
- Add the filter: `nvoos_astro_bridge_trusted_proxies`, **default empty**.
- **Behaviour on upgrade:** with an empty default, `X-Nvoos-Client-IP` and `X-Forwarded-For` are ignored for every existing install. That is the safe default, and it will change the rate-limit bucket for sites behind the managed proxy — which is exactly the set of sites that should configure the filter.
- Seed the filter automatically in the managed runtime: `examples/nvoos-astro-velocity` already forwards `x-nvoos-client-ip`; the managed provisioning must add the proxy range to the filter (a `NVOOS_ASTRO_TRUSTED_PROXIES` env → constant → filter bridge). **Document this in the managed deploy runbook**, because a silent rate-limit regression on the managed tier is the one way this fix causes harm.
- Keep `X-Nvoos-client-IP` as the preferred header *after* the peer-trust check; keep `X-Forwarded-For` as the fallback.

**Tests:** peer trusted + forwarded header honoured; peer untrusted + forwarded header ignored (this is the one that inverts today's known-issue fixture); CIDR form of the trusted list; `REMOTE_ADDR` missing → `unknown` (one shared bucket, fail-safe).

### 1.2 F-2 — idempotency in the Forge Bridge (P2)

Port `find_by_idempotency()`, the `idempotency_key` reserved carrier, the fingerprint helper, and the 10-minute window from `FormsController` into the Forge controller.

- Accept the key from the **body field** (as the Astro bridge does) **and** from an `Idempotency-Key` request header (research §6.5). Header wins when both are present, and a mismatch between the two is a rejection.
- Fingerprint over `form` + sorted field pairs. A reused key with a different fingerprint must **not** silently return the first result.
- Store the key → post/result mapping in a transient with the same window as the dedupe.
- **Forge-specific caveat:** the dispatch target is a native handler that may itself be non-idempotent. The bridge's dedupe prevents a second dispatch; it cannot undo one. Document that.

**Tests:** same key + same payload → single dispatch (assert the handler call count); same key + different payload → rejected; expired key → new dispatch; header/body disagreement → rejected; separate keys → two dispatches.

### 1.3 F-3 — body-size cap in the Forge Bridge (P2)

Add `MAX_BODY_BYTES = 262144` and reject **before** parsing. In PHP, the reliable pre-parse signal is `Content-Length` plus a bounded read; treat a missing `Content-Length` as suspicious for JSON but not for `form-urlencoded` (browsers always send it).

**Tests:** 256 KB accepted; 256 KB + 1 rejected with the documented code; no `Content-Length` on a form-encoded request accepted.

### 1.4 F-4 — unify the audit hook

Introduce `nvoos_bridge_form_submission( string $status, string $form, string $origin, string $ip, array $context )` in **both** products, and keep the two legacy names firing as aliases for one minor version.

`$context` is the extension point: `product` (`forge` | `astro`), `post_id` (forge) / `submission_id` (astro), `captcha` (`disabled` | `pass` | `fail`), `idempotent_replay` (bool). Adding an array is cheap now and expensive later.

**Deprecation:** document in both changelogs; remove the aliases in the next major of each product.

### 1.5 F-5 / F-6 — signalling and Fetch Metadata (P3)

- Emit `Retry-After` (delay-seconds) on every 429; add `RateLimit-Policy` / `RateLimit` per draft-12.
- Read `Sec-Fetch-Site`; accept `same-origin` and `same-site`, reject `cross-site`, and treat a missing value as "fall through to Origin/Referer" (never as a pass).

**Exit criteria:** F-1…F-6 each have a test that fails before the change and passes after; both suites green; phpcs clean; the Astro Bridge's known-issue fixture is inverted into a regression test.

---

## Phase 2 — Extract `lib/forms-core/`

**Goal:** one implementation of the ladder, two adapters, verdict-equality in CI.

### 2.1 Scaffold

```text
lib/forms-core/
├── composer.json          # nvoos/forms-core · MIT · type: library · PHP 7.4+
├── LICENSE                # MIT, NV Digital Solutions
├── README.md              # the contract: inputs, verdicts, guarantees, non-goals
└── src/                   # exactly the tree in proposal §6.2
```

`phpunit.xml.dist` at the package root; the package suite is standalone (no WordPress bootstrap). That standalone property is the proof that the core is WP-free — if the suite needs `WP_UnitTestCase`, the extraction is wrong.

### 2.2 Move order

Move from the **Forge Bridge first**, because it is the GPL artefact and the MIT direction is legally unproblematic. Any WP call discovered mid-move is a signal the class belongs in the adapter, not the core.

1. `FieldNormalizer` ← `sanitize_fields()` / `sanitize_value()` / `without_reserved_carriers()` / `bracket_fields()`.
2. `OriginGate` ← `request_origin()` + the allowlist match.
3. `ProxyTrustGate` ← `client_ip()`'s trust decision (the peer check and chain walk; the header names become config).
4. `RateLimitGate` + `RateLimitStore` port ← `rate_exceeded()`.
5. `HoneypotGate` / `TimestampGate` ← `stale_timestamp()` and the honeypot branch.
6. `CaptchaGate` + `TurnstileVerifier` + `CaptchaTransport` port ← `verify_turnstile()`.
7. `CapGate` ← the field-count / length / body-size caps.
8. `Fingerprint` + `IdempotencyStore` port ← `find_by_idempotency()`.
9. `Verdict` / `RequestSnapshot` / `IngressConfig` — new, and the shape everything else returns.

### 2.3 Adapters

Each controller keeps: route registration, settings reads, capability/nonce handling, the sink, and the response renderer.

- `plugins/nvoos-forge-bridge/includes/rest/class-nvoos-forge-bridge-forms.php` → `NativeDispatchSink` (form resolution + dispatch + result mapping) + `TransientRateLimitStore` + `TransientIdempotencyStore` + `WpHttpCaptchaTransport`.
- `addons/nvoos-astro-bridge/includes/REST/FormsController.php` → `CptSink` (create + notify) + the same three ports.
- Ports can be a single shared WP adapter class if both products can own an identical copy — but a **copy**, not a shared dependency, because the adapters sit on opposite sides of the licence boundary. If the copy diverges, the divergence is visible in review, which is the correct place for it.

### 2.4 The oracle

Implement proposal §6.4 as a **fixture table** consumed by both product suites:

- `lib/forms-core/tests/fixtures/verdicts.php` — the canonical table (input snapshot + config → expected verdict).
- Forge: a data-provider test that runs each row through the real controller.
- Astro: the same, through its controller.

**Exit criteria:** zero verdict mismatches; no duplicated gate logic remains (grep for the constant names outside `lib/forms-core` returns only adapter config); both suites green; `bin/check-license-boundary.sh` and `bin/check-domain-purity.php` green; the Forge Bridge zip still installs on a clean WordPress and its existing integration behaviour is unchanged.

### 2.5 Rollback

The extraction is reversible per class: each move is one commit with the adapter delegating to the core class. If a class misbehaves, the adapter reverts to its local implementation while the rest of the extraction stays. Do not batch the whole ladder into one commit.

---

## Phase 3 — Packaging, licensing, channels

1. **`bin/build-bridge-artefacts`** — produces both distributions:
   - Forge: `plugins/nvoos-forge-bridge/` + `vendor/nvoos/forms-core/` (pre-built; wp.org installs cannot run Composer), with the licence-boundary gate and the compliance grep both green **on the built tree**, not on the source tree.
   - Astro: `addons/nvoos-astro-bridge/` + `vendor/nvoos/forms-core/`, `src/LICENSE` (MIT) retained and present in the archive.
2. **Version declarations.** Core semver declared in both `composer.json` files; each product pins a compatible range.
3. **Update channels (D-9).** Astro Bridge licence validation and update delivery live in `addons/nvoos-astro-bridge/includes/` only. The vendor choice is **OQ-9**; the only hard requirement is that no call to it is reachable from the Forge Bridge. Record the chosen vendor in this file once decided.
4. **wp.org submission delta.** The Forge Bridge's readme gains one sentence: the forms bridge dispatches to your installed form plugin and does not store submissions itself. No mention of the Astro Bridge. No change to the stable tag until the Phase 1 fixes are in.
5. **Tier definition (OQ-2).** Capacity tiers implemented as licence entitlements (site count), not as feature flags. If the chosen vendor cannot express capacity-only entitlements, that is a reason to choose a different vendor.

---

## Phase 4 — Documentation and positioning

1. **"Which bridge do I need?"** — a single decision page: rebuilt static site with an existing form plugin → Forge Bridge (free); headless storefront with no form plugin → Astro Bridge (paid). Put it in both readmes.
2. **Managed-proxy runbook** — the `nvoos_astro_bridge_trusted_proxies` requirement from Phase 1.1, with the exact ranges and the symptom of getting it wrong (everyone in one rate-limit bucket).
3. **`docs/project/ADDON_INVENTORY.md`** — Astro Bridge entry gains the forms surface; add the Forge Bridge entry with its licence and wp.org status if it is not already listed.
4. **Skill updates** — `mcp-ai-wpoos-astro-storefront` (forms + trusted proxy) and `mcp-ai-wpoos-wporg-submission` (the "no licence string in a rendered control" rule). Watch the ~100 KB per-skill limit.
5. **Support boundary (OQ-8)** — written into the Forge Bridge readme's FAQ and the Astro Bridge's licence page.

---

## Test and gate matrix

| Gate | Command | Applies to |
|---|---|---|
| Forge form suite | `vendor/bin/phpunit plugins/nvoos-forge-bridge/tests/` (Docker one-off per the test-suite skill) | Phase 1, 2 |
| Astro suite | Docker one-off, `addons/nvoos-astro-bridge/tests/` | Phase 1, 2 |
| Core suite | standalone PHPUnit, no WordPress bootstrap | Phase 2 |
| Verdict oracle | fixture table, both products | Phase 2 |
| phpcs | `vendor/bin/phpcs --standard=plugins/nvoos-forge-bridge/phpcs.xml.dist …` and the addon's | all PHP phases |
| Licence boundary | `bin/check-license-boundary.sh` | Phase 0, 2, 3 |
| Domain purity | `bin/check-domain-purity.php` | Phase 0, 2 |
| wp.org compliance grep | `bin/build-bridge-artefacts` | Phase 3 |

**Docker note (from the repo's own test-suite skill):** never run two PHPUnit containers concurrently — they share the test database. Run the Forge suite, then the Astro suite, then the core suite.

---

## Suggested PR sequence

| PR | Scope | Notes |
|---|---|---|
| 1 | Phase 0 — gates + known-issue fixtures | No behaviour change; safe to merge first |
| 2 | F-1 (Astro trusted proxy) + managed-runbook seed | **Highest value**; ship alone so it can be reverted alone |
| 3 | F-2 + F-3 (Forge idempotency + body cap) | One release, two findings |
| 4 | F-4 / F-5 / F-6 | Low risk, additive |
| 5 | Core scaffold + `FieldNormalizer` + `OriginGate` | First real extraction; proves the pattern |
| 6 | Proxy / rate / honeypot / timestamp / cap gates | |
| 7 | Captcha gate + Turnstile verifier | Needs the transport port |
| 8 | Idempotency + verdict oracle | The oracle lands with the last gate |
| 9 | Packaging + channels | |
| 10 | Docs + inventory + skills | |

PRs 1–4 are independently valuable and independently revertible. PRs 5–8 must land in order.
