# Forge Bridge — WordPress Playground live preview

Dev-only blueprints for the NV oOS Forge Bridge wp.org live preview.
**This folder never ships** — it is excluded from `.distignore`, the
`bin/build-nvoos-forge-bridge.py` ZIP and the `plugin-check` CI staging list.

| File | Role |
|---|---|
| `demo.json` | **Generated.** Standalone one-click demo. Installs Forge Bridge (newest `build/nvoos-forge-bridge-v*.zip` when one exists, otherwise wordpress.org), installs Redirection, seeds the demo, and lands on **Settings → Forge Bridge**. |
| `seed-demo.php` | Seed snippet embedded into the blueprint's `runPHP` step: self-activates the plugin (the wp.org preview installs without activating), seeds demo posts, the `/bridge-console/` page and Redirection rules, pre-fills the settings in a realistic configured state, and captures one signed dispatch. Idempotent (`nvoos_forge_bridge_demo_seeded`). |
| `demo-console.php` | Demo-only **mu-plugin** written to `wp-content/mu-plugins/` by the blueprint. Intercepts the two outbound demo URLs, records the captured calls, and renders `[nvoos_forge_console]` — a live console for `/health`, `/gate`, `/redirects`, the preview-token flow, a signed inbound `/rebuild`, and the forms origin gate. |

The wp.org Live Preview blueprint lives at
`.wordpress-org/blueprints/blueprint.json` (mirrors SVN
`assets/blueprints/blueprint.json`). It **installs Forge Bridge itself**
(from wordpress.org) before the seed runs. This is required: WordPress.org
only appends a fallback `installPlugin` step when the blueprint omits one,
and it appends it at the END of the step list - after the seed - so a
blueprint that relies on the fallback seeds against a plugin that does not
exist yet. A self-install step is detected, its `activate` flag is forced to
true, and no second step is appended.

## Safety model

The preview pre-fills the settings as **configured and enabled**, which would
normally make a content save POST to `api.github.com` and revalidate a managed
frontend. The demo mu-plugin makes both URLs inert:

- `pre_http_request` matches the two exact demo URLs and returns a synthetic
  success (204 for the dispatch, 200 for revalidate).
- Each intercepted call is recorded in `nvoos_forge_bridge_demo_captures` and
  shown on the console page, so the behaviour is still visible end to end.
- The demo token/secret are obviously fake and never leave the ephemeral
  Playground instance. The real credential fields render masked in the UI.

Nothing else is intercepted: the filter only matches those two URLs.

## Regenerating

```bash
php bin/generate-forge-bridge-blueprint.php
# override the standalone install source:
php bin/generate-forge-bridge-blueprint.php --plugin-url=<zip-url>
```

Commit the generated JSONs. There is no automatic build step for this plugin
yet; re-run the generator after editing the seed or the console.

## Validating

`run-blueprint` boots real WordPress in Node. Both shapes install and
activate Forge Bridge before the seed (the preview blueprint installs from
wordpress.org; the standalone demo installs the build ZIP when one exists):

```bash
# 1. Standalone demo (plugin installed AND activated)
php bin/make-forge-bridge-probe.php --shape=demo
MSYS_NO_PATHCONV=1 npx -y @wp-playground/cli@3.1.54 run-blueprint \
  --blueprint=plugins/nvoos-forge-bridge/blueprints/demo.probe.json \
  --mount-dir-before-install "F:/path/to/repo/verify-out" "/verify-out"

# 2. wp.org preview shape — the committed asset exactly as the directory
#    serves it (self-install from wordpress.org, then the seed).
php bin/make-forge-bridge-probe.php --shape=preview
MSYS_NO_PATHCONV=1 npx -y @wp-playground/cli@3.1.54 run-blueprint \
  --blueprint=plugins/nvoos-forge-bridge/.wordpress-org/blueprints/preview.probe.json \
  --mount-dir-before-install "F:/path/to/repo/verify-out" "/verify-out"
```

Read `verify-out/report.json`. Expected, on both shapes (against the published
0.3.4 build):

- `plugin_active: true`, `settings_class: true`
- `settings.rebuild_configured: true`, `forms_configured: true`,
  `redirects_enabled: true`
- `console_page.slug: bridge-console`, `shortcode_registered: true`,
  `mu_plugin_file: true`
- `settings_page.warning_notices: 0`, `has_masked_inputs: true`
- `captures.count >= 1` (the seed sends one signed dispatch; it is intercepted)
- `/redirects` → `count: 3`, `skipped.regex: 1`
- preview token → mint `201`, first verify `200`, replay `403`
- inbound rebuild → signed `202`, unsigned `401`
- forms gate → `403 nvoos_forge_bad_origin`

The probe report is the source of truth — `runPHP` stdout is not printed by
the CLI.

## wp.org rollout (assets only)

The preview is an **SVN asset**, not a release:

1. Validate both shapes above against the **published trunk build** (that is
   what the preview installs; the blueprint self-installs it before the seed).
2. Commit the in-repo files and the generated blueprint.
3. Copy `.wordpress-org/blueprints/blueprint.json` to the SVN checkout's
   `assets/blueprints/blueprint.json` and commit assets only — no `trunk/` or
   `tags/` change, so no plugin update is pushed to users.
4. Press **Live Preview** on the listing and run the console checks once in a
   real browser.
5. Rollback is reverting that one asset file; a missing blueprint falls back to
   the default WordPress preview.
