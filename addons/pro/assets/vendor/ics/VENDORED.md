# Vendored: `ics` 3.12.0

Source: `https://registry.npmjs.org/ics/-/ics-3.12.0.tgz` (ISC, Adam Gibbons).

`index.js` is a **single-file CommonJS bundle** built with esbuild from the
package's `dist/index.js` plus its runtime dependency closure
(`nanoid@3`, `runes2`, `yup`, `property-expr`, `tiny-case`, `toposort`).

Bundling is required for two reasons:

1. The published package is a multi-file CommonJS tree whose entry does
   `require("./pipeline")` and reaches bare packages (`nanoid`, `runes2`,
   `yup`). A partial extraction (only `index.js` + `package.json`) fails at
   `require()` time.
2. The Pro distribution excludes `node_modules` from the zip
   (`bin/build-plugin-zip.sh`), so a `node_modules/` closure would work from a
   git checkout but disappear from the shipped plugin.

## Rebuild

```sh
npm install --prefix /tmp/ics ics@3.12.0 esbuild
/tmp/ics/node_modules/.bin/esbuild \
  /tmp/ics/node_modules/ics/dist/index.js \
  --bundle --platform=node --format=cjs --target=node18 \
  --legal-comments=eof --outfile=addons/pro/assets/vendor/ics/index.js
```

## Vetting

`node bin/vet-npm-package.mjs ics` → **REVIEW**

- ISC licence, 3 runtime deps, active repository, ~920k downloads/week.
- Only flag: no npm provenance attestation.
- No install scripts, no OSV advisories at the vendored version, not
  deprecated.

## Consumers

- `addons/pro/includes/npm-integration-filters.php` →
  `wp_mcp_ai_check_vendor_packages()` (admin availability notice).
- Content Graph Pro mirror: `export_calendar_ics` availability check.

The base Pro `export_calendar_ics` tool now generates ICS through the
media-worker sidecar or the `wp_mcp_ai_ics_generate_calendar` filter, so this
vendor entry is the fallback/legacy path.
