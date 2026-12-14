# Bootstrap autoload & runtime cost (v1.2.36+)

Measured 2026-12-14 on a 1.2.31 live build while investigating a ~0.87 s
NV oOS Complete bootstrap cost. The changes below shipped in the repo (1.2.36)
and target per-request file includes, not the WordPress/plugin baseline.

## What changed

### 1. Loader skips class-only guarded requires via the Composer classmap

`includes/bootstrap/autoload.php` stores the Composer `ClassLoader` in
`$GLOBALS['wp_mcp_ai_composer_loader']`. `includes/bootstrap/loader.php` then
provides:

- `wp_mcp_ai_get_composer_loader()` — returns that loader (or looks it up with
  `ClassLoader::getRegisteredLoaders()` matching `WP_MCP_AI_PATH . 'vendor'`).
- `wp_mcp_ai_get_autoload_file_class_map()` — plugin-relative path ⇒ class name
  from `ClassLoader::getClassMap()`. Paths are lexically normalised (handles
  `vendor/composer/../..` and Windows drive prefixes). Cached per request.
- `wp_mcp_ai_autoload_side_effect_files()` — relative path ⇒ `true` for guarded
  files that define top-level functions or execute at include time (hooks,
  init/bootstrap calls, inline renderers, CLIs). These stay eager. It is a
  manual blocklist enforced by `tests/test-loader-autoload-classmap.php`
  (token scan of every guarded file): when adding a guarded require, update
  this list in the same commit.
- `wp_mcp_ai_class_exists_via_autoload( $file_path )`:
  - `WP_MCP_AI_AUTOLOAD_CLASSES` false ⇒ `false` (force require).
  - missing file ⇒ records it via `wp_mcp_ai_record_missing_file()` and returns
    `true` (graceful degradation; do not `require_once` a missing path).
  - outside `WP_MCP_AI_PATH`, not in classmap, class already loaded, or in the
    side-effect blocklist ⇒ short-circuits accordingly; a class-only mapped
    file is skipped only when `$loader->findFile( $class_name )` resolves to the
    same realpath as `$file_path`.

At the time of the change, 274 of 369 guarded files were skipped and 95 remained
eager.

### 2. Pro vendor autoloader is lazy

`addons/pro/mcp-ai-wpoos-pro.php`:

- `wp_mcp_ai_pro_init()` no longer `require_once`s `addons/pro/vendor/autoload.php`.
  It registers `wp_mcp_ai_pro_register_vendor_autoload_shim()` instead — a
  prepended `spl_autoload_register( ..., true, true )` that only triggers the
  Pro autoloader for prefixes returned by `wp_mcp_ai_pro_vendor_class_prefixes()`
  (`Complex\`, `Composer\Pcre\`, `DVDoug\BoxPacker\`, `Dompdf\`, `FontLib\`,
  `Masterminds\`, `Matrix\`, `PhpOffice\`, `Psr\SimpleCache\`, `Sabberworm\`,
  `Safe\`, `Smalot\`, `Svg\`, `Symfony\Component\Yaml\`,
  `Symfony\Polyfill\Ctype\`, `Symfony\Polyfill\Mbstring\`, `ZipStream\`,
  `thiagoalessio\TesseractOCR\`, plus global `TCPDF`, `QRcode`, `PDF417`,
  `Datamatrix`, `TesseractOCR`). Shared root-vendor prefixes such as
  `Symfony\Component\Process` and `Psr\Log` are deliberately **not** listed.
- `wp_mcp_ai_pro_load_vendor_autoloader()` requires the autoloader once,
  verifies `wp_mcp_ai_pro_vendor_is_intact()` (admin notice + debug log on
  incomplete vendor), stores the returned loader in
  `$GLOBALS['wp_mcp_ai_pro_composer_loader']`, and caches the boolean result.
- `wp_mcp_ai_pro_register_tools()` calls
  `wp_mcp_ai_pro_load_vendor_autoloader()` before requiring tool files, so tools
  that use Dompdf/PhpSpreadsheet/Safe still work.

Effect: non-admin requests (`wp-login.php`, REST, front-end) avoid ~172–177 Pro
vendor/init files (mostly thecodingmachine/safe). Admin tool registration still
loads the vendor tree because it requires the tools anyway.

## Stale-classmap trap

`addons/pro/vendor/` is committed and root/dev vendor volumes can be old. A
newly added class may be absent from `ClassLoader::getClassMap()` until a fresh
`composer install` (production zip builds run
`composer install --no-dev --prefer-dist --classmap-authoritative`). The loader
handles that safely: an unmapped guarded file is required eagerly. Tests,
however, must not assert that every guarded file is in the classmap of a
long-lived vendor volume — pick files known to be mapped, or regenerate the
vendor. On 2026-12-14 the test vendor classmap predated
`includes/security/class-wp-mcp-ai-ai-safety-guard.php`.

## Measuring bootstrap cost

- Plugin runtime context: `wp_mcp_ai_is_plugin_runtime_context()` is `false` on
  `wp-login.php`/plain front-end and `true` on admin/AJAX/cron/REST/CLI. Tool
  registration is eager only in runtime context (admin), so `wp-login.php` and
  REST are the clean places to measure plugin load.
- For HTTP attribution, a temporary mu-plugin logging `microtime( true )` and
  `count( get_included_files() )` at `muplugins_loaded`, `plugins_loaded`
  priorities, `init` priorities and `shutdown` (only when `?nvoos_profile=1`)
  works; remove it and its log after profiling. `get_included_files()` deltas
  separate file-count regressions (e.g. Pro init 531 files; admin tool
  registration +1,271 files) from CPU time.
- Prefer HTTP measurement over `wp eval-file` for attribution: CLI loads before
  `plugins_loaded`, so the loader's `did_action( 'plugins_loaded' )` branch
  changes which phase files are attributed to.
- Baseline context from the live investigation: total site per-request skip cost
  was ~2.48 s; skipping NV oOS Complete saved ~866 ms, WooCommerce ~715 ms, all
  plugins ~427 ms. Within NV oOS Complete, Pro init vendor files were ~172–177
  files and admin tool registration added ~366 ms / ~1,271 files.

## Remaining known cost

`WP_MCP_AI_Tool_Registry::should_eager_load_default_tools()` returns true in
plugin runtime context, so admin requests register base (~276) + Pro (~1,035)
tools by requiring every tool file (`wp_mcp_ai_register_tools` priority 20).
A true lazy tool loader (register definitions, require files on execute) is the
next candidate optimization; not implemented as of 1.2.36.

## Tests

- `tests/test-loader-autoload-classmap.php` — classmap coverage, class-only
  skip behavior, side-effect eager behavior, blocklist-guarded sync.
- `tests/test-pro-vendor-lazy-autoload.php` — prefix scoping and on-demand
  PhpSpreadsheet resolution.
