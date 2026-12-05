# Third-Party Notices — Schedule Anything Platform

The Schedule Anything Platform (`addons/schedule-anything-platform/`) is
**proprietary** NV Digital Solutions software:

> License: Proprietary — NV Digital Solutions, All Rights Reserved.

It is a PHP-only WordPress companion plugin. **No third-party runtime code is
bundled in this addon.**

## External services

The platform talks to the following services over HTTPS when configured:

| Service | Purpose | Terms |
|---------|---------|-------|
| NV oOS Cloud Worker | Billing, usage heartbeat, tenant provisioning | Proprietary NV Digital Solutions service |
| Stripe | Payments and tax (via the Cloud Worker) | https://stripe.com/legal |

These services are not bundled and are governed by their own terms.

The canonical repo-wide attribution index is [`CREDITS.md`](../../CREDITS.md).
