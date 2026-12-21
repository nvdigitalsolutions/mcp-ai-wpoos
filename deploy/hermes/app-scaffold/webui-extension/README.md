# NV oOS Hello — Hermes WebUI extension scaffold

Minimal bundle showing the Hermes WebUI extension shape. Copy it under a new
id to build a real NV oOS extension.

## Shape

```
webui-extension/
├── extension.json     # metadata + permissions + asset lists (gallery format)
├── manifest.json      # flat { extensions: [...] } list the WebUI reads
└── assets/
    ├── panel.js       # injected before </body> (IIFE, no globals leak)
    └── panel.css      # injected into <head>
```

## Deploy

Two ways the WebUI finds a bundle:

1. **Managed gallery dir** (default): `~/.hermes/webui/extensions/<id>/` — what
   the one-click gallery uses. Drop the bundle there (or a new folder).
2. **`HERMES_WEBUI_EXTENSION_DIR`** (optional override): point it at a
   controlled 0700 directory; the WebUI serves it at `/extensions/...`.

For a one-off test on the host:

```bash
mkdir -p ~/.hermes/webui/extensions/nv-oos-hello
cp -r extension.json manifest.json assets ~/.hermes/webui/extensions/nv-oos-hello/
```

Reload the WebUI (no restart required for manifest-bundle extensions). Check
**Settings → Extensions** or `GET /api/extensions/status`.

## Trust

An extension runs with the **full WebUI session authority** — only install code
you trust as much as the WebUI source. Verify against
`/opt/hermes-webui/docs/EXTENSIONS.md` on the host before shipping a bundle.
