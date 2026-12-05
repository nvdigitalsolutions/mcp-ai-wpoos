# Third-Party Notices — NV oOS Checkout API

The NV oOS Checkout API (`addons/checkout-api/`) is **proprietary** NV Digital
Solutions software:

> License: Proprietary — see [`LICENSE`](./LICENSE).

It is a PHP service that runs on the vendor's own server. **No third-party
runtime code is bundled in this addon.**

## External services

| Service | Purpose | Terms |
|---------|---------|-------|
| Stripe (REST API over HTTPS) | Checkout sessions, payment verification, webhooks | https://stripe.com/legal |

The service uses Stripe's REST API directly; no Stripe SDK is vendored or
bundled. Stripe's services are governed by Stripe's terms.

The canonical repo-wide attribution index is [`CREDITS.md`](../../CREDITS.md).
