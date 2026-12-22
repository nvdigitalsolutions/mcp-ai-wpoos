# NV oOS ShedCloud pilot — Client Intake

Proposal 200, **Phase 2** — one pilot client app proving the Shed **data
boundary** end to end.

A static `index.html` (plus `shed.json`) that deploys to Shed
(`shedcloud.dev` or a self-hosted Shed). It is a **client intake form**:
a client opens the shared link, signs in, submits a request (with an optional
attachment), and the owner/editors read it back live.

## What it uses

| Piece | How |
|---|---|
| Sign-in + roles | `shed.me()` / `shed.can('edit')` — viewers read, editors/owners write |
| Shared data | `shed.db('requests')` with `add()` / `remove()` |
| Live updates | `requests.subscribe()` |
| Attachment | `shed.files.upload()` (Shed `SHED_UPLOADS=on`) |
| Server-enforced ownership | `shed.json` → `rules: { "requests": "author" }` |
| Optional NV oOS lookup | `shed.db('settings').get('enrich')` + guest-token REST (no key in page) |

## Deploy (owner)

**One command** (stage → deploy → share → read-back → cleanup):

```sh
node scripts/deploy-verify.mjs \
  --share client@example.com:editor --invite
# or: npm run deploy -- --signed-in editor --domain example.com
```

It stages only `index.html` + `shed.json` (never README/tests/secrets), refuses
`--public editor`, and cleans up its read-back test entry. Run `--dry-run` to
stage + validate without deploying, `--help` for all flags.

Or by hand:

```sh
cd examples/nvoos-shed-pilot
npx shedcloud deploy . --name client-intake
npx shedcloud share client-intake --add client@example.com:editor --invite
# or, for a team whose emails you don't have:
npx shedcloud share client-intake --signed-in editor --domain example.com
```

Never `--public editor` — that lets anyone with the link change the data.

## Data boundary (the point of the pilot)

- **No secrets in the page.** The deploy is static; anyone with the link can
  download it. No API key, `.env`, or token is committed here.
- Optional NV oOS enrichment reads its endpoint + **guest token** from a
  `settings` collection record (owner-only), never from the HTML. The guest
  token is scoped to one assistant (`X-WP-MCP-AI-Guest`).
- `requests` uses the `author` rule, so the **server** refuses edits to
  another person's record even if the page is tampered with.

## Verification loop (Proposal 200 §3.3)

| Step | Check |
|---|---|
| Deploy | `shed_deploy` (via the Phase-1 bridge) returns a URL, access = owner-only |
| Share | invited user can open and edit; `shed_info` confirms |
| Read back | `shed_data` returns the entries through the gateway |
| Data boundary | `tests/static-audit.test.js` — no secret, SDK present, rules present |
| Failure path | a viewer's write fails with 403 (Shed server-side) |

## Test

```sh
node --test examples/nvoos-shed-pilot/tests/static-audit.test.js
```

The test is a **static audit** — no network, no Shed sign-in required. It
asserts the boundary properties above.

## Live pilot (2026-12-22)

Deployed from a 2-file staging folder (`index.html` + `shed.json`; `shed.json`
is the manifest, not uploaded — the CLI sends its `rules` in the deploy
payload):

- App: `https://client-intake-rs5w.shedcloud.app/` — **owner-only**
- Access: `only people you add` (no public access)
- `author` rule active on `requests`
- Verification: `GET /` → 302 to `/_shed/login` (access gate); `/_shed/sdk.js` → 200;
  `shed data add` → `shed data` read-back → `shed data rm` (round-trip proven,
  record shows `_meta.created_by` + `via: cli`)
- Free plan: 1 of 3 apps used
