# Forms Gate Ladder

## Purpose

The ordered ladder of cheap, independently failing checks between an anonymous
request and a privileged write.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/forms-core` Composer package |
| **PHP target** | 7.4+ |
| **Dependencies** | none |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `GateLadder` | Runs the injected gates in order; the first failure wins and is attributed by name |
| `OriginGate` | Origin, Referer, and Fetch Metadata checks |
| `ProxyTrustGate` | Resolves the client address from the trusted proxy chain |
| `RateLimitGate` | Per-address limits with retry timing |
| `HoneypotGate` | Detects a filled hidden field |
| `TimestampGate` | Symmetric freshness window |
| `CapGate` | Body size and field-count limits |
| `CaptchaGate` | Requires a verified token when captcha is enabled |
| `IdempotencyGate` | Claims the submission fingerprint |
| `RedirectGate` | Applies the configured success/failure redirect |

## Inputs / Outputs / Neighbors

- **Reads from:** `../Config/IngressConfig.php`, `../Http/RequestSnapshot.php`, and the `../Port/` seams.
- **Writes to:** the rate-limit and idempotency stores through their ports; nothing else.
- **Upstream callers:** both bridge adapters, once per public submission.
- **Downstream collaborators:** `../Http/Verdict.php`, `../Payload/FieldNormalizer.php`, `../Captcha/`, `../Idempotency/`.

## Conventions

- Order is part of the contract: refuse a cross-site request before charging a rate-limit bucket; verify the origin before solving a captcha.
- Gates are injected as callables keyed by a stable name, so every verdict names the gate that produced it.
- A gate makes no decision outside its own check and never repairs the request for the next gate.
- Every gate is independently testable; the conformance table is the shared oracle.
- No gate performs I/O directly — side effects go through `../Port/`.

## Tests

```bash
php ../core/vendor/bin/phpunit -c phpunit.xml.dist --no-coverage tests/Gate/
```

Run from `lib/forms-core/`.

## Also Load

- [`../Http/README.md`](../Http/README.md) — snapshot and verdict
- [`../Config/README.md`](../Config/README.md) — configuration consumed here
- [`../Port/README.md`](../Port/README.md) — the side-effect seams
- [`../../README.md`](../../README.md) — the conformance table
