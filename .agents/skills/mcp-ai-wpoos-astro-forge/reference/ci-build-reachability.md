# CI builds, the CMS origin, and a bot-protection edge

A forged site that builds locally can still fail on every CI run. Two defects
account for almost all of it, and they look identical in the log.

## Symptom

```
WordPress rejected the request (403) — check the site credentials.
  at WpClient.get (src/forge/wp-client.ts:55:10)
  at async WpClient.fetchAll (…)
  at async Promise.all (index 2)
```

`index N` is the collection order in `content.config.ts` — `2` is usually
`products`, which makes the WooCommerce keys look guilty. They are usually
innocent.

## Tell auth apart from the edge

Run this from the runner (a throwaway `workflow_dispatch` is enough):

```yaml
- run: |
    code=$(curl -sS -o /tmp/b -w "%{http_code}" \
      "https://cms.client.com/wp-json/wp/v2/pages?per_page=1")
    echo "pages=$code"; head -c 200 /tmp/b
```

- `401` on an authenticated route with a JSON body → the key is wrong.
- **`403` on an *unauthenticated* route that returns `200` from your laptop** →
  the edge is blocking the runner, not WordPress. If the body is
  `<!DOCTYPE html>…<title>Just a moment...</title>`, it is Cloudflare's
  Managed Challenge / Bot Fight Mode.

GitHub runners egress from datacenter ranges, which bot protection challenges
even when the request carries a Chrome User-Agent. The forge's
`DEFAULT_USER_AGENT` cannot save it.

`wp-client` now distinguishes the two: an HTML interstitial (or the
`cf-mitigated: challenge` header) behind a 401/403 raises `wp_edge_challenge`
and names the rule that fixes it. Before 2026-12-09 it said "check the site
credentials", which sent operators hunting for a key that was never wrong.

## Fix — stop challenging the REST path at the edge

**Check the plan and the bot setting first; they decide the fix.**

On a **Pro or higher** zone, a WAF custom rule can skip the challenge:

```
(http.host eq "cms.client.com" and starts_with(http.request.uri.path, "/wp-json/"))
→ Skip: Managed Challenge, Bot Fight Mode, Security Level, WAF, Rate limiting
```

**On a Free-plan zone that rule cannot work.** Bot Fight Mode runs before the
custom-rules phase and is not skippable by any WAF rule. Verified 2026-12-09: the
zone had no custom ruleset at all
(`GET /zones/{id}/rulesets/phases/http_request_firewall_custom/entrypoint` →
404), `bot_management.fight_mode` was `true`, and every runner request was
challenged. Disabling Bot Fight Mode was the only fix:

```bash
curl -s -X PUT "https://api.cloudflare.com/client/v4/zones/$ZONE/bot_management" \
  -H "Authorization: Bearer $CF_API_TOKEN" \
  -H 'Content-Type: application/json' \
  --data '{"fight_mode":false,"enable_js":true}'
```

Confirm the write landed (`fight_mode:false`) — the PUT can time out on the MCP
connection *after* Cloudflare applied it, so a timeout is not a failure. Then
re-dispatch and wait for a green run **before** enabling `rebuild_enabled`.
After the change, a signed `Rebuild_Webhook::send()` → Forge Rebuild run
completed green in 1m21s.

State the trade-off plainly: disabling Bot Fight Mode removes automated-bot
scoring for the **whole zone**. That is defensible when the zone only fronts a
CMS whose admin is password-gated and whose public surface is a separate Astro
site; it is not defensible for a public storefront on the same zone. Upgrade the
plan if you need path-scoped protection.

When the plan allows it, scope the rule to `/wp-json/` on the CMS host only.
`wp-admin` and `wp-login.php` keep the challenge, and the REST routes are
credential-gated anyway.

The Cloudways Cloudflare toolset is read-only for security settings, and a
Cloudflare API token without `account-waf.write` / `cache-settings.write` cannot
create the ruleset (`10000 Authentication error`). The Cloudflare MCP
`execute` tool *can* reach `bot_management`, which is why the Free-plan fix is
automatable even when the ruleset path is not.

