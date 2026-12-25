# NV oOS shared port templates (Wave 0)

Two copy-in libraries, mechanically applied to any standalone NV oOS wp.org
plugin. Bodies stay identical across plugins except for the substituted
tokens, so a fix in the template re-syncs to every port.

```
templates/
  vendor-commerce/   # 5 checkout classes + modal JS/CSS (the Docs Hub shape)
  mcp-server/        # JSON-RPC controller + tools + discovery + routes
  port.py            # mechanical rename + copy
```

## Usage

```bash
python3 docs/project/templates/port.py \
  --plugin <dir-or-slug>        # e.g. media-studio  (directory under addons/ or plugins/)
  --prefix <UPPER_SNAKE>        # e.g. NVOOS_MEDIA_STUDIO  (constants, filter prefix)
  --file-prefix <dash-form>     # e.g. nvoos-media-studio   (file names, CSS classes)
  --class <Class_Suffix>        # e.g. Media_Studio   (PHP class suffix -> NV_oOS_<Class_Suffix>_Checkout)
  --name "<Human Name>" \
  --slug <wp.org-slug> \
  --option-key <settings-option> \
  --rest-namespace <ns/v1> \
  --version-const <VERSION_CONSTANT> \
  --mcp-server-name <server-name> \
  --which commerce|mcp|both      # default both
```

## Token map

| Token | Value | Example |
|---|---|---|
| `<PREFIX>` | upper snake | `NVOOS_MEDIA_STUDIO` |
| `<prefix>` | lower snake | `nvoos_media_studio` |
| `<file-prefix>` | dash form | `nvoos-media-studio` |
| `<CLASS_SUFFIX>` / `<PLUGIN_CLASS>` | class suffix | `Media_Studio` |
| `<PLUGIN_NAME>` | human name | `NV oOS Media Studio` |
| `<slug>` / `<text-domain>` | wp.org slug | `nvoos-media-studio` |
| `<option_key>` | settings option | `nvoos_media_studio_settings` |
| `<rest_namespace>` | REST ns | `nvoos-media-studio/v1` |
| `<VERSION_CONSTANT>` | version const | `NVOOS_MEDIA_STUDIO_VERSION` |
| `<mcp-server-name>` | MCP serverInfo name | `nvoos-media-studio` |

## Per-plugin wiring checklist (after running `port.py`)

1. **Require the new classes.** Namespaced plugins (Content Graph uses
   `NvoosContentGraph\`, Forge Bridge uses `NvoosForgeBridge\`) must add an
   explicit `require_once` loop for the global checkout/mcp classes. PSR-style
   autoloaders (Design System) need the `checkout-` → `checkout/` and `mcp-` →
   `mcp/` subdir mappings.
2. **Register routes.** `…_Checkout_REST::register_routes()` on `rest_api_init`;
   `…_MCP_Routes::register()` in the bootstrap.
3. **Enqueue + localize** the modal JS/CSS on the plugin's own settings screen
   only. The config global is `<PREFIX>_CHECKOUT`. Move the ported
   `<file-prefix>-checkout.{js,css}` into `assets/admin/`.
4. **Upsell button class** must equal the JS selector `<slug>-buy-complete`
   (e.g. `nvoos-media-studio-buy-complete`).
5. **`mcp_enabled` default on.** The controller's `is_enabled()` treats an
   absent key as enabled; add a checkbox (Design System) or a standalone
   option (Forge Bridge uses `nvoos_forge_bridge_mcp_enabled`) if the admin
   should be able to disable it.
6. **Tool surface.** Replace the `<PLUGIN_TOOL_SOURCE>` placeholder in the
   MCP tools class with the plugin's own read-only tools (reusing the
   plugin's existing tool/API classes, never the NV oOS core-only interfaces).
7. **wp.org compliance.** Add the `== External Services ==` checkout block,
   a `WPORG-REVIEW-COMMERCE-NOTES.md`, and (if the plugin uses `*.md` distignore
   elsewhere) exclude the notes file from the ZIP.
8. **Lint:** `php -l` every new file; `node --check` the modal JS.

## Reference implementations already ported

| Plugin | Commerce | MCP |
|---|---|---|
| `plugins/nvoos-content-graph` | ✅ origin (Commerce/) | ✅ (`includes/mcp/`) |
| `addons/docs-hub` | ✅ origin (includes/checkout/) | ✅ origin (includes/mcp/) |
| `addons/nvoos-design-system` | ✅ (`includes/checkout/`) | ✅ (`includes/mcp/`) |
| `plugins/nvoos-forge-bridge` | ✅ (`includes/checkout/`) | ✅ (`includes/mcp/`) |
| `addons/media-studio` | ✅ (`includes/checkout/`) | ✅ (`includes/mcp/`) |
