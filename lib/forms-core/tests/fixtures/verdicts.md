# Form-ingress conformance matrix

> Generated from `verdicts.php` by `bin/render-verdict-matrix.php`.
> Do not edit by hand — change the fixture and re-run the generator.

Both bridges assert against these rows, so a behaviour change in one
product without the other fails CI (Proposal 171 §6.4).

| # | Gate | Case | Verdict | Reason | Status | Detail |
|---:|---|---|---|---|---:|---|
| 1 | origin | origin-allowlisted | allow |  |  |  |
| 2 | origin | origin-not-allowlisted | reject | bad_origin | 403 |  |
| 3 | origin | origin-null-is-never-allowed | reject | bad_origin | 403 |  |
| 4 | origin | origin-absent-and-no-referer | reject | bad_origin | 403 |  |
| 5 | origin | origin-absent-falls-back-to-referer | allow |  |  |  |
| 6 | fetch-metadata | fetch-cross-site-is-rejected | reject | bad_origin | 403 |  |
| 7 | fetch-metadata | fetch-same-origin-passes | allow |  |  |  |
| 8 | fetch-metadata | fetch-same-site-passes | allow |  |  |  |
| 9 | fetch-metadata | fetch-none-falls-through | allow |  |  |  |
| 10 | fetch-metadata | fetch-absent-is-not-a-pass-by-itself | reject | bad_origin | 403 |  |
| 11 | proxy-trust | proxy-untrusted-peer-ignores-forwarded-header | allow |  |  | resolved_ip=198.51.100.9 |
| 12 | proxy-trust | proxy-trusted-peer-honours-forwarded-header | allow |  |  | resolved_ip=1.2.3.4 |
| 13 | proxy-trust | proxy-trusted-cidr-honours-forwarded-header | allow |  |  | resolved_ip=1.2.3.4 |
| 14 | proxy-trust | proxy-multi-hop-stops-at-first-untrusted-hop | allow |  |  | resolved_ip=1.2.3.4 |
| 15 | proxy-trust | proxy-malformed-hop-falls-back-to-peer | allow |  |  | resolved_ip=203.0.113.5 |
| 16 | proxy-trust | proxy-missing-peer-is-one-shared-bucket | allow |  |  | resolved_ip=unknown |
| 17 | rate-limit | rate-under-limit-proceeds | allow |  |  |  |
| 18 | rate-limit | rate-at-limit-is-429-with-retry-after | reject | rate_limited | 429 | retry_after=412 |
| 19 | rate-limit | rate-is-per-resolved-ip | allow |  |  |  |
| 20 | honeypot | honeypot-empty-proceeds | allow |  |  |  |
| 21 | honeypot | honeypot-filled-discards | discard |  |  |  |
| 22 | timestamp | timestamp-fresh-proceeds | allow |  |  |  |
| 23 | timestamp | timestamp-stale-discards | discard |  |  |  |
| 24 | timestamp | timestamp-future-discards | discard |  |  |  |
| 25 | timestamp | timestamp-absent-json-discards | discard |  |  |  |
| 26 | timestamp | timestamp-absent-form-encoded-proceeds | allow |  |  |  |
| 27 | captcha | captcha-disabled-proceeds | allow |  |  |  |
| 28 | captcha | captcha-valid-proceeds | allow |  |  |  |
| 29 | captcha | captcha-timeout-or-duplicate-is-rejected | reject | captcha_failed | 403 |  |
| 30 | captcha | captcha-internal-error-fails-closed | reject | captcha_failed | 403 |  |
| 31 | captcha | captcha-transport-error-fails-closed | reject | captcha_failed | 403 |  |
| 32 | captcha | captcha-action-mismatch-is-rejected | reject | captcha_failed | 403 |  |
| 33 | captcha | captcha-hostname-mismatch-is-rejected | reject | captcha_failed | 403 |  |
| 34 | captcha | captcha-oversized-token-is-rejected-before-the-call | reject | captcha_failed | 403 |  |
| 35 | payload-caps | fields-at-cap-proceeds | allow |  |  |  |
| 36 | payload-caps | fields-over-cap-is-400 | reject | too_many_fields | 400 |  |
| 37 | payload-caps | field-over-length-is-truncated-not-rejected | allow |  |  | truncated_to=10000 |
| 38 | payload-caps | body-at-cap-proceeds | allow |  |  |  |
| 39 | payload-caps | body-over-cap-is-413 | reject | too_large | 413 |  |
| 40 | idempotency | idempotency-first-request-claims-the-key | allow |  |  |  |
| 41 | idempotency | idempotency-replay-same-payload-replays-outcome | allow |  |  | replayed=true |
| 42 | idempotency | idempotency-mismatch-is-422 | reject | idempotency_mismatch | 422 |  |
| 43 | idempotency | idempotency-in-flight-is-409 | reject | idempotency_in_flight | 409 |  |
| 44 | idempotency | idempotency-malformed-key-is-400 | reject | idempotency_invalid | 400 |  |
| 45 | idempotency | idempotency-expired-window-claims-again | allow |  |  |  |
| 46 | idempotency | idempotency-absent-key-proceeds-without-a-claim | allow |  |  |  |
| 47 | redirect | redirect-same-origin-relative-path | redirect |  |  | target=https://store.example.com/thanks/ |
| 48 | redirect | redirect-off-origin-absolute-is-rejected | reject | bad_redirect | 400 |  |
| 49 | redirect | redirect-protocol-relative-is-rejected | reject | bad_redirect | 400 |  |
| 50 | redirect | redirect-absent-is-not-a-redirect | allow |  |  |  |