## Fix the profile model at the same time

CI needs the **CMS** origin, never the public host:

| Value | Host |
|---|---|
| `nvoos.json.url` (profile `url`) | CMS — `https://cms.client.com` |
| `deploy.publicOrigin` | visitor host — `https://client.com` |
| Build env `WP_SITE_URL` | CMS (derived by `resolveBuildEnv()` from `url`) |
| Build env `ASTRO_SITE` | visitor host (derived by `resolveSiteUrl()`) |

A profile whose `url` is the public origin emits
`WP_SITE_URL=https://client.com`, so the build asks a host with no `/wp-json`
for `wc/v3/products` and every collection fails. When the CMS moves to a
subdomain, update `nvoos.json` and re-emit — `forge deploy-config` derives both
values from the split, so regenerating stays correct.

`forms.endpoint` follows the CMS as well (`<cms>/wp-json/nvoos-forge/v1`); the
managed BFF route `/api/forms/submit` remains the no-CORS path for the browser.

## Secrets the generated pipeline actually uses

| Secret | Needed by |
|---|---|
| `FORGE_WEBHOOK_SECRET` | dispatch signature verification (must equal the bridge `rebuild_secret`) |
| `VELOCITY_MIRROR_URL` | mirror push |
| `VELOCITY_MIRROR_TOKEN` | mirror push — **the one that is usually missing** |
| `WP_WC_CONSUMER_KEY` / `_SECRET` | `wc-consumer` collections |

`gh secret list` shows names only; set the mirror token from the authenticated
session without printing it:

```bash
gh auth token | gh secret set VELOCITY_MIRROR_TOKEN -R owner/repo
```

A missing `VELOCITY_MIRROR_TOKEN` fails *after* a successful build, so the log
shows a green Build step and a red workflow — read the failing step, not the
summary.

## Decision rule: does a managed site need the dispatch at all?

**No.** A managed (SSR) site reads content per request; the bridge's
`/api/revalidate` tag purge is the content-change path and lands in seconds.
The GitHub `repository_dispatch` is a *static-site* rebuild trigger.

Therefore:

- Enable `rebuild_enabled` only once a dispatched build is green.
- Leaving it enabled while the edge blocks runners turns every publish into a
  red run, which trains everyone to ignore CI.
- Keep the revalidate hop configured either way — it is independent of the
  dispatch and fail-soft by design.

## A dispatch is only valid if it is signed

The workflow's `verify-dispatch.mjs` fails closed on any `client_payload` without
`time` + `nonce` + `signature`:

```
verify-dispatch: payload is missing time/nonce/signature — refusing to build.
```

That is the gate working, not a bug. A hand-rolled `curl` or a `repository_dispatch`
triggered from the GitHub UI therefore produces a **red** run. Test the path by
calling the bridge instead, which computes the HMAC:

```bash
wp eval 'echo wp_remote_retrieve_response_code( \NvoosForgeBridge\Rebuild_Webhook::send( "content_changed" ) );'
```

Expect `204`, then watch the run. Read the failing *step*, not the run summary —
a rejected dispatch and a failed Build both show as a red run.

## Verifying the revalidate hop

```bash
curl -s -o /dev/null -w 'noauth=%{http_code}\n' -X POST \
  -H 'Content-Type: application/json' -d '{"tags":["products"]}' \
  https://client.com/api/revalidate
# expect 401 — then repeat with Authorization: Bearer $NVOOS_REVALIDATE_TOKEN
# and expect 200
```

## Pitfalls

- **Bot Fight Mode is not a WAF component on a Free-plan zone.** Do not spend
  time writing a skip rule that cannot match; disable `fight_mode` or upgrade.
- **Do not lower the whole zone's Security Level** to let CI through; it
  weakens the admin surface too. Skip the path.
- **Do not point CI at the `*.cloudwaysapps.com` origin host** to dodge the
  edge: `permalink` / `link` fields then carry that host into the build.
- **A 403 is not a credential error** once an unauthenticated probe also 403s.
- **`Promise.all (index N)`** names the collection, not the cause.
