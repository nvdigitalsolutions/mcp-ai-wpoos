# nvoos/forms-core

The framework-agnostic **form-ingress contract** shared by the two WordPress
bridges in this repository:

| Consumer | Licence | Why it consumes this |
|---|---|---|
| `plugins/nvoos-forge-bridge/` | GPL-3.0-or-later | Dispatches a static site's submission into a native form plugin's store |
| `addons/nvoos-astro-bridge/` | Proprietary | Stores a storefront submission in its own private CPT |

MIT is the only licence both can consume: it flows into GPL **and** into a
proprietary product, and neither direction flows back in. See
`bin/check-license-boundary.sh`, which enforces both directions.

> **Status — Phase 2 in progress.** Implemented and tested:
> `Http\Verdict`, `Http\RequestSnapshot`, `Config\IngressConfig`,
> `Gate\{Origin,ProxyTrust,RateLimit,Honeypot,Timestamp,Cap}Gate`,
> `Gate\GateLadder`, `Payload\FieldNormalizer`, `Port\{RateLimitStore,Clock}`,
> plus the conformance table.
>
> Remaining for Phase 2: `Captcha\TurnstileVerifier` with its transport port,
> `Idempotency\Fingerprint` with its store port, and the adapter wiring. The
> adapters are wired once the built ZIP can ship `vendor/nvoos/forms-core/`
> (Phase 3).
>
> The package exists now so the licence and purity gates have a real tree to
> check instead of skipping a missing one.

## Why this exists

The two bridges implement the *same* ordered ladder of cheap, independently
failing checks between an anonymous public POST and a privileged write. They
diverged six times in a few months — twice materially (a spoofable rate-limit
key; a missing idempotency claim). Duplication of security-critical logic is the
root cause, so the ladder becomes one implementation with two thin adapters.

The **sink** stays in the adapter. Storage is host policy:

- a host that already has a form plugin → dispatch into it (Forge Bridge);
- a host that does not → the bridge owns a private CPT (Astro Bridge).

## Hard rules (each is enforced, not merely intended)

| Rule | Enforced by |
|---|---|
| No WordPress symbols — `WP_Error`, `apply_filters`, `__()`, `esc_*`, `sanitize_*`, `ABSPATH` | `bin/check-domain-purity.php` (this layer is `strict`) |
| No I/O — no `file_get_contents`, no `wp_remote_*`, no direct HTTP | the same layer, plus the `Port\*` interfaces below |
| Every PHP file declares `@license MIT` and an SPDX identifier | `bin/check-license-boundary.sh` (`require_tree`) |
| The tree must exist and must not be empty | `bin/check-license-boundary.sh` (`require_dir`) |
| The conformance table matches its generated matrix | `bin/render-verdict-matrix.php --check` |

Configuration arrives as plain arrays; decisions leave as value objects. The
captcha HTTP call is the one side effect the ladder needs, so it sits behind
`Port\CaptchaTransport` and the adapter supplies the transport.

## Planned layout

```
src/                                # ✓ = implemented
├── Config/IngressConfig.php        # ✓ immutable: origins, caps, windows, proxies
├── Http/RequestSnapshot.php        # ✓ method, headers, body, peer, parsed carriers
├── Http/Verdict.php                # ✓ allow | discard | reject + reason/status | redirect
├── Gate/GateLadder.php             # ✓ ordered evaluation, first failure wins
├── Gate/OriginGate.php             # ✓ Origin/Referer + Fetch Metadata
├── Gate/ProxyTrustGate.php         # ✓ resolves the client address (derivation)
├── Gate/RateLimitGate.php          # ✓ per resolved address, Retry-After
├── Gate/HoneypotGate.php           # ✓
├── Gate/TimestampGate.php          # ✓ symmetric freshness window
├── Gate/CapGate.php                # ✓ body size + field count
├── Gate/CaptchaGate.php            # — Phase 2 next
├── Payload/FieldNormalizer.php     # ✓ reserved carriers, bracket expansion, truncation
├── Captcha/TurnstileVerifier.php   # — Phase 2 next
├── Idempotency/Fingerprint.php     # — Phase 2 next
└── Port/                           # ✓ RateLimitStore, Clock
                                    # — IdempotencyStore, CaptchaTransport
```

## The conformance table

`tests/fixtures/verdicts.php` is the **single source of truth** for the ladder's
behaviour: one row per case, product-neutral, with the expected `Verdict`.
`tests/fixtures/verdicts.md` is generated from it for review — never edit the
Markdown by hand.

```bash
php bin/render-verdict-matrix.php          # rewrite the Markdown
php bin/render-verdict-matrix.php --check  # fail if it is stale (CI)
```

Row shape:

```php
array(
    'gate'    => 'origin',                    // which check
    'name'    => 'origin-null-is-never-allowed',
    'config'  => array( 'origins' => array( 'https://store.example.com' ) ),
    'request' => array( 'origin' => 'null' ),
    'expect'  => array( 'verdict' => 'reject', 'reason' => 'bad_origin', 'status' => 403 ),
)
```

Reasons are **product-neutral** (`bad_origin`, `rate_limited`, `captcha_failed`,
`too_large`, `idempotency_mismatch`, …). Each adapter maps them to its own error
code, so neither product's naming leaks into the contract.

## Licence boundary

MIT, per `LICENSE` and the `composer.json` `license` field. Every file carries
`@license MIT` and `SPDX-License-Identifier: MIT` (REUSE 3.0 §"Comment
headers"). This package must never contain code copied out of the GPL bridge
tree or the proprietary bridge tree — the ladder is re-authored here against the
ports, not relocated.
