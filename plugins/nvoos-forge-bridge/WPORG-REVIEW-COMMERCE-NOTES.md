# WordPress.org Review — Commerce Flow Notes

**Plugin:** NV oOS Forge Bridge (`nvoos-forge-bridge`)
**Prepared:** 2026-12-25
**Status:** Notes for the plugin review team ahead of the release that adds
the commerce flow (ported from the Content Graph / Docs Hub checkout stack).

> This file is correspondence with the Plugin Review Team and is excluded
> from the distribution ZIP via `.distignore` (`/WPORG-REVIEW-*.md`).

---

## What the commerce flow does

The plugin contains an **optional, opt-in purchase flow** for the
**NV oOS Complete** bundle — the full NV oOS plugin (base + Pro), which is a
**separate plugin sold off-directory** by NV Digital Unlocked LLC (the seller
of record, under license from NV Digital Solutions, the developer and IP
owner). The flow:

1. Shows a "Get NV oOS Complete" card on the plugin's own settings page
   (only while the Complete bundle is **not** active).
2. On an explicit click, calls the vendor checkout API to create a payment
   session (`POST /payments/session`).
3. Mounts Stripe's Payment Element — card data goes only to Stripe; this
   plugin never handles Stripe keys.
4. On success, verifies the payment (`POST /payments/verify`), records the
   license key locally, and installs the NV oOS Complete bundle (manual ZIP
   upload is the primary documented path; the one-click installer is a
   convenience).

The `includes/claims/class-nvoos-forge-bridge-licence.php` class is a
separate **claims/licence model for forge targets** — it is unrelated to this
purchase flow and never gates free functionality.

## Why a free plugin installs another plugin

The purchase artifact is the **NV oOS Complete** bundle — the full NV oOS
plugin (base + Pro), distributed as a separate WordPress plugin. It is never
bundled inside the Forge Bridge package. Installing happens only after the
buyer's explicit purchase and confirmation; the manual download path is
primary. A pre-existing copy of the NV oOS base plugin is detected and the
installer refuses rather than risk a duplicate-constants fatal.

## Where the paid plugin is distributed

Off-directory, under the `nvdigital-oos-v*` tag on the monorepo GitHub
releases. The vendor returns a **signed, expiring** `download_url`; payment
gates the download even though the repo is public. The ZIP-download host
(`github.com`) is disclosed in `readme.txt == External Services ==`.

## No Stripe keys in the plugin

The publishable key (`pk_…`) arrives per-session from the vendor checkout
API and is public by design. The secret key (`sk_…`) exists only on the
vendor server. The price shown client-side is display-only; the vendor
re-verifies the amount server-side.

## Not a demo

The free Forge Bridge plugin is complete on its own: rebuild webhooks,
preview tokens, form-submission bridge, redirect export, claims, listings and
media inventory all work without any purchase. The purchase flow is purely
additive and never gates existing free functionality.

## `js.stripe.com` CDN

The payment form loads `https://js.stripe.com/v3/` **on demand**, only when
the user opens the purchase modal (never enqueued with the settings page), so
merely visiting the settings screen contacts no third party. This matches
the live Content Graph precedent on the directory (Guideline 6 service
exception for payment elements).
