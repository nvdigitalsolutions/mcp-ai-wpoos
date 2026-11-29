# Forms Captcha

## Purpose

The captcha verifier contract and the Turnstile reference implementation, so a
provider can be added without touching the gate ladder.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/forms-core` Composer package |
| **PHP target** | 7.4+ |
| **Dependencies** | none |
| **Optional dependencies** | a provider account (Turnstile, reCAPTCHA, hCaptcha, …) supplied by the bridge |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `CaptchaVerifier` | `verify()`, `accepts()`, and `isRetryable()` — the contract every provider implements |
| `TurnstileVerifier` | Reference implementation, including the three behaviours every provider must handle |

## Inputs / Outputs / Neighbors

- **Reads from:** a provider token and the provider configuration passed by `../Config/IngressConfig.php`.
- **Writes to:** an outbound verification request through `../Port/CaptchaTransport.php`.
- **Upstream callers:** `../Gate/CaptchaGate.php`.
- **Downstream collaborators:** `../Port/README.md` (transport only).

## Conventions

- Bound the token length before the network call; an oversized token is rejected locally.
- Use a retry key so an `internal-error` retry is not mistaken for a replay.
- Pin `action` and `hostname` strictly: an omitted field is a failure, not a pass.
- A provider's vocabulary, score threshold, and sitekey handshake stay inside its verifier.
- The gate depends on the interface, never on a vendor class.

## Tests

```bash
php ../core/vendor/bin/phpunit -c phpunit.xml.dist --no-coverage tests/Gate/CaptchaGateTest.php
```

Run from `lib/forms-core/`.

## Also Load

- [`../Gate/README.md`](../Gate/README.md)
- [`../Port/README.md`](../Port/README.md)
- [`../../README.md`](../../README.md) — "Adding a captcha provider"
