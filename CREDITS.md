# Credits & Acknowledgements

> **Open Operator System (NV oOS)** is built on the shoulders of a remarkable
> open-source ecosystem. This file is the canonical, authoritative index of
> every third-party resource shipped with NV oOS, so every upstream author gets
> the recognition they deserve.
>
> Last reviewed: **5 December 2026** · Plugin **1.2.29** · Pro addon **1.1.25**
> · Maintained alongside `readme.txt == Credits ==`, `credits.scope.json`,
> `docs/project/THIRD_PARTY_ASSETS.md`, `includes/bundled-skills/THIRD_PARTY_NOTICES.md`,
> `addons/pro/includes/bundled-skills/THIRD_PARTY_NOTICES.md`, and
> `plugins/nvoos-content-graph-ai-platform/data/bundled-skills/THIRD_PARTY_NOTICES.md`.

## Project Identity

| Field | Value |
|-------|-------|
| **Project** | Open Operator System (NV oOS) |
| **Maintainer** | [NV Digital Solutions](https://nvdigitalsolutions.com/) |
| **Repository** | <https://github.com/nvdigitalsolutions/mcp-ai-wpoos> |
| **Base plugin license** | [GPLv3 or later](LICENSE) |
| **Pro addon license** | Proprietary — © NV Digital Solutions, all rights reserved |
| **Algorave addon license** | AGPL-3.0-or-later (bundles `@strudel/web` AGPL-3.0) |
| **First-party packages** | MIT (most), GPL-3.0-or-later (`nvoos/wordpress-adapter`), proprietary (`nvoos/laravel-adapter`) |

NV oOS now ships as a **multi-product stack**. The repository holds several
differently-licensed products in one tree, and the license of an artifact is
not the license of the repository. The map below is the authoritative summary.

### License map

| Artifact | License |
|----------|---------|
| Base plugin (`mcp-ai-wpoos.php`, `includes/`, `assets/`) | GPL-3.0-or-later |
| `core/` (`mcp-ai-wpoos-core.php`) | GPL-3.0-or-later |
| `lib/core` (`nvoos/core`) | MIT |
| `lib/forms-core` (`nvoos/forms-core`) | MIT |
| `lib/craft-adapter` (`nvoos/craft-adapter`) | MIT |
| `lib/wordpress-adapter` (`nvoos/wordpress-adapter`) | GPL-3.0-or-later |
| `lib/laravel-adapter` (`nvoos/laravel-adapter`) | Proprietary |
| `addons/algorave` | AGPL-3.0-or-later |
| `addons/nvoos-mcp-tool-pack` | MIT |
| `addons/pro` | Proprietary — commercial license (see `addons/pro/README.md`) |
| `addons/canvas`, `cornerstone3d`, `graphify`, `embedded`, `fantasy-football` | Proprietary |
| `addons/cloud-worker`, `addons/media-worker` | Proprietary / UNLICENSED |
| `addons/saas-controller`, `checkout-api`, `nvoos-astro-bridge`, `schedule-anything-platform`, `schedule-anything-spa`, `tenant-router` | Proprietary / UNLICENSED |
| `plugins/nvoos-content-graph`, `plugins/nvoos-forge-bridge` | GPL-3.0-or-later |
| `plugins/nvoos-content-graph-ai`, `plugins/nvoos-content-graph-ai-platform`, `plugins/nvoos-content-graph-pro` | Proprietary |
| Other addons (`docs-hub`, `chat-spa`, `canvas-toolkit`, `document-editor`, `media-studio`, `toolkit-shell`, `cloudways-dashboard`, `comic-reader`, `librechat`, `nvoos-design-system`, `nvoos-wifi`, `page-agent`, `fleet-operator`, `mcp-gateway`, `mcp-wordpress-gateway`, `chatgpt-plugin`, `chatgpt-gateway-plugin`, `claude-gateway-plugin`) | GPL-3.0-or-later |
| `examples/nvoos-astro-forge`, `examples/nvoos-astro-velocity` | MIT |
| Other `examples/*` | See the product `LICENSE` / `NOTICE.md` (mixed proprietary, UNLICENSED, and MIT) |

Third-party dependencies retain their upstream licenses (mostly MIT,
Apache-2.0, ISC, BSD, LGPL, and OFL). The table column on each entry below
indicates exactly which distribution bundles which resource.

---

## How to Read This File

* **Distribution tiers** — every section is labelled Tier 1–6. The tier tells
  you whether the artifact ships in the WordPress.org base build, the Pro ZIP,
  a standalone product release, or is development-only.
* **PHP dependencies** — installed via Composer (`composer.lock`,
  `addons/pro/composer.lock`, `lib/*/composer.json`, or the Laravel
  skeleton). Each row links to the upstream repository and license.
* **JavaScript dependencies (npm)** — declared in `package.json` /
  `addons/*/package.json`. Versions are the declared ranges. The Pro addon
  additionally has a **resolved** vendored tree, listed separately.
* **Vendored JavaScript** — files committed verbatim under
  `assets/js/vendor/`, `addons/*/assets/{js/,}vendor/`, or
  `plugins/*/assets/vendor/`. Each carries its own `LICENSE` file alongside
  the bundle.
* **Bundled Agent Skills** — curated `SKILL.md` files. The three
  `THIRD_PARTY_NOTICES.md` files linked below carry the full per-skill
  attribution; this file does not duplicate them.
* **Fonts and model weights** — embedded fonts used by PDF generation, and
  model weights that a companion app downloads at runtime (never bundled).
* **Pointer-only inventories** — a few trees are too large to inline
  (Laravel's 122-package Composer tree, Dictate's 846-crate Rust tree). Those
  entries name the artifact and link the lockfile/NOTICE as the authoritative
  inventory.
* **Methodology / inspiration** — projects whose ideas, schemas, or workflows
  shaped NV oOS without code being copied.

---

## Distribution Scope

| Tier | Artifact family | Ships in |
|------|-----------------|----------|
| **1 — Base plugin** | `includes/`, `assets/`, `core/` | WordPress.org ZIP and base ZIP |
| **2 — Pro addon** | `addons/pro/` (incl. SPA v2, node services, vendored tree) | Pro ZIP and combined ZIP |
| **3 — Standalone open-source addons & plugins** | GPL/AGPL/MIT addons and the Content Graph/Forge Bridge plugins | Their own ZIP / standalone repository |
| **4 — Proprietary addons, plugins & services** | Pro, canvas, graphify, cornerstone3d, embedded, fantasy-football, cloud-worker, media-worker, saas-controller, checkout-api, astro-bridge, schedule-anything, tenant-router, CG AI/Pro, Laravel adapter | Their own ZIP / standalone repository |
| **5 — Standalone apps & bridges** | Astro Forge, Astro Velocity, Complete Console, Dictate, QB MCPs, Frappe Bridge, Service Exchange, Vite Demo, Mailjet bridge, Funiq/Helpdesk/Schedule Anything deploy apps | Their own repository or deploy target |
| **6 — Development-only** | Generated Forge frontends, `tests/qa`, `.agents/skills/` | Not distributed |

> **Note on `CREDITS.md` packaging:** the release workflows exclude
> `CREDITS.md` from the plugin ZIPs. The shipped attribution surfaces are
> `readme.txt` (`== Credits ==`, `== External Services ==`) and the **NV oOS →
> Pro Packages** admin screen for Pro npm packages. This file is the canonical
> repository index that feeds those surfaces.

---

## Tier 1 — Base Plugin

### PHP Dependencies (`composer.lock`)

Distributed under the base plugin (GPLv3). All packages are MIT-licensed and
GPL-compatible. License files live alongside each package under `vendor/<name>/`.

| Package | Version | License | Upstream |
|---------|---------|---------|----------|
| `composer/installers` | v2.4.0 | MIT | <https://github.com/composer/installers> |
| `guzzlehttp/guzzle` | 7.19.2 | MIT | <https://github.com/guzzle/guzzle> |
| `guzzlehttp/promises` | 2.6.5 | MIT | <https://github.com/guzzle/promises> |
| `guzzlehttp/psr7` | 2.13.9 | MIT | <https://github.com/guzzle/psr7> |
| `league/oauth2-client` | 2.9.0 | MIT | <https://github.com/thephpleague/oauth2-client> |
| `nyholm/psr7` | 1.8.2 | MIT | <https://github.com/Nyholm/psr7> |
| `psr/cache` | 1.0.1 | MIT | <https://github.com/php-fig/cache> |
| `psr/container` | 1.1.2 | MIT | <https://github.com/php-fig/container> |
| `psr/event-dispatcher` | 1.0.0 | MIT | <https://github.com/php-fig/event-dispatcher> |
| `psr/http-client` | 1.0.3 | MIT | <https://github.com/php-fig/http-client> |
| `psr/http-factory` | 1.1.0 | MIT | <https://github.com/php-fig/http-factory> |
| `psr/http-message` | 2.0 | MIT | <https://github.com/php-fig/http-message> |
| `psr/log` | 1.1.4 | MIT | <https://github.com/php-fig/log> |
| `ralouphie/getallheaders` | 3.0.3 | MIT | <https://github.com/ralouphie/getallheaders> |
| `symfony/cache` | v5.4.59 | MIT | <https://github.com/symfony/cache> |
| `symfony/cache-contracts` | v2.5.4 | MIT | <https://github.com/symfony/cache-contracts> |
| `symfony/deprecation-contracts` | v2.5.4 | MIT | <https://github.com/symfony/deprecation-contracts> |
| `symfony/filesystem` | v5.4.56 | MIT | <https://github.com/symfony/filesystem> |
| `symfony/http-client` | v5.4.59 | MIT | <https://github.com/symfony/http-client> |
| `symfony/http-client-contracts` | v2.5.5 | MIT | <https://github.com/symfony/http-client-contracts> |
| `symfony/polyfill-ctype` | v1.37.0 | MIT | <https://github.com/symfony/polyfill-ctype> |
| `symfony/polyfill-mbstring` | v1.44.1 | MIT | <https://github.com/symfony/polyfill-mbstring> |
| `symfony/polyfill-php73` | v1.37.0 | MIT | <https://github.com/symfony/polyfill-php73> |
| `symfony/polyfill-php80` | v1.43.0 | MIT | <https://github.com/symfony/polyfill-php80> |
| `symfony/polyfill-php81` | v1.38.1 | MIT | <https://github.com/symfony/polyfill-php81> |
| `symfony/process` | v5.4.51 | MIT | <https://github.com/symfony/process> |
| `symfony/service-contracts` | v2.5.4 | MIT | <https://github.com/symfony/service-contracts> |
| `symfony/translation-contracts` | v2.5.4 | MIT | <https://github.com/symfony/translation-contracts> |
| `symfony/validator` | v5.4.59 | MIT | <https://github.com/symfony/validator> |
| `symfony/var-exporter` | v5.4.45 | MIT | <https://github.com/symfony/var-exporter> |

PSR packages are © PHP-FIG contributors. Symfony components are
© Fabien Potencier and the Symfony contributors.

### JavaScript Dependencies (`package.json`)

Bundled into the base plugin via esbuild (`esbuild.config.js`) or copied into
`assets/js/vendor/` at build time. Detailed update procedures live in
[`docs/project/THIRD_PARTY_ASSETS.md`](docs/project/THIRD_PARTY_ASSETS.md).

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@dnd-kit/core` | ^6.1.0 | MIT | <https://github.com/clauderic/dnd-kit> |
| `@dnd-kit/sortable` | ^8.0.0 | MIT | <https://github.com/clauderic/dnd-kit> |
| `@dnd-kit/utilities` | ^3.2.2 | MIT | <https://github.com/clauderic/dnd-kit> |
| `@microsoft/fetch-event-source` | ^2.0.1 | MIT | <https://github.com/Azure/fetch-event-source> |
| `@mlc-ai/web-llm` | ^0.2.80 | Apache-2.0 | <https://github.com/mlc-ai/web-llm> |
| `@neplex/vectorizer` | ^0.0.5 | MIT | <https://github.com/neplextech/vectorizer> |
| `chart.js` | ^4.4.7 | MIT | <https://github.com/chartjs/Chart.js> |
| `dompurify` | ^3.5.1 | MPL-2.0 OR Apache-2.0 | <https://github.com/cure53/DOMPurify> |
| `ky` | ^1.14.0 | MIT | <https://github.com/sindresorhus/ky> |
| `marked` | ^9.1.6 | MIT | <https://github.com/markedjs/marked> |
| `react` | ^18.2.0 | MIT | <https://github.com/facebook/react> |
| `react-dom` | ^18.2.0 | MIT | <https://github.com/facebook/react> |
| `react-error-boundary` | ^6.0.0 | MIT | <https://github.com/bvaughn/react-error-boundary> |
| `reactflow` | ^11.10.4 | MIT | <https://github.com/xyflow/xyflow> |
| `zustand` | ^4.5.6 | MIT | <https://github.com/pmndrs/zustand> |

**Optional dependencies** — installed only when the operator opts into the
LangChain-backed experiments; not bundled in the default build:

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@langchain/community` | ^1.1.0 | MIT | <https://github.com/langchain-ai/langchainjs> |
| `@langchain/core` | ^1.1.8 | MIT | <https://github.com/langchain-ai/langchainjs> |
| `langchain` | ^1.2.3 | MIT | <https://github.com/langchain-ai/langchainjs> |

Build-time only (not shipped to end users): `@babel/*`, `@wordpress/*`,
`esbuild`, `eslint`, `jest`, `babel-loader`, `clean-css`, `uglify-js`,
`webpack` plugins. Each is MIT- or Apache-2.0-licensed by its respective
upstream (Babel team, Automattic / WordPress contributors, the esbuild author
Evan Wallace, OpenJS Foundation).

### Vendored JavaScript — Base Plugin

| Location | Component | Version | License | Upstream |
|----------|-----------|---------|---------|----------|
| `assets/js/vendor/chart.min.js` | Chart.js | 4.4.1 | MIT | <https://github.com/chartjs/Chart.js> |
| `assets/js/vendor/jquery-ui-sortable.min.js` | jQuery UI (Sortable bundle) | 1.14.2 | MIT | <https://github.com/jquery/jquery-ui> |
| `assets/js/vendor/konva/konva-9.3.16.min.js` | Konva | 9.3.16 | MIT | <https://github.com/konvajs/konva> |
| `assets/js/vendor/neplex-vectorizer/` | @neplex/vectorizer | 0.0.5 | MIT | <https://github.com/neplextech/vectorizer> |

The jQuery UI bundle is derived from WordPress core's
`wp-includes/js/jquery/ui/` and carries the OpenJS Foundation MIT header.

---

## Tier 2 — Pro Addon

### PHP Dependencies (`addons/pro/composer.lock`)

Bundled with the Pro addon only. License files live under
`addons/pro/vendor/<name>/`.

| Package | Version | License | Upstream |
|---------|---------|---------|----------|
| `composer/pcre` | 3.4.0 | MIT | <https://github.com/composer/pcre> |
| `dompdf/dompdf` | v3.1.6 | LGPL-2.1 | <https://github.com/dompdf/dompdf> |
| `dompdf/php-font-lib` | 1.0.2 | LGPL-2.1-or-later | <https://github.com/dompdf/php-font-lib> |
| `dompdf/php-svg-lib` | 1.0.2 | LGPL-3.0-or-later | <https://github.com/dompdf/php-svg-lib> |
| `dvdoug/boxpacker` | 3.12.1 | MIT | <https://github.com/dvdoug/BoxPacker> |
| `maennchen/zipstream-php` | 3.1.2 | MIT | <https://github.com/maennchen/ZipStream-PHP> |
| `markbaker/complex` | 3.0.2 | MIT | <https://github.com/MarkBaker/PHPComplex> |
| `markbaker/matrix` | 3.0.1 | MIT | <https://github.com/MarkBaker/PHPMatrix> |
| `masterminds/html5` | 2.13.0 | MIT | <https://github.com/Masterminds/html5-php> |
| `phpoffice/math` | 0.3.0 | MIT | <https://github.com/PHPOffice/Math> |
| `phpoffice/phpspreadsheet` | 5.13.0 | MIT | <https://github.com/PHPOffice/PhpSpreadsheet> |
| `phpoffice/phpword` | 1.4.0 | LGPL-3.0-only | <https://github.com/PHPOffice/PHPWord> |
| `phpoffice/wmf` | 0.2.1 | MIT | <https://github.com/PHPOffice/WMF> |
| `psr/log` | 3.0.2 | MIT | <https://github.com/php-fig/log> |
| `psr/simple-cache` | 3.0.0 | MIT | <https://github.com/php-fig/simple-cache> |
| `sabberworm/php-css-parser` | v9.3.0 | MIT | <https://github.com/MyIntervals/PHP-CSS-Parser> |
| `smalot/pdfparser` | v2.15.0 | LGPL-3.0 | <https://github.com/smalot/pdfparser> |
| `symfony/deprecation-contracts` | v3.8.1 | MIT | <https://github.com/symfony/deprecation-contracts> |
| `symfony/polyfill-ctype` | v1.37.0 | MIT | <https://github.com/symfony/polyfill-ctype> |
| `symfony/polyfill-mbstring` | v1.44.1 | MIT | <https://github.com/symfony/polyfill-mbstring> |
| `symfony/yaml` | v6.4.51 | MIT | <https://github.com/symfony/yaml> |
| `tecnickcom/tc-lib-barcode` | 2.17.11 | LGPL-3.0-or-later | <https://github.com/tecnickcom/tc-lib-barcode> |
| `tecnickcom/tc-lib-color` | 3.2.5 | LGPL-3.0-or-later | <https://github.com/tecnickcom/tc-lib-color> |
| `tecnickcom/tc-lib-file` | 3.9.18 | LGPL-3.0-or-later | <https://github.com/tecnickcom/tc-lib-file> |
| `tecnickcom/tc-lib-pdf` | 8.94.0 | LGPL-3.0-or-later | <https://github.com/tecnickcom/tc-lib-pdf> |
| `tecnickcom/tc-lib-pdf-encrypt` | 2.12.9 | LGPL-3.0-or-later | <https://github.com/tecnickcom/tc-lib-pdf-encrypt> |
| `tecnickcom/tc-lib-pdf-filter` | 2.11.17 | LGPL-3.0-or-later | <https://github.com/tecnickcom/tc-lib-pdf-filter> |
| `tecnickcom/tc-lib-pdf-font` | 4.14.0 | LGPL-3.0-or-later | <https://github.com/tecnickcom/tc-lib-pdf-font> |
| `tecnickcom/tc-lib-pdf-graph` | 2.20.2 | LGPL-3.0-or-later | <https://github.com/tecnickcom/tc-lib-pdf-graph> |
| `tecnickcom/tc-lib-pdf-image` | 3.16.2 | LGPL-3.0-or-later | <https://github.com/tecnickcom/tc-lib-pdf-image> |
| `tecnickcom/tc-lib-pdf-page` | 4.20.2 | LGPL-3.0-or-later | <https://github.com/tecnickcom/tc-lib-pdf-page> |
| `tecnickcom/tc-lib-pdf-parser` | 3.16.15 | LGPL-3.0-or-later | <https://github.com/tecnickcom/tc-lib-pdf-parser> |
| `tecnickcom/tc-lib-pdf-sign` | 2.0.18 | LGPL-3.0-or-later | <https://github.com/tecnickcom/tc-lib-pdf-sign> |
| `tecnickcom/tc-lib-unicode` | 3.4.2 | LGPL-3.0-or-later | <https://github.com/tecnickcom/tc-lib-unicode> |
| `tecnickcom/tc-lib-unicode-data` | 3.1.10 | LGPL-3.0-or-later | <https://github.com/tecnickcom/tc-lib-unicode-data> |
| `tecnickcom/tcpdf` | 7.0.35 | LGPL-3.0-or-later | <https://github.com/tecnickcom/TCPDF> |
| `thecodingmachine/safe` | v3.4.0 | MIT | <https://github.com/thecodingmachine/safe> |
| `thiagoalessio/tesseract_ocr` | 2.13.0 | MIT | <https://github.com/thiagoalessio/tesseract-ocr-for-php> |

### JavaScript Dependencies (`addons/pro/package.json`)

Declared ranges. Most ship as committed copies under
`addons/pro/assets/vendor/<name>/`; the resolved vendored versions are listed
in the next subsection.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@puppeteer/browsers` (optional) | ^2.0.0 | Apache-2.0 | <https://github.com/puppeteer/puppeteer> |
| `@remotion/bundler` | ^4.0.0 | Remotion License (custom) | <https://github.com/remotion-dev/remotion> |
| `@remotion/cli` | ^4.0.0 | Remotion License (custom) | <https://github.com/remotion-dev/remotion> |
| `@remotion/renderer` | ^4.0.0 | Remotion License (custom) | <https://github.com/remotion-dev/remotion> |
| `@turf/turf` | ^7.3.2 | MIT | <https://github.com/Turfjs/turf> |
| `@types/pdfkit` | ^0.17.4 | MIT | <https://github.com/DefinitelyTyped/DefinitelyTyped> |
| `@woocommerce/woocommerce-rest-api` | ^1.0.1 | MIT | <https://github.com/woocommerce/woocommerce-rest-api-js-lib> |
| `axios` | ^1.21.0 | MIT | <https://github.com/axios/axios> |
| `canvas` (optional) | ^3.2.3 | MIT | <https://github.com/Automattic/node-canvas> |
| `chart.js` | ^4.4.7 | MIT | <https://github.com/chartjs/Chart.js> |
| `cheerio` | ^1.0.0 | MIT | <https://github.com/cheeriojs/cheerio> |
| `csv-parse` | ^7.0.2 | MIT | <https://github.com/adaltas/node-csv> |
| `csv-stringify` | ^6.5.2 | MIT | <https://github.com/adaltas/node-csv> |
| `currency.js` | ^2.0.4 | MIT | <https://github.com/scurker/currency.js> |
| `d3` | ^7.8.5 | ISC | <https://github.com/d3/d3> |
| `docx` | ^9.5.1 | MIT | <https://github.com/dolanmiu/docx> |
| `email-validator` | ^2.0.4 | MIT | <https://github.com/manishsaraan/email-validator> |
| `exceljs` | ^4.4.0 | MIT | <https://github.com/exceljs/exceljs> |
| `facebook-nodejs-business-sdk` | ^24.0.1 | Facebook Platform Policy + SDK license | <https://github.com/facebook/facebook-nodejs-business-sdk> |
| `fast-csv` | ^5.0.0 | MIT | <https://github.com/C2FO/fast-csv> |
| `ffmpeg-static` (optional) | ^5.3.0 | **GPL-3.0-or-later** | <https://github.com/eugeneware/ffmpeg-static> |
| `ffprobe-static` (optional) | ^3.1.0 | MIT | <https://github.com/joshwnj/ffprobe-static> |
| `fluent-ffmpeg` (optional) | ^2.1.3 | MIT | <https://github.com/fluent-ffmpeg/node-fluent-ffmpeg> |
| `franc` | ^6.1.0 | MIT | <https://github.com/wooorm/franc> |
| `gif-encoder` | ^0.7.2 | MIT | <https://github.com/twolfson/gif-encoder> |
| `google-translate-api-x` | ^10.7.0 | MIT | <https://github.com/AidanWelch/google-translate-api> |
| `i18next` | ^26.3.4 | MIT | <https://github.com/i18next/i18next> |
| `ical-generator` | ^8.0.1 | MIT | <https://github.com/sebbo2002/ical-generator> |
| `ics` | ^3.12.0 | ISC | <https://github.com/adamgibbons/ics> |
| `iso-639-1` | ^3.1.0 | MIT | <https://github.com/meikidd/iso-639-1> |
| `katex` | ^0.18.2 | MIT | <https://github.com/KaTeX/KaTeX> |
| `libphonenumber-js` | ^1.11.21 | MIT | <https://gitlab.com/catamphetamine/libphonenumber-js> |
| `linkedin-api-client` | ^0.3.0 | See package `LICENSE.md` | <https://github.com/linkedin-developers/linkedin-api-js-client> |
| `mailparser` | ^3.9.9 | MIT | <https://github.com/nodemailer/mailparser> |
| `mathjs` | ^15.2.0 | Apache-2.0 | <https://github.com/josdejong/mathjs> |
| `mjml` | ^5.0.0-alpha.10 | MIT | <https://github.com/mjmlio/mjml> |
| `node-ensure` | ^0.0.0 | MIT | <https://github.com/bauerca/node-ensure> |
| `nodemailer` | ^10.1.4 | MIT-0 | <https://github.com/nodemailer/nodemailer> |
| `p-queue` | ^8.0.1 | MIT | <https://github.com/sindresorhus/p-queue> |
| `pdf-lib` | ^1.17.1 | MIT | <https://github.com/Hopding/pdf-lib> |
| `pdf-parse` | ^1.1.4 | MIT | <https://github.com/mehmet-kozan/pdf-parse> |
| `pdfjs-dist` | ^4.9.155 | Apache-2.0 | <https://github.com/mozilla/pdf.js> |
| `pdfkit` | ^0.17.2 | MIT | <https://github.com/foliojs/pdfkit> |
| `prettier` | ^3.8.3 | MIT | <https://github.com/prettier/prettier> |
| `puppeteer-core` (optional) | ^21.0.0 | Apache-2.0 | <https://github.com/puppeteer/puppeteer> |
| `qrcode` | ^1.5.4 | MIT | <https://github.com/soldair/node-qrcode> |
| `regression` | ^2.0.1 | MIT | <https://github.com/Tom-Alexander/regression-js> |
| `remotion` | ^4.0.459 | Remotion License (custom) | <https://github.com/remotion-dev/remotion> |
| `sharp` | ^0.35.5 | Apache-2.0 | <https://github.com/lovell/sharp> |
| `stripe` | ^14.0.0 | MIT | <https://github.com/stripe/stripe-node> |
| `subtitle` | ^3.0.0 | MIT | <https://github.com/gsantiago/subtitle.js> |
| `tesseract.js` | ^5.1.1 | Apache-2.0 | <https://github.com/naptha/tesseract.js> |
| `turndown` | ^7.2.0 | MIT | <https://github.com/mixmark-io/turndown> |
| `twitter-api-v2` | ^1.15.2 | Apache-2.0 | <https://github.com/PLhery/node-twitter-api-v2> |
| `validator` | ^13.15.35 | MIT | <https://github.com/validatorjs/validator.js> |
| `video-stitch` | ^1.7.1 | ISC | <https://github.com/Anveio/video-stitch> |

> **Note on Remotion:** Remotion uses a custom non-OSS license. Pro
> deployments that render videos with Remotion at scale may require a separate
> Remotion license; see <https://www.remotion.dev/license>.

> **Note on Facebook SDK:** Use is governed by Facebook's Platform Policy in
> addition to the SDK's open-source license. Review their terms before
> production use.

> **Note on `ffmpeg-static`:** the vendored FFmpeg binary is
> **GPL-3.0-or-later**. The Pro addon invokes it as a separate process, not as
> a linked library; the release bundle must carry the GPL notice and a written
> source offer. See “Attribution Exceptions” below.

### Vendored Runtime Tree (`addons/pro/assets/vendor/manifest.json`)

Resolved versions of the committed Pro vendor tree. The manifest is generated
by `bin/generate-vendor-manifest.mjs` and checked in CI.

| Package | Version | License | Upstream |
|---------|---------|---------|----------|
| `@puppeteer/browsers` | 2.13.0 | Apache-2.0 | <https://github.com/puppeteer/puppeteer> |
| `@remotion/bundler` | 4.0.436 | Remotion License (custom) | <https://github.com/remotion-dev/remotion> |
| `@remotion/renderer` | 4.0.436 | Remotion License (custom) | <https://github.com/remotion-dev/remotion> |
| `canvas` | 2.11.2 | MIT | <https://github.com/Automattic/node-canvas> |
| `cheerio` | 1.2.0 | MIT | <https://github.com/cheeriojs/cheerio> |
| `cornerstone` | — | **Unresolved** (vendored without `package.json`) | — |
| `csv-parse` | 7.0.2 | MIT | <https://github.com/adaltas/node-csv> |
| `csv-stringify` | 6.6.0 | MIT | <https://github.com/adaltas/node-csv> |
| `currency.js` | 2.0.4 | MIT | <https://github.com/scurker/currency.js> |
| `docx` | 9.6.1 | MIT | <https://github.com/dolanmiu/docx> |
| `email-validator` | 2.0.4 | MIT | <https://github.com/manishsaraan/email-validator> |
| `exceljs` | 4.4.0 | MIT | <https://github.com/exceljs/exceljs> |
| `facebook-nodejs-business-sdk` | 24.0.1 | Facebook Platform Policy + SDK license | <https://github.com/facebook/facebook-nodejs-business-sdk> |
| `fast-csv` | 5.0.5 | MIT | <https://github.com/C2FO/fast-csv> |
| `ffmpeg-static` | 5.3.0 | **GPL-3.0-or-later** | <https://github.com/eugeneware/ffmpeg-static> |
| `ffprobe-static` | 3.1.0 | MIT | <https://github.com/joshwnj/ffprobe-static> |
| `fluent-ffmpeg` | 2.1.3 | MIT | <https://github.com/fluent-ffmpeg/node-fluent-ffmpeg> |
| `franc` | 6.2.0 | MIT | <https://github.com/wooorm/franc> |
| `gif-encoder` | 0.7.2 | MIT | <https://github.com/twolfson/gif-encoder> |
| `google-translate-api-x` | 10.7.2 | MIT | <https://github.com/AidanWelch/google-translate-api> |
| `i18next` | 26.7.2 | MIT | <https://github.com/i18next/i18next> |
| `ical-generator` | 8.1.1 | MIT | <https://github.com/sebbo2002/ical-generator> |
| `ics` | 3.12.0 | ISC | <https://github.com/adamgibbons/ics> |
| `iso-639-1` | 3.1.5 | MIT | <https://github.com/meikidd/iso-639-1> |
| `libphonenumber-js` | 1.12.40 | MIT | <https://gitlab.com/catamphetamine/libphonenumber-js> |
| `linkedin-api-client` | 0.3.0 | See package `LICENSE.md` | <https://github.com/linkedin-developers/linkedin-api-js-client> |
| `mailparser` | 3.9.10 | MIT | <https://github.com/nodemailer/mailparser> |
| `mjml` | 5.0.0-beta.1 | MIT | <https://github.com/mjmlio/mjml> |
| `node-ensure` | 0.0.0 | MIT | <https://github.com/bauerca/node-ensure> |
| `nodemailer` | 10.3.1 | MIT-0 | <https://github.com/nodemailer/nodemailer> |
| `pdf-lib` | 1.17.1 | MIT | <https://github.com/Hopding/pdf-lib> |
| `pdf-parse` | 1.1.4 | MIT | <https://github.com/mehmet-kozan/pdf-parse> |
| `pdfjs-dist` | 4.10.38 | Apache-2.0 | <https://github.com/mozilla/pdf.js> |
| `pdfkit` | 0.17.2 | MIT | <https://github.com/foliojs/pdfkit> |
| `puppeteer-core` | 21.11.0 | Apache-2.0 | <https://github.com/puppeteer/puppeteer> |
| `qrcode` | 1.5.4 | MIT | <https://github.com/soldair/node-qrcode> |
| `regression` | 2.0.1 | MIT | <https://github.com/Tom-Alexander/regression-js> |
| `remotion` | 4.0.459 | Remotion License (custom) | <https://github.com/remotion-dev/remotion> |
| `sharp` | 0.35.5 | Apache-2.0 | <https://github.com/lovell/sharp> |
| `stripe` | 14.25.0 | MIT | <https://github.com/stripe/stripe-node> |
| `subtitle` | 3.0.0 | MIT | <https://github.com/gsantiago/subtitle.js> |
| `tesseract.js` | 5.1.1 | Apache-2.0 | <https://github.com/naptha/tesseract.js> |
| `turf` | 7.3.4 | MIT | <https://github.com/Turfjs/turf> |
| `turndown` | 7.2.2 | MIT | <https://github.com/mixmark-io/turndown> |
| `twitter-api-v2` | 1.29.0 | Apache-2.0 | <https://github.com/PLhery/node-twitter-api-v2> |
| `validator` | 13.15.35 | MIT | <https://github.com/validatorjs/validator.js> |
| `video-stitch` | 1.7.1 | ISC | <https://github.com/Anveio/video-stitch> |
| `woocommerce-rest-api` | 1.0.2 | MIT | <https://github.com/woocommerce/woocommerce-rest-api-js-lib> |

> **Known gap:** `cornerstone` is vendored without a `package.json`, so its
> version and license cannot be resolved from the tree. It is recorded here as
> an open attribution item; see “Attribution Exceptions”.

### Pro SPA v2 (`addons/pro/assets/spa-v2/package.json`)

The modern TypeScript React admin panel replacing the legacy Pro SPA. Bundled
at `addons/pro/assets/spa-v2/assets/`.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@ai-sdk/react` | 1.2.12 | Apache-2.0 | <https://github.com/vercel/ai> |
| `@xyflow/react` | ^12.12.0 | MIT | <https://github.com/xyflow/xyflow> |
| `cytoscape` | ^3.33.1 | MIT | <https://github.com/cytoscape/cytoscape.js> |
| `cytoscape-fcose` | ^2.2.0 | MIT | <https://github.com/iVis-at-Bilkent/cytoscape.js-fcose> |
| `dompurify` | ^3.5.1 | MPL-2.0 OR Apache-2.0 | <https://github.com/cure53/DOMPurify> |
| `jquery` | ^3.7.1 | MIT | <https://github.com/jquery/jquery> |
| `marked` | ^9.1.6 | MIT | <https://github.com/markedjs/marked> |
| `react` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-dom` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-router-dom` | ^7.18.3 | MIT | <https://github.com/remix-run/react-router> |
| `zustand` | ^5.0.0 | MIT | <https://github.com/pmndrs/zustand> |

The `#/knowledge-graph` page vendors the NV oOS Content Graph explorer from
`plugins/nvoos-content-graph/assets/js/`.

### Legacy Pro SPA (`addons/pro/assets/spa/package.json`)

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `react-router-dom` | ^7.18.3 | MIT | <https://github.com/remix-run/react-router> |
| `zustand` | ^4.4.0 | MIT | <https://github.com/pmndrs/zustand> |

### Pro Node Services

| Location | Package | Version (declared) | License | Upstream |
|----------|---------|--------------------|---------|----------|
| `addons/pro/services/dietpi-proxy/` | `express` | ^4.21.0 | MIT | <https://github.com/expressjs/express> |
| `addons/pro/services/dietpi-proxy/` | `node-ssh` | ^13.2.0 | MIT | <https://github.com/steelbrain/node-ssh> |

The `addons/pro/node-services/` scripts (`canvas`, `fluent-ffmpeg`, `mjml`,
`pdfjs-dist`, `pdf-parse`, `prettier`, `sharp`, `tesseract.js`) resolve the
packages listed in the vendored tree above.

### YFinance Microservice (`addons/pro/services/yfinance/requirements.txt`)

Python 3.8+ service. Runtime packages only; `pytest`, `pytest-cov`,
`pytest-mock`, and `requests-mock` are development-only.

| Package | Version | License | Upstream |
|---------|---------|---------|----------|
| `Flask` | >=3.0.0 | BSD-3-Clause | <https://github.com/pallets/flask> |
| `Flask-CORS` | >=4.0.0 | MIT | <https://github.com/corydolphin/flask-cors> |
| `numpy` | >=1.24.0 | BSD-3-Clause | <https://github.com/numpy/numpy> |
| `pandas` | >=2.0.0 | BSD-3-Clause | <https://github.com/pandas-dev/pandas> |
| `python-dotenv` | >=1.0.0 | BSD-3-Clause | <https://github.com/theskumar/python-dotenv> |
| `python-json-logger` | >=2.0.7 | BSD-2-Clause | <https://github.com/madzak/python-json-logger> |
| `ratelimit` | >=2.2.1 | MIT | <https://github.com/tomasbasham/ratelimit> |
| `redis` | >=5.0.0 | MIT | <https://github.com/redis/redis-py> |
| `requests` | >=2.31.0 | Apache-2.0 | <https://github.com/psf/requests> |
| `yfinance` | >=0.2.40 | Apache-2.0 | <https://github.com/ranaroussi/yfinance> |

### Fonts

Bundled for PDF generation in the Pro addon. TCPDF 7 no longer ships font files;
the DejaVu TTFs now arrive with `dompdf/dompdf`:

| Font | Location | License | Author |
|------|----------|---------|--------|
| DejaVu (TTF) | `addons/pro/vendor/dompdf/dompdf/lib/fonts/` (`DejaVuSans*`, `DejaVuSerif*`, `DejaVuSansMono*`) | DejaVu Fonts License (Bitstream Vera derivative, free for redistribution) | DejaVu Fonts project — <https://dejavu-fonts.github.io/> |
| KaTeX fonts | bundled with `katex` npm package (Pro) | OFL-1.1 / MIT | KaTeX project — <https://github.com/KaTeX/KaTeX> |

The DejaVu license is embedded in each TTF's name table; nothing has been
altered.

---

## Tier 3 — Standalone Open-Source Addons & Plugins

These products ship as their own ZIP or repository. Each section lists the
runtime third-party packages; per-product `THIRD_PARTY_NOTICES.md` files carry
the full license texts where they exist.

### `addons/algorave/` — live-coding music addon

**License:** AGPL-3.0-or-later (combined work because it bundles
`@strudel/web` AGPL-3.0).

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@strudel/web` (optional) | ^1.2.5 | AGPL-3.0 | <https://github.com/tidalcycles/strudel> |
| `@tonejs/midi` | ^2.0.28 | MIT | <https://github.com/Tonejs/Midi> |
| `tonal` | ^6.3.0 | MIT | <https://github.com/tonaljs/tonal> |
| `tone` | ^15.0.4 | MIT | <https://github.com/Tonejs/Tone.js> |
| `webmidi` | ^3.1.11 | Apache-2.0 | <https://github.com/djipco/webmidi> |

`@strudel/web` is bundled at
`addons/algorave/assets/js/vendor/strudel/strudel-web-1.2.5.js`. Strudel is a
JavaScript port of TidalCycles by Felix Roos and contributors.

### `addons/chatgpt-plugin/` and `addons/chatgpt-gateway-plugin/`

**License:** GPL-3.0-or-later. These are ChatGPT/Codex plugin packages built
from first-party `SKILL.md` files and `mcp.json` / `plugin.json` manifests.
**No third-party runtime code ships in these addons.**

### `addons/claude-gateway-plugin/`

**License:** GPL-3.0-or-later. Claude Code plugin package with first-party
skills and a `/connect` command. **No third-party runtime code ships in this
addon.**

### `addons/canvas-toolkit/` — React canvas / node-graph SPA addon

**License:** GPLv3 or later.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@xyflow/react` | 12.4.0 | MIT | <https://github.com/xyflow/xyflow> |
| `bpmn-js` | ^18.16.1 | MIT | <https://github.com/bpmn-io/bpmn-js> |
| `mermaid` | ^11.15.0 | MIT | <https://github.com/mermaid-js/mermaid> |
| `react` | ^19.2.6 | MIT | <https://github.com/facebook/react> |
| `react-dom` | ^19.2.6 | MIT | <https://github.com/facebook/react> |
| `tldraw` | ^5.0.0 | MIT | <https://github.com/tldraw/tldraw> |

Build-time-only dev dependencies (not redistributed in `assets/dist/`):
`esbuild` (MIT), `typescript` (Apache-2.0), `@types/react` and `@types/react-dom`
(MIT). Full per-package license text lives in
[`addons/canvas-toolkit/THIRD_PARTY_NOTICES.md`](addons/canvas-toolkit/THIRD_PARTY_NOTICES.md).

### `addons/chat-spa/` — Tier E React chat SPA addon

**License:** GPLv3 or later.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@ai-sdk/react` | 1.2.12 | Apache-2.0 | <https://github.com/vercel/ai> |
| `dompurify` | ^3.5.1 | MPL-2.0 OR Apache-2.0 | <https://github.com/cure53/DOMPurify> |
| `marked` | ^9.1.6 | MIT | <https://github.com/markedjs/marked> |
| `react` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-dom` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `zod` | ^3.25.76 | MIT | <https://github.com/colinhacks/zod> |

Build-time-only dev dependencies: `esbuild` (MIT), `typescript` (Apache-2.0),
`@types/react` / `@types/react-dom` (MIT), `@axe-core/react` (MPL-2.0). Full
notice: [`addons/chat-spa/THIRD_PARTY_NOTICES.md`](addons/chat-spa/THIRD_PARTY_NOTICES.md).

### `addons/cloudways-dashboard/` — Cloudways fleet dashboard

**License:** GPLv3 or later.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `react` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-dom` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-router-dom` | ^7.18.3 | MIT | <https://github.com/remix-run/react-router> |

Full notice and license text: [`addons/cloudways-dashboard/THIRD_PARTY_NOTICES.md`](addons/cloudways-dashboard/THIRD_PARTY_NOTICES.md).

### `addons/comic-reader/` — comic archive reader

**License:** GPLv3 or later.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `libarchive.js` | ^1.3.0 | MIT | <https://github.com/nika-begiashvili/libarchivejs> |
| `react` | ^18.3.0 | MIT | <https://github.com/facebook/react> |
| `react-dom` | ^18.3.0 | MIT | <https://github.com/facebook/react> |

`libarchive.js` is loaded dynamically at runtime for CBR/CBZ/CB7/CBT
extraction; it is not bundled in the distributed plugin archive. Full notice:
[`addons/comic-reader/THIRD_PARTY_NOTICES.md`](addons/comic-reader/THIRD_PARTY_NOTICES.md).

### `addons/docs-hub/` — React documentation browser

**License:** GPLv3 or later.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `flexsearch` | 0.8.212 | Apache-2.0 | <https://github.com/nextapps-de/flexsearch> |
| `lowlight` | ^3.3.0 | MIT | <https://github.com/wooorm/lowlight> |
| `react` | 19.2.7 | MIT | <https://github.com/facebook/react> |
| `react-dom` | 19.2.7 | MIT | <https://github.com/facebook/react> |
| `react-markdown` | 10.1.0 | MIT | <https://github.com/remarkjs/react-markdown> |
| `react-router-dom` | ^7.15.1 | MIT | <https://github.com/remix-run/react-router> |
| `rehype-autolink-headings` | 7.1.0 | MIT | <https://github.com/rehypejs/rehype-autolink-headings> |
| `rehype-highlight` | ^7.0.2 | MIT | <https://github.com/rehypejs/rehype-highlight> |
| `rehype-slug` | 6.0.0 | MIT | <https://github.com/rehypejs/rehype-slug> |
| `remark-directive` | 4.0.0 | MIT | <https://github.com/remarkjs/remark-directive> |
| `remark-frontmatter` | 5.0.0 | MIT | <https://github.com/remarkjs/remark-frontmatter> |
| `remark-gfm` | 4.0.1 | MIT | <https://github.com/remarkjs/remark-gfm> |
| `unist-util-visit` | 5.1.0 | MIT | <https://github.com/syntax-tree/unist-util-visit> |

Bundled into `addons/docs-hub/assets/dist/docs-hub.js` via esbuild.

### `addons/document-editor/` — Tiptap editor + GrapesJS site creator

**License:** GPLv3 or later.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@grapesjs/react` | ^2.0.0 | MIT | <https://github.com/GrapesJS/react> |
| `@tiptap/extension-link` | 3.30.5 | MIT | <https://github.com/ueberdosis/tiptap> |
| `@tiptap/extension-placeholder` | 3.30.5 | MIT | <https://github.com/ueberdosis/tiptap> |
| `@tiptap/extension-table` | 3.30.5 | MIT | <https://github.com/ueberdosis/tiptap> |
| `@tiptap/extension-table-cell` | 3.30.5 | MIT | <https://github.com/ueberdosis/tiptap> |
| `@tiptap/extension-table-header` | 3.30.5 | MIT | <https://github.com/ueberdosis/tiptap> |
| `@tiptap/extension-table-row` | 3.30.5 | MIT | <https://github.com/ueberdosis/tiptap> |
| `@tiptap/pm` | 3.30.5 | MIT | <https://github.com/ueberdosis/tiptap> |
| `@tiptap/react` | 3.30.5 | MIT | <https://github.com/ueberdosis/tiptap> |
| `@tiptap/starter-kit` | 3.30.5 | MIT | <https://github.com/ueberdosis/tiptap> |
| `grapesjs` | ^0.22.16 | BSD-3-Clause | <https://github.com/GrapesJS/grapesjs> |
| `react` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-dom` | 19.1.0 | MIT | <https://github.com/facebook/react> |

Build-time-only dev dependencies: `esbuild` (MIT), `typescript` (Apache-2.0),
`@types/react` / `@types/react-dom` (MIT). Full notice:
[`addons/document-editor/THIRD_PARTY_NOTICES.md`](addons/document-editor/THIRD_PARTY_NOTICES.md).

### `addons/fleet-operator/` — Hermes fleet operator credentials

**License:** GPL-3.0-or-later. PHP-only addon that issues scoped operator
credentials and generates Hermes config; **no third-party runtime code ships
in this addon.**

### `addons/librechat/` — LibreChat integration

**License:** GPLv3 or later.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `react` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-dom` | 19.1.0 | MIT | <https://github.com/facebook/react> |

Full notice and license text: [`addons/librechat/THIRD_PARTY_NOTICES.md`](addons/librechat/THIRD_PARTY_NOTICES.md).

### `addons/mcp-gateway/` — public fleet-scoped MCP gateway

**License:** GPL-3.0-or-later.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `cors` | ^2.8.5 | MIT | <https://github.com/expressjs/cors> |
| `express` | ^4.21.0 | MIT | <https://github.com/expressjs/express> |
| `express-rate-limit` | ^7.5.0 | MIT | <https://github.com/express-rate-limit/express-rate-limit> |
| `helmet` | ^8.0.0 | MIT | <https://github.com/helmetjs/helmet> |

Full notice and license text: [`addons/mcp-gateway/THIRD_PARTY_NOTICES.md`](addons/mcp-gateway/THIRD_PARTY_NOTICES.md).

### `addons/mcp-wordpress-gateway/` — auth-gated mcp-wordpress gateway

**License:** GPL-3.0-or-later.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@modelcontextprotocol/sdk` | 1.32.0 | MIT | <https://github.com/modelcontextprotocol/typescript-sdk> |
| `express` | 4.22.3 | MIT | <https://github.com/expressjs/express> |
| `mcp-wordpress` | 3.3.36 | MIT | <https://github.com/docdyhr/mcp-wordpress> |

Full notice and license text: [`addons/mcp-wordpress-gateway/THIRD_PARTY_NOTICES.md`](addons/mcp-wordpress-gateway/THIRD_PARTY_NOTICES.md).

### `addons/media-studio/` — Tier D media production SPA addon

**License:** GPLv3 or later.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `hls.js` | 1.7.5 | Apache-2.0 | <https://github.com/video-dev/hls.js> |
| `konva` | 9.3.22 | MIT | <https://github.com/konvajs/konva> |
| `react` | 18.3.1 | MIT | <https://github.com/facebook/react> |
| `react-dom` | 18.3.1 | MIT | <https://github.com/facebook/react> |
| `react-image-crop` | 11.0.10 | ISC | <https://github.com/DominicTobias/react-image-crop> |
| `react-konva` | 18.2.16 | MIT | <https://github.com/konvajs/react-konva> |
| `wavesurfer.js` | 7.12.6 | BSD-3-Clause | <https://github.com/wavesurfer-js/wavesurfer.js> |

Build-time-only dev dependencies: `esbuild` (MIT), `typescript` (Apache-2.0),
`@types/react` / `@types/react-dom` (MIT). Full notice:
[`addons/media-studio/THIRD_PARTY_NOTICES.txt`](addons/media-studio/THIRD_PARTY_NOTICES.txt).

### `addons/nvoos-design-system/` — brand-ops design system

**License:** GPLv3 or later. Publishes `--nds-*` CSS custom properties and
WCAG contrast checks. **No third-party runtime code ships in this addon.**

### `addons/nvoos-mcp-tool-pack/` — first-party MCP tool pack

**License:** MIT. **No third-party runtime code ships in this addon.**

### `addons/nvoos-wifi/` — Wi-Fi sensing / CAPPORT addon

**License:** GPL-3.0-or-later. No Composer or npm runtime dependencies. The
addon's own [`THIRD_PARTY_NOTICES.md`](addons/nvoos-wifi/THIRD_PARTY_NOTICES.md)
records the adopted patterns (no code copied) and the standards it references.

### `addons/page-agent/` — page control copilot

**License:** GPL-3.0-or-later.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `page-agent` | ^1.11.0 | MIT | <https://github.com/alibaba/page-agent> |

Full notice and license text: [`addons/page-agent/THIRD_PARTY_NOTICES.md`](addons/page-agent/THIRD_PARTY_NOTICES.md).

### `addons/toolkit-shell/` — manifest-driven React SPA shell for Pro toolkits

**License:** GPLv3 or later.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@dnd-kit/core` | ^6.3.1 | MIT | <https://github.com/clauderic/dnd-kit> |
| `@dnd-kit/sortable` | ^10.0.0 | MIT | <https://github.com/clauderic/dnd-kit> |
| `@dnd-kit/utilities` | ^3.2.2 | MIT | <https://github.com/clauderic/dnd-kit> |
| `@hookform/resolvers` | ^3.9.1 | MIT | <https://github.com/react-hook-form/resolvers> |
| `@radix-ui/react-checkbox` | ^1.1.4 | MIT | <https://github.com/radix-ui/primitives> |
| `@radix-ui/react-dialog` | ^1.1.6 | MIT | <https://github.com/radix-ui/primitives> |
| `@radix-ui/react-dropdown-menu` | ^2.1.6 | MIT | <https://github.com/radix-ui/primitives> |
| `@radix-ui/react-select` | ^2.1.6 | MIT | <https://github.com/radix-ui/primitives> |
| `@radix-ui/react-tabs` | ^1.1.3 | MIT | <https://github.com/radix-ui/primitives> |
| `@tanstack/react-table` | ^8.21.0 | MIT | <https://github.com/TanStack/table> |
| `class-variance-authority` | ^0.7.1 | Apache-2.0 | <https://github.com/joe-bell/cva> |
| `clsx` | ^2.1.1 | MIT | <https://github.com/lukeed/clsx> |
| `react` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-dom` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-hook-form` | ^7.54.2 | MIT | <https://github.com/react-hook-form/react-hook-form> |
| `sonner` | ^2.0.1 | MIT | <https://github.com/emilkowalski/sonner> |
| `zod` | ^3.25.76 | MIT | <https://github.com/colinhacks/zod> |

Build-time-only dev dependencies: `esbuild` (MIT), `typescript` (Apache-2.0),
`@types/react` / `@types/react-dom` (MIT). Full notice:
[`addons/toolkit-shell/THIRD_PARTY_NOTICES.md`](addons/toolkit-shell/THIRD_PARTY_NOTICES.md).

### `plugins/nvoos-content-graph/` — Content Graph plugin

**License:** GPL-3.0-or-later.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `cytoscape` | ^3.28.1 | MIT | <https://github.com/cytoscape/cytoscape.js> |
| `cytoscape-fcose` | ^2.2.0 | MIT | <https://github.com/iVis-at-Bilkent/cytoscape.js-fcose> |

Vendored under `plugins/nvoos-content-graph/assets/vendor/`: `cytoscape`
(MIT), `cytoscape-fcose` (MIT), `cose-base` (MIT), and `layout-base` (MIT).

### `plugins/nvoos-content-graph-ai/` — Content Graph AI

**License:** Proprietary. Ships a vendored Konva 9.3.16 bundle at
`plugins/nvoos-content-graph-ai/assets/js/vendor/konva/konva-9.3.16.min.js`
(MIT, © Konva contributors).

### `plugins/nvoos-content-graph-ai-platform/` — Content Graph AI Platform

**License:** Proprietary. Ships a 74-skill bundle; per-skill attribution lives
in
[`plugins/nvoos-content-graph-ai-platform/data/bundled-skills/THIRD_PARTY_NOTICES.md`](plugins/nvoos-content-graph-ai-platform/data/bundled-skills/THIRD_PARTY_NOTICES.md).

### `plugins/nvoos-content-graph-pro/` — Content Graph Pro

**License:** Proprietary. Ships a vendored `ics` bundle at
`plugins/nvoos-content-graph-pro/assets/vendor/ics/index.js` (ISC, 3.12.0,
© Adam Gibbons).

### `plugins/nvoos-forge-bridge/` — Forge Bridge

**License:** GPL-3.0-or-later. **No third-party runtime code ships in this
plugin.**

---

## Tier 4 — Proprietary Addons, Plugins & Services

These products are optional, separately distributed, and **not** covered by the
GPL base plugin. Third-party packages retain their own licenses.

### `addons/pro/` — Pro addon

The Pro addon's PHP, JS, vendored, SPA, and node-service dependencies are
listed in **Tier 2** above. License: Proprietary — © NV Digital Solutions.

### `addons/cloud-worker/` — NV oOS Cloud SaaS backend (Cloudflare Worker)

**License:** Proprietary / UNLICENSED. Not a WordPress plugin; deployed
independently to `nvoos.cloud`.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `hono` | ^4.13.26 | MIT | <https://github.com/honojs/hono> |
| `stripe` | ^17.4.0 | MIT | <https://github.com/stripe/stripe-node> |

External services consumed at runtime: [Cloudflare AI
Gateway](https://developers.cloudflare.com/ai-gateway/), [OpenRouter](https://openrouter.ai/),
and [Stripe](https://stripe.com/).

### `addons/canvas/` — native canvas binary addon

**License:** Proprietary. Ships pre-compiled native `canvas.node` binaries for
Linux x64 / ARM64.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `canvas` (optional) | 2.11.2 | MIT | <https://github.com/Automattic/node-canvas> |

### `addons/cornerstone3d/` — medical imaging viewer

**License:** Proprietary. Pre-built ESM bundles redistributed with attribution
intact in their headers.

| Package | Version | License | Upstream |
|---------|---------|---------|----------|
| `@cornerstonejs/core` | 1.86.1 | MIT | <https://github.com/cornerstonejs/cornerstone3D> |
| `@cornerstonejs/tools` | 1.86.1 | MIT | <https://github.com/cornerstonejs/cornerstone3D> |
| `@cornerstonejs/dicom-image-loader` | 1.86.0 | MIT | <https://github.com/cornerstonejs/cornerstone3D> |
| `dicom-parser` | 1.8.21 | MIT | <https://github.com/cornerstonejs/dicomParser> |
| `xmlbuilder2` | 3.0.2 | MIT | <https://github.com/oozcitak/xmlbuilder2> |

### `addons/embedded/` — embedded AI runtime

**License:** Proprietary — © NV Digital Solutions. No external bundled JS
libraries. WebLLM (Apache-2.0) is loaded from a CDN at runtime; llama.cpp
(MIT) is invoked as an external system binary.

### `addons/fantasy-football/` — fantasy football toolkit

**License:** Proprietary. PHP-only addon; no bundled third-party JavaScript.
ESPN and Yahoo Fantasy APIs are accessed at runtime over HTTPS.

### `addons/graphify/` — knowledge-graph viewer

**License:** Proprietary. Vendored under `addons/graphify/assets/vendor/`,
each with its own `LICENSE` file.

| Package | License | Upstream |
|---------|---------|----------|
| `cytoscape` | MIT — © 2016–2023 The Cytoscape Consortium | <https://github.com/cytoscape/cytoscape.js> |
| `cytoscape-fcose` | MIT | <https://github.com/iVis-at-Bilkent/cytoscape.js-fcose> |
| `cose-base` | MIT | <https://github.com/iVis-at-Bilkent/cose-base> |
| `layout-base` | MIT | <https://github.com/iVis-at-Bilkent/layout-base> |

### `addons/media-worker/` — Docker media processing sidecar (v3.7.0)

**License:** Proprietary / UNLICENSED. Node.js/Express service that offloads
heavy media work from WordPress. Runtime packages:

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@google/generative-ai` | ^0.21.0 | Apache-2.0 | <https://github.com/google-gemini/generative-ai-js> |
| `@mozilla/readability` | ^0.6.0 | Apache-2.0 | <https://github.com/mozilla/readability> |
| `@neplex/vectorizer` | ^0.0.5 | MIT | <https://github.com/neplextech/vectorizer> |
| `@turf/turf` | ^7.0.0 | MIT | <https://github.com/Turfjs/turf> |
| `axios` | ^1.21.0 | MIT | <https://github.com/axios/axios> |
| `canvas` (optional) | ^3.2.3 | MIT | <https://github.com/Automattic/node-canvas> |
| `chart.js` | ^4.4.0 | MIT | <https://github.com/chartjs/Chart.js> |
| `chartjs-node-canvas` (optional) | ^5.0.0 | MIT | <https://github.com/SeanSobey/ChartjsNodeCanvas> |
| `cheerio` | ^1.0.0 | MIT | <https://github.com/cheeriojs/cheerio> |
| `cors` | ^2.8.5 | MIT | <https://github.com/expressjs/cors> |
| `csv-parse` | ^7.0.2 | MIT | <https://github.com/adaltas/node-csv> |
| `csv-stringify` | ^6.5.2 | MIT | <https://github.com/adaltas/node-csv> |
| `currency.js` | ^2.0.4 | MIT | <https://github.com/scurker/currency.js> |
| `docx` | ^9.5.1 | MIT | <https://github.com/dolanmiu/docx> |
| `dotenv` | ^16.4.0 | BSD-2-Clause | <https://github.com/motdotla/dotenv> |
| `exceljs` | ^4.4.0 | MIT | <https://github.com/exceljs/exceljs> |
| `express` | ^4.21.0 | MIT | <https://github.com/expressjs/express> |
| `express-rate-limit` | ^7.5.0 | MIT | <https://github.com/express-rate-limit/express-rate-limit> |
| `fast-csv` | ^5.0.0 | MIT | <https://github.com/C2FO/fast-csv> |
| `fluent-ffmpeg` | ^2.1.3 | MIT | <https://github.com/fluent-ffmpeg/node-fluent-ffmpeg> |
| `franc` | ^6.1.0 | MIT | <https://github.com/wooorm/franc> |
| `gif-encoder` | ^0.7.2 | MIT | <https://github.com/twolfson/gif-encoder> |
| `google-translate-api-x` | ^10.7.0 | MIT | <https://github.com/AidanWelch/google-translate-api> |
| `helmet` | ^8.0.0 | MIT | <https://github.com/helmetjs/helmet> |
| `ics` | ^3.7.0 | ISC | <https://github.com/adamgibbons/ics> |
| `ioredis` | ^5.4.0 | MIT | <https://github.com/redis/ioredis> |
| `iso-639-1` | ^3.1.0 | MIT | <https://github.com/meikidd/iso-639-1> |
| `jsdom` | ^26.1.0 | MIT | <https://github.com/jsdom/jsdom> |
| `katex` | ^0.18.2 | MIT | <https://github.com/KaTeX/KaTeX> |
| `libphonenumber-js` | ^1.11.21 | MIT | <https://gitlab.com/catamphetamine/libphonenumber-js> |
| `mailparser` | ^3.9.9 | MIT | <https://github.com/nodemailer/mailparser> |
| `marked` | ^9.1.6 | MIT | <https://github.com/markedjs/marked> |
| `mathjs` | ^15.2.0 | Apache-2.0 | <https://github.com/josdejong/mathjs> |
| `mjml` | ^5.0.0 | MIT | <https://github.com/mjmlio/mjml> |
| `multer` | ^2.5.0 | MIT | <https://github.com/expressjs/multer> |
| `nerdamer` | ^2.1.0 | MIT | <https://github.com/jiggzson/nerdamer> |
| `nodemailer` | ^10.1.4 | MIT-0 | <https://github.com/nodemailer/nodemailer> |
| `openai` | ^4.52.0 | Apache-2.0 | <https://github.com/openai/openai-node> |
| `pdf-lib` | ^1.17.1 | MIT | <https://github.com/Hopding/pdf-lib> |
| `pdf-parse` | ^1.1.4 | MIT | <https://github.com/mehmet-kozan/pdf-parse> |
| `pdfjs-dist` | ^4.9.155 | Apache-2.0 | <https://github.com/mozilla/pdf.js> |
| `pdfkit` | ^0.17.2 | MIT | <https://github.com/foliojs/pdfkit> |
| `prettier` | ^3.8.3 | MIT | <https://github.com/prettier/prettier> |
| `puppeteer` | ^25.7.0 | Apache-2.0 | <https://github.com/puppeteer/puppeteer> |
| `qrcode` | ^1.5.4 | MIT | <https://github.com/soldair/node-qrcode> |
| `rate-limit-redis` (optional) | ^4.2.0 | MIT | <https://github.com/express-rate-limit/rate-limit-redis> |
| `regression` | ^2.0.1 | MIT | <https://github.com/Tom-Alexander/regression-js> |
| `sharp` | ^0.35.5 | Apache-2.0 | <https://github.com/lovell/sharp> |
| `subtitle` | ^3.0.0 | MIT | <https://github.com/gsantiago/subtitle.js> |
| `tesseract.js` | ^5.1.1 | Apache-2.0 | <https://github.com/naptha/tesseract.js> |
| `turndown` | ^7.2.0 | MIT | <https://github.com/mixmark-io/turndown> |
| `validator` | ^13.15.35 | MIT | <https://github.com/validatorjs/validator.js> |

Deployment: Docker image (`addons/media-worker/Dockerfile`). Mirrored one-way
to `nvdigitalsolutions/mcp-ai-wpoos-media-worker` via `sync-media-worker.yml`.

### `addons/saas-controller/` — NV oOS Cloud SaaS Controller

**License:** Proprietary — © 2026 NV Digital Solutions. Operator-side
WordPress plugin that provisions, plan/applies, drift-detects, and audits the
`addons/cloud-worker/` runtime.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@tanstack/react-query` | ^5.62.0 | MIT | <https://github.com/TanStack/query> |
| `clsx` | ^2.1.1 | MIT | <https://github.com/lukeed/clsx> |
| `date-fns` | ^4.1.0 | MIT | <https://github.com/date-fns/date-fns> |
| `diff` | ^9.0.0 | BSD-3-Clause | <https://github.com/kpdecker/jsdiff> |
| `hono` | ^4.13.26 | MIT | <https://github.com/honojs/hono> |
| `stripe` | ^17.4.0 | MIT | <https://github.com/stripe/stripe-node> |
| `zod` | ^3.24.1 | MIT | <https://github.com/colinhacks/zod> |

WordPress core externals (`@wordpress/element`, `@wordpress/components`,
`@wordpress/api-fetch`, `@wordpress/i18n`, `@wordpress/data`,
`@wordpress/icons`, `@wordpress/url`) are auto-externalized by
`@wordpress/scripts` and are not bundled. Full notice:
[`addons/saas-controller/THIRD_PARTY_NOTICES.md`](addons/saas-controller/THIRD_PARTY_NOTICES.md).

### `addons/checkout-api/` — vendor checkout service

**License:** Proprietary. PHP service that creates Stripe Checkout sessions,
verifies purchases, issues licenses, and serves signed ZIP downloads. It talks
to the Stripe REST API over HTTPS; **no Stripe SDK is bundled**. Stripe's
services are governed by Stripe's terms. See
[`addons/checkout-api/THIRD_PARTY_NOTICES.md`](addons/checkout-api/THIRD_PARTY_NOTICES.md).

### `addons/nvoos-astro-bridge/` — WordPress → Astro commerce bridge

**License:** Proprietary.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@tanstack/react-query` | ^5.0.0 | MIT | <https://github.com/TanStack/query> |
| `zod` | ^4.6.6 | MIT | <https://github.com/colinhacks/zod> |

Full notice:
[`addons/nvoos-astro-bridge/THIRD_PARTY_NOTICES.md`](addons/nvoos-astro-bridge/THIRD_PARTY_NOTICES.md).

### `addons/schedule-anything-platform/` — Schedule Anything SaaS companion

**License:** Proprietary — © NV Digital Solutions. PHP-only WordPress companion
plugin for tenant provisioning, cross-tenant security, toolkit management, and
usage tracking. **No third-party runtime code ships in this addon.** See
[`addons/schedule-anything-platform/THIRD_PARTY_NOTICES.md`](addons/schedule-anything-platform/THIRD_PARTY_NOTICES.md).

### `addons/schedule-anything-spa/` — Schedule Anything SPA

**License:** Proprietary / UNLICENSED. Bundles the following runtime
dependencies (all MIT/Apache-2.0 except where noted):

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@hookform/resolvers` | ^3.9.1 | MIT | <https://github.com/react-hook-form/resolvers> |
| `@radix-ui/react-dialog` | ^1.1.6 | MIT | <https://github.com/radix-ui/primitives> |
| `@radix-ui/react-dropdown-menu` | ^2.1.6 | MIT | <https://github.com/radix-ui/primitives> |
| `@radix-ui/react-label` | ^2.1.2 | MIT | <https://github.com/radix-ui/primitives> |
| `@radix-ui/react-popover` | ^1.1.6 | MIT | <https://github.com/radix-ui/primitives> |
| `@radix-ui/react-select` | ^2.1.6 | MIT | <https://github.com/radix-ui/primitives> |
| `@radix-ui/react-slot` | ^1.1.2 | MIT | <https://github.com/radix-ui/primitives> |
| `@radix-ui/react-tabs` | ^1.1.3 | MIT | <https://github.com/radix-ui/primitives> |
| `@radix-ui/react-tooltip` | ^1.1.8 | MIT | <https://github.com/radix-ui/primitives> |
| `@tanstack/react-query` | ^5.62.0 | MIT | <https://github.com/TanStack/query> |
| `@wordpress/api-fetch` | ^7.16.0 | GPL-2.0-or-later | <https://github.com/WordPress/gutenberg> |
| `@wordpress/i18n` | ^6.30.0 | GPL-2.0-or-later | <https://github.com/WordPress/gutenberg> |
| `@xyflow/react` | ^12.3.5 | MIT | <https://github.com/xyflow/xyflow> |
| `class-variance-authority` | ^0.7.1 | Apache-2.0 | <https://github.com/joe-bell/cva> |
| `clsx` | ^2.1.1 | MIT | <https://github.com/lukeed/clsx> |
| `date-fns` | ^4.1.0 | MIT | <https://github.com/date-fns/date-fns> |
| `react` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-dom` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-hook-form` | ^7.54.2 | MIT | <https://github.com/react-hook-form/react-hook-form> |
| `react-router-dom` | ^7.18.3 | MIT | <https://github.com/remix-run/react-router> |
| `recharts` | ^2.13.3 | MIT | <https://github.com/recharts/recharts> |
| `sonner` | ^2.0.1 | MIT | <https://github.com/emilkowalski/sonner> |
| `tailwind-merge` | ^3.3.0 | MIT | <https://github.com/dcastil/tailwind-merge> |
| `zod` | ^3.25.76 | MIT | <https://github.com/colinhacks/zod> |

Full notice:
[`addons/schedule-anything-spa/THIRD_PARTY_NOTICES.md`](addons/schedule-anything-spa/THIRD_PARTY_NOTICES.md).

### `addons/tenant-router/` — Schedule Anything tenant router

**License:** Proprietary / UNLICENSED. Cloudflare Worker that maps subdomains
to WordPress Multisite tenants.

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `hono` | ^4.13.26 | MIT | <https://github.com/honojs/hono> |

Full notice and license text: [`addons/tenant-router/THIRD_PARTY_NOTICES.md`](addons/tenant-router/THIRD_PARTY_NOTICES.md).

### `lib/laravel-adapter/` — Laravel runtime adapter

**License:** Proprietary. Framework adapter for the `nvoos/core` contracts.

| Package | Version (required) | License | Upstream |
|---------|--------------------|---------|----------|
| `craftcms/cms` | ^4.0 \|\| ^5.0 | MIT | <https://github.com/craftcms/cms> |
| `illuminate/auth` | ^12.41.1 \|\| ^13.0 | MIT | <https://github.com/laravel/framework> |
| `illuminate/cache` | ^12.41.1 \|\| ^13.0 | MIT | <https://github.com/laravel/framework> |
| `illuminate/config` | ^12.41.1 \|\| ^13.0 | MIT | <https://github.com/laravel/framework> |
| `illuminate/console` | ^12.41.1 \|\| ^13.0 | MIT | <https://github.com/laravel/framework> |
| `illuminate/contracts` | ^12.41.1 \|\| ^13.0 | MIT | <https://github.com/laravel/framework> |
| `illuminate/database` | ^12.41.1 \|\| ^13.0 | MIT | <https://github.com/laravel/framework> |
| `illuminate/events` | ^12.41.1 \|\| ^13.0 | MIT | <https://github.com/laravel/framework> |
| `illuminate/filesystem` | ^12.41.1 \|\| ^13.0 | MIT | <https://github.com/laravel/framework> |
| `illuminate/http` | ^12.41.1 \|\| ^13.0 | MIT | <https://github.com/laravel/framework> |
| `illuminate/mail` | ^12.41.1 \|\| ^13.0 | MIT | <https://github.com/laravel/framework> |
| `illuminate/queue` | ^12.41.1 \|\| ^13.0 | MIT | <https://github.com/laravel/framework> |
| `illuminate/support` | ^12.41.1 \|\| ^13.0 | MIT | <https://github.com/laravel/framework> |

`craftcms/cms` is required by `lib/craft-adapter/` (MIT).

### Laravel runtime (`docker/laravel/app-skeleton/`)

**License:** Commercial. The generated Laravel admin app is locked by a
122-package Composer tree. Headline frameworks:

| Package | Version | License | Upstream |
|---------|---------|---------|----------|
| `laravel/framework` | ^12.0 | MIT | <https://github.com/laravel/framework> |
| `filament/filament` | ^5.11 | MIT | <https://github.com/filamentphp/filament> |
| `laravel/mcp` | ^1.2 | MIT | <https://github.com/laravel/mcp> |
| `laravel/octane` | ^2.24 | MIT | <https://github.com/laravel/octane> |
| `laravel/sanctum` | ^4.0 | MIT | <https://github.com/laravel/sanctum> |
| `laravel/tinker` | ^2.10.1 | MIT | <https://github.com/laravel/tinker> |

**Authoritative inventory:** `docker/laravel/app-skeleton/composer.lock`
(122 packages). Development-only packages (`fakerphp/faker`, `laravel/pail`,
`laravel/pint`, `laravel/sail`, `mockery/mockery`, `nunomaduro/collision`,
`phpunit/phpunit`) are excluded from the shipped artifact.

---

## Tier 5 — Standalone Apps & Bridges

Index-level entries. The linked `NOTICE.md` / lockfile is authoritative for
transitive dependencies.

### `examples/nvoos-astro-forge/` — WordPress → Astro generator (MIT)

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@clack/prompts` | ^1.8.1 | MIT | <https://github.com/bombshell-dev/clack> |
| `@modelcontextprotocol/node` | ^2.1.2 | Apache-2.0 | <https://github.com/modelcontextprotocol/typescript-sdk> |
| `@modelcontextprotocol/server` | ^2.4.0 | Apache-2.0 | <https://github.com/modelcontextprotocol/typescript-sdk> |
| `commander` | ^15.0.0 | MIT | <https://github.com/tj/commander.js> |
| `css-tree` | ^3.2.1 | MIT | <https://github.com/csstree/csstree> |
| `fflate` | ^0.8.3 | MIT | <https://github.com/101arrowz/fflate> |
| `htmlparser2` | ^12.0.0 | MIT | <https://github.com/fb55/htmlparser2> |
| `limax` | ^4.2.3 | Apache-2.0 | <https://github.com/lovell/limax> |
| `octokit` | ^5.0.5 | MIT | <https://github.com/octokit/octokit.js> |
| `sanitize-html` | ^2.18.2 | MIT | <https://github.com/apostrophecms/sanitize-html> |
| `sitemap` | ^10.0.0 | MIT | <https://github.com/ekalinin/sitemap.js> |
| `undici` | ^6.29.1 | MIT | <https://github.com/nodejs/undici> |
| `zod` | ^4.6.7 | MIT | <https://github.com/colinhacks/zod> |

Generated `*-frontend/` scaffolds are development fixtures and are excluded
from the CREDITS scope; their template dependency set is documented here once.

### `examples/nvoos-astro-velocity/` — headless Astro storefront (MIT)

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@astrojs/node` | ^11.1.12 | MIT | <https://github.com/withastro/astro> |
| `@astrojs/react` | ^7.1.2 | MIT | <https://github.com/withastro/astro> |
| `@fontsource/inter` | ^5.3.0 | OFL-1.1 | <https://github.com/fontsource/font-files> |
| `@modelcontextprotocol/node` | ^2.0.0 | Apache-2.0 | <https://github.com/modelcontextprotocol/typescript-sdk> |
| `@modelcontextprotocol/server` | ^2.0.0 | Apache-2.0 | <https://github.com/modelcontextprotocol/typescript-sdk> |
| `@nanostores/react` | ^2.0.1 | MIT | <https://github.com/nanostores/react> |
| `@portabletext/astro` | ^0.2.0 | ISC | <https://github.com/portabletext/astro-portabletext> |
| `@react-pdf/renderer` | ^4.9.2 | MIT | <https://github.com/diegomura/react-pdf> |
| `@resvg/resvg-js` | ^2.6.2 | MPL-2.0 | <https://github.com/yisibl/resvg-js> |
| `@stripe/react-stripe-js` | ^7.0.1 | MIT | <https://github.com/stripe/react-stripe-js> |
| `@stripe/stripe-js` | ^10.2.1 | MIT | <https://github.com/stripe/stripe-js> |
| `@zag-js/combobox` | ^1.47.0 | MIT | <https://github.com/chakra-ui/zag> |
| `@zag-js/dialog` | ^1.47.0 | MIT | <https://github.com/chakra-ui/zag> |
| `@zag-js/react` | ^1.47.0 | MIT | <https://github.com/chakra-ui/zag> |
| `astro` | ^7.4.7 | MIT | <https://github.com/withastro/astro> |
| `docx` | ^9.16.2 | MIT | <https://github.com/dolanmiu/docx> |
| `limax` | ^4.2.3 | Apache-2.0 | <https://github.com/lovell/limax> |
| `mermaid` | ^12.4.1 | MIT | <https://github.com/mermaid-js/mermaid> |
| `nanostores` | ^1.5.5 | MIT | <https://github.com/nanostores/nanostores> |
| `playwright-core` | ^1.65.2 | Apache-2.0 | <https://github.com/microsoft/playwright> |
| `react` | ^19.3.1 | MIT | <https://github.com/facebook/react> |
| `react-dom` | ^19.3.1 | MIT | <https://github.com/facebook/react> |
| `sanitize-html` | ^2.18.2 | MIT | <https://github.com/apostrophecms/sanitize-html> |
| `satori` | ^0.63.2 | MPL-2.0 | <https://github.com/vercel/satori> |
| `schema-dts` | ^2.1.0 | Apache-2.0 | <https://github.com/google/schema-dts> |
| `zod` | ^4.0.0 | MIT | <https://github.com/colinhacks/zod> |

### `examples/nvoos-complete-velocity/` — Complete Console (UNLICENSED host)

Bundles the Pro SPA v2 sources (GPLv3) and their runtime dependencies:

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@ai-sdk/react` | 1.2.12 | Apache-2.0 | <https://github.com/vercel/ai> |
| `@xyflow/react` | ^12.12.0 | MIT | <https://github.com/xyflow/xyflow> |
| `cytoscape` | ^3.33.1 | MIT | <https://github.com/cytoscape/cytoscape.js> |
| `cytoscape-fcose` | ^2.2.0 | MIT | <https://github.com/iVis-at-Bilkent/cytoscape.js-fcose> |
| `dompurify` | ^3.5.1 | MPL-2.0 OR Apache-2.0 | <https://github.com/cure53/DOMPurify> |
| `jquery` | ^3.7.1 | MIT | <https://github.com/jquery/jquery> |
| `marked` | ^9.1.6 | MIT | <https://github.com/markedjs/marked> |
| `react` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-dom` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-router-dom` | ^7.18.3 | MIT | <https://github.com/remix-run/react-router> |
| `zustand` | ^5.0.0 | MIT | <https://github.com/pmndrs/zustand> |

Full notice:
[`examples/nvoos-complete-velocity/THIRD_PARTY_NOTICES.md`](examples/nvoos-complete-velocity/THIRD_PARTY_NOTICES.md).

### `examples/nvoos-dictate/` — NV oOS Cognition desktop app (proprietary)

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@tauri-apps/api` | ^2 | Apache-2.0 OR MIT | <https://github.com/tauri-apps/tauri> |
| `@tauri-apps/plugin-opener` | ^2 | MIT OR Apache-2.0 | <https://github.com/tauri-apps/plugins-workspace> |
| `react` | ^18.3.1 | MIT | <https://github.com/facebook/react> |
| `react-dom` | ^18.3.1 | MIT | <https://github.com/facebook/react> |

The Tauri 2 desktop shell is locked by an **846-crate** Rust tree in
[`examples/nvoos-dictate/src-tauri/Cargo.lock`](examples/nvoos-dictate/src-tauri/Cargo.lock).
Per-crate and model-weight attribution is maintained in
[`examples/nvoos-dictate/NOTICE.md`](examples/nvoos-dictate/NOTICE.md).

### `examples/nvoos-frappe-bridge/` — ERPNext bridge (proprietary)

Frontend runtime:

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@rtcamp/frappe-ui-react` | 1.3.0 | MIT | <https://github.com/rtcamp/frappe-ui-react> |
| `react` | 19.2.4 | MIT | <https://github.com/facebook/react> |
| `react-dom` | 19.2.4 | MIT | <https://github.com/facebook/react> |

The bridge does not link ERPNext (GPL-3.0) or Frappe (MIT); it reaches them
through a separate MCP server. See
[`examples/nvoos-frappe-bridge/NOTICE.md`](examples/nvoos-frappe-bridge/NOTICE.md).

### `examples/nvoos-pro-spa-vite/` — standalone Pro SPA (UNLICENSED host)

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@ai-sdk/react` | 1.2.12 | Apache-2.0 | <https://github.com/vercel/ai> |
| `@xyflow/react` | ^12.12.0 | MIT | <https://github.com/xyflow/xyflow> |
| `cytoscape` | ^3.33.1 | MIT | <https://github.com/cytoscape/cytoscape.js> |
| `cytoscape-fcose` | ^2.2.0 | MIT | <https://github.com/iVis-at-Bilkent/cytoscape.js-fcose> |
| `dompurify` | ^3.5.1 | MPL-2.0 OR Apache-2.0 | <https://github.com/cure53/DOMPurify> |
| `jquery` | ^3.7.1 | MIT | <https://github.com/jquery/jquery> |
| `marked` | ^9.1.6 | MIT | <https://github.com/markedjs/marked> |
| `react` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-dom` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-router-dom` | ^7.18.3 | MIT | <https://github.com/remix-run/react-router> |
| `zustand` | ^5.0.0 | MIT | <https://github.com/pmndrs/zustand> |

### `examples/nvoos-service-exchange/` — Service Exchange (UNLICENSED)

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `react` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `react-dom` | 19.1.0 | MIT | <https://github.com/facebook/react> |
| `zustand` | ^5.0.0 | MIT | <https://github.com/pmndrs/zustand> |

### `examples/nvoos-vite-demo/` — npm-package sample app (UNLICENSED)

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@microsoft/fetch-event-source` | ^2.0.1 | MIT | <https://github.com/Azure/fetch-event-source> |
| `dompurify` | ^3.5.1 | MPL-2.0 OR Apache-2.0 | <https://github.com/cure53/DOMPurify> |
| `marked` | ^9.1.6 | MIT | <https://github.com/markedjs/marked> |

### `examples/qb-online-mcp/` — QuickBooks Online MCP (MIT)

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@modelcontextprotocol/node` | ^2.1.2 | Apache-2.0 | <https://github.com/modelcontextprotocol/typescript-sdk> |
| `@modelcontextprotocol/server` | ^2.4.0 | Apache-2.0 | <https://github.com/modelcontextprotocol/typescript-sdk> |
| `zod` | ^4.0.0 | MIT | <https://github.com/colinhacks/zod> |

### `examples/qb-desktop-mcp/` — QuickBooks Desktop MCP (MIT)

Python package `qbbridge-mcp`:

| Package | Version | License | Upstream |
|---------|---------|---------|----------|
| `mcp` | >=1.10,<2 | MIT | <https://github.com/modelcontextprotocol/python-sdk> |
| `pywin32` | — (Windows only) | PSF-2.0 | <https://github.com/mhammond/pywin32> |

### `examples/mailjet-mcp-http-bridge/` — Mailjet MCP bridge

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@mailjet/mailjet-mcp-server` | ^1.0.0 | MIT | <https://github.com/mailjet/mailjet-mcp-server> |
| `@modelcontextprotocol/sdk` | ^1.0.0 | MIT | <https://github.com/modelcontextprotocol/typescript-sdk> |

### Deploy-only apps

These directories contain deployment recipes and smoke harnesses rather than
a dependency tree. Their third-party notices are authoritative:

* `examples/funiq-bridge-velocity/` — a licensed Envato item referenced by
  name only; bytes live in a private mirror. See
  [`examples/funiq-bridge-velocity/THIRD_PARTY_NOTICES.md`](examples/funiq-bridge-velocity/THIRD_PARTY_NOTICES.md).
* `examples/nvoos-helpdesk-velocity/` — see
  [`examples/nvoos-helpdesk-velocity/THIRD_PARTY_NOTICES.md`](examples/nvoos-helpdesk-velocity/THIRD_PARTY_NOTICES.md).
* `examples/schedule-anything-velocity/` — deploy recipe for the Schedule
  Anything stack.

---

## Tier 6 — Development-Only / Not Distributed

* `examples/nvoos-astro-forge/*-frontend/` — generated Forge scaffold fixtures.
* `tests/qa/playwright/` — test-only tooling.
* `.agents/skills/` — coding-time agent skills for the Zed editor. These are
  repository tooling, not a plugin asset.
* `.bmad/agents/` — internal BMAD workflow definitions, not shipped code.

---

## First-Party Packages

### npm packages (`packages/`)

These packages are published separately under `@nvdigitalsolutions/` and are
bundled with the Pro addon's chat service layer. All are © NV Digital
Solutions and MIT-licensed unless noted.

| Package | Description | License |
|---------|-------------|---------|
| `@nvdigitalsolutions/nvoos-acp` | ACP v1 stdio adapter for driving a WordPress or Laravel assistant from Zed, JetBrains and other ACP clients | MIT |
| `@nvdigitalsolutions/nvoos-api` | Typed API client for NV oOS REST surfaces | MIT |
| `@nvdigitalsolutions/nvoos-attachments` | File attachment helpers: type detection, validation, normalisation | MIT |
| `@nvdigitalsolutions/nvoos-audio` | Audio recording and playback utilities | MIT |
| `@nvdigitalsolutions/nvoos-chat-bubble` | Floating chat bubble UI component | MIT |
| `@nvdigitalsolutions/nvoos-chat-memory` | Promise-based REST client for the AI chat memory bridge | MIT |
| `@nvdigitalsolutions/nvoos-chat-memory-ui` | UI components for the chat memory bridge | MIT |
| `@nvdigitalsolutions/nvoos-client-tools` | Browser-native AI tool registry (summarize, sentiment, translate, embed, image, audio) | MIT |
| `@nvdigitalsolutions/nvoos-clipboard` | Clipboard management | MIT |
| `@nvdigitalsolutions/nvoos-content-graph-client` | Typed REST client for the NV oOS Content Graph (`nvoos-content-graph/v1`) | MIT |
| `@nvdigitalsolutions/nvoos-cron-status` | SSE-first cron/job status monitor with REST polling fallback | MIT |
| `@nvdigitalsolutions/nvoos-design-import` | Design-import helpers | MIT |
| `@nvdigitalsolutions/nvoos-dom-batcher` | DOM batching utilities | MIT |
| `@nvdigitalsolutions/nvoos-events` | Event system helpers | MIT |
| `@nvdigitalsolutions/nvoos-graph-theme` | Content Graph rendering-decision engine — theme tokens, WCAG contrast math, icon resolution, Cytoscape stylesheet, layout presets | MIT |
| `@nvdigitalsolutions/nvoos-http-client` | Typed HTTP client with retry support | MIT |
| `@nvdigitalsolutions/nvoos-llm-worker` | SharedWorker wrapper for in-browser LLM inference | MIT |
| `@nvdigitalsolutions/nvoos-markdown` | Markdown rendering utilities | MIT |
| `@nvdigitalsolutions/nvoos-mcp-bridge` | Browser MCP bridge | MIT |
| `@nvdigitalsolutions/nvoos-mcp-client` | MCP Streamable HTTP client for the 2026-07-28 dialect | MIT |
| `@nvdigitalsolutions/nvoos-model-loader` | Browser-side model caching and loader for WebGPU/WebAssembly backends | MIT |
| `@nvdigitalsolutions/nvoos-offline-sync` | Offline sync primitives | MIT |
| `@nvdigitalsolutions/nvoos-slash-commands` | Slash command parsing + registration | MIT |
| `@nvdigitalsolutions/nvoos-sse-client` | Server-Sent Events client | MIT |
| `@nvdigitalsolutions/nvoos-storage` | Storage utilities (localStorage, IndexedDB wrappers) | MIT |
| `@nvdigitalsolutions/nvoos-tool-types` | Shared tool type definitions | MIT |
| `@nvdigitalsolutions/nvoos-transcription` | MediaRecorder-based audio recording + tool-call transcription pipeline | MIT |
| `@nvdigitalsolutions/nvoos-transformers-client` | Thin type-safe wrapper around `@huggingface/transformers` | MIT |
| `@nvdigitalsolutions/nvoos-types` | Shared TypeScript types | MIT |
| `@nvdigitalsolutions/nvoos-vad` | Voice activity detection | MIT |

**Peer dependencies** — provided by the consuming app, not bundled by the
package itself:

| Package | Peer range | License | Upstream |
|---------|------------|---------|----------|
| `@huggingface/transformers` | ^3.0.0 | Apache-2.0 | <https://github.com/huggingface/transformers.js> |
| `@microsoft/fetch-event-source` | ^2.0.0 | MIT | <https://github.com/Azure/fetch-event-source> |
| `dompurify` | ^3.0.0 | MPL-2.0 OR Apache-2.0 | <https://github.com/cure53/DOMPurify> |
| `ky` | ^1.0.0 | MIT | <https://github.com/sindresorhus/ky> |
| `marked` | ^9.0.0 | MIT | <https://github.com/markedjs/marked> |

### Python package

| Package | Version | Description | License |
|---------|---------|-------------|---------|
| `nvoos-mcp-client` | 0.1.0a1 | MCP Streamable HTTP client for the 2026-07-28 dialect; zero runtime dependencies | MIT |

Source: [`packages/nvoos-mcp-client-py/`](packages/nvoos-mcp-client-py/).

### PHP library packages (`lib/`)

| Package | License | External requirements | Source |
|---------|---------|-----------------------|--------|
| `nvoos/core` | MIT | PHP ^8.2 | [`lib/core/`](lib/core/) |
| `nvoos/forms-core` | MIT | PHP >= 7.4 | [`lib/forms-core/`](lib/forms-core/) |
| `nvoos/craft-adapter` | MIT | `craftcms/cms` ^4 \|\| ^5 | [`lib/craft-adapter/`](lib/craft-adapter/) |
| `nvoos/wordpress-adapter` | GPL-3.0-or-later | `nvoos/core` | [`lib/wordpress-adapter/`](lib/wordpress-adapter/) |
| `nvoos/laravel-adapter` | Proprietary | `illuminate/*` ^12.41.1 \|\| ^13.0 | [`lib/laravel-adapter/`](lib/laravel-adapter/) |

### Standalone core plugin

| Artifact | License | Notes |
|----------|---------|-------|
| `core/` (`mcp-ai-wpoos-core.php`) | GPL-3.0-or-later | Extracted core MCP framework plugin; no third-party runtime dependencies beyond the base Composer tree. |

---

## Bundled Agent Skills

NV oOS ships curated [agentskills.io](https://agentskills.io/specification)
skill packs. Per-skill attribution (upstream commit, original author,
license) is maintained in:

* **Base plugin skills (20):**
  [`includes/bundled-skills/THIRD_PARTY_NOTICES.md`](includes/bundled-skills/THIRD_PARTY_NOTICES.md)
* **Pro addon skills (41):**
  [`addons/pro/includes/bundled-skills/THIRD_PARTY_NOTICES.md`](addons/pro/includes/bundled-skills/THIRD_PARTY_NOTICES.md)
* **Content Graph AI Platform skills (74):**
  [`plugins/nvoos-content-graph-ai-platform/data/bundled-skills/THIRD_PARTY_NOTICES.md`](plugins/nvoos-content-graph-ai-platform/data/bundled-skills/THIRD_PARTY_NOTICES.md)

Primary upstream sources:

* [`anthropics/skills`](https://github.com/anthropics/skills) — © Anthropic, MIT-licensed.
* [`Lonsdale201/wp-agent-skills`](https://github.com/Lonsdale201/wp-agent-skills) — © Soczó Kristóf (Lonsdale201), MIT-licensed. The Pro pack adds Google Workspace, WooCommerce, JetEngine, JetFormBuilder, and WP Rocket skill families from the same pinned upstream.

Each individual `SKILL.md` carries `source:` and `license:` frontmatter that
points back to its upstream copy. `.agents/skills/` (coding-time skills) is
development tooling and is not distributed.

---

## Fonts & Model Weights

### Fonts

See **Tier 2 → Fonts** for the DejaVu (`dompdf`) and KaTeX font families.

### Runtime-downloaded model weights

These weights are **never bundled** in an installer. They are downloaded at
first use by the companion apps and carry their own licenses:

| Weight family | License | Used by | Upstream |
|---------------|---------|---------|----------|
| Parakeet | CC-BY-4.0 | `examples/nvoos-dictate` | <https://huggingface.co/nvidia/parakeet-tdt-0.6b-v3> |
| Whisper | MIT | `examples/nvoos-dictate` | <https://github.com/openai/whisper> |
| Moonshine | MIT | `examples/nvoos-dictate` | <https://github.com/usefulsensors/moonshine> |
| Silero VAD | MIT | `examples/nvoos-dictate` | <https://github.com/snakers4/silero-vad> |
| YOLO / Ultralytics | **AGPL-3.0** | `examples/nvoos-dictate` (object detector) | <https://github.com/ultralytics/ultralytics> |
| RapidOCR / PP-OCR | Apache-2.0 | `examples/nvoos-dictate` (screen OCR) | <https://github.com/RapidAI/RapidOCR> |
| IBM Granite Embedding | Apache-2.0 | `examples/nvoos-dictate` (memory layer) | <https://huggingface.co/ibm-granite> |
| BGE-small | MIT | `examples/nvoos-dictate` (reference embedder) | <https://huggingface.co/BAAI/bge-small-en-v1.5> |
| PDFium | BSD-3-Clause | `examples/nvoos-dictate` (document pipeline) | <https://pdfium.googlesource.com/pdfium/> |

The authoritative per-weight notice is
[`examples/nvoos-dictate/NOTICE.md`](examples/nvoos-dictate/NOTICE.md).

---

## Methodology & Inspiration (non-code)

These projects influenced the design of NV oOS's memory, workflow, and graph
subsystems. No code was copied — but the conceptual debt is real and worth
naming:

| Project | Influence | Upstream |
|---------|-----------|----------|
| **MemPalace** | Hierarchical scope (wing/room), verbatim-storage discipline; cited in source-file headers across the agent-memory subsystem | <https://github.com/MemPalace/mempalace> |
| **Letta / MemGPT** | Memory tier model, verbatim immutability flag, `expires_at` TTL anchor | <https://github.com/letta-ai/letta> |
| **Zep** | Bi-temporal memory validity, source provenance | <https://github.com/getzep/zep> |
| **mem0** | Importance scoring, verbatim discipline, source tracking | <https://github.com/mem0ai/mem0> |
| **Cognee** | Knowledge-graph-first memory retrieval | <https://github.com/topoteretes/cognee> |
| **BMAD Method** | Six-agent role split (Analyst / PM / Architect / SM / Dev / QA) inside `.bmad/agents/` | <https://github.com/bmadcode/BMAD-METHOD> |
| **GSD** | "Get Stuff Done" 30% rule for context-window discipline; 10-phase workflow gates | (community-curated; informal) |
| **ECC (affaan-m/ECC)** | Hook profiles (`ECC_HOOK_PROFILE`, `ECC_DISABLED_HOOKS`), session summaries, eval/verification loops, config security scanning (AgentShield), and instinct-style pattern extraction → workflow suggestions. Cited in `@credit` tags on `CascadeRouter` (lib/core), `WP_MCP_AI_Hook_Profiles`, `WP_MCP_AI_Session_Distiller`, `run_assistant_eval`, `scan_assistant_security`, and the Pro `WP_MCP_AI_Workflow_Suggestion_Miner`. See [Proposal 056](docs/project/proposals/056-ecc-inspired-harness-enhancements.md) | <https://github.com/affaan-m/ECC> |

See [`docs/features/memory/AGENT-MEMORY-COMPLETE-GUIDE.md`](docs/features/memory/AGENT-MEMORY-COMPLETE-GUIDE.md)
and [`AGENTS.md`](AGENTS.md) for fuller context.

---

## Ported Tool Surfaces (code-derived)

The following tool implementations in `includes/tools/` were ported from, or
modelled on, upstream open-source MCP servers. Each ported file carries
`@link` and `@credit` tags in its file-level PHPDoc; this table is the
repo-wide index.

| Upstream project | License | Ported into | Tools |
|------------------|---------|-------------|-------|
| **mcp-wordpress** by Aionda GmbH / docdyhr | MIT | `includes/tools/` (Base) | 30 tools: comment CRUD (`list_comments`, `get_comment`, `create_comment`, `update_comment`, `delete_comment`), user CRUD (`list_users`, `create_user`, `update_user`, `delete_user`), content/media/terms (`get_post_revisions`, `get_term`, `delete_term`, `get_media`, `upload_media`, `update_media`, `delete_media`), site settings & application passwords (`get_site_settings`, `update_site_settings`, `list_application_passwords`, `create_application_password`, `delete_application_password`), SEO toolkit (`seo_analyze_content`, `seo_generate_schema`, `seo_validate_schema`, `seo_bulk_update_metadata`, `seo_site_audit`, `seo_test_integration`, `seo_get_live_data`, `seo_track_serp`, `seo_keyword_research`) — <https://github.com/docdyhr/mcp-wordpress> |

Behaviour parity notes and the full gap matrix against the upstream 71-tool
surface live in
[`docs/developer/mcp-wordpress-tool-parity.md`](docs/developer/mcp-wordpress-tool-parity.md).

### Runtime-wrapped upstreams (not code ports)

| Upstream | License | Wrapper | Notes |
|----------|---------|---------|-------|
| **mcp-wordpress** (docdyhr) | MIT | `addons/mcp-wordpress-gateway/` | Runtime dependency (`mcp-wordpress` 3.3.36) behind an auth-gated Streamable HTTP gateway. |
| **page-agent** (Alibaba) | MIT | `addons/page-agent/` | Runtime dependency (`page-agent` ^1.11.0) powering the page-control copilot. |
| **libarchive.js** | MIT | `addons/comic-reader/` | Dynamically loaded client-side CBR/CBZ extractor. |

---

## Optional Third-Party WordPress Plugins

NV oOS integrates with — but does not bundle or redistribute — these
WordPress plugins. They are installed separately and remain owned by their
respective authors. Where applicable, NV oOS uses an affiliate referral link.

| Plugin | Vendor | Link |
|--------|--------|------|
| JetEngine | Crocoblock | <https://crocoblock.com/plugins/jetengine/?ref=16658> |
| WooCommerce | Automattic | <https://woocommerce.com/> |
| Elementor | Elementor Ltd. | <https://elementor.com/> |
| Rank Math | Rank Math team | <https://rankmath.com/> |
| WPCode | AwesomeMotive | <https://wpcode.com/> |

Optional external systems reached over HTTP (not WordPress plugins):
LibreChat, QuickBooks Online/Desktop, Frappe/ERPNext, Cloudways, Stripe,
Mailjet, and the MCP servers listed in `readme.txt`.

---

## External AI Providers & Runtime Services

### AI providers (18 acknowledged)

| Provider | API base / runtime | Notes |
|----------|--------------------|-------|
| **OpenAI** | <https://api.openai.com> | Chat, vision, image, TTS, embeddings |
| **Anthropic Claude** | <https://api.anthropic.com> | Chat, vision, documents |
| **Google Gemini** | <https://generativelanguage.googleapis.com> | Chat, image, embeddings, RAG corpora |
| **Hugging Face** | <https://api-inference.huggingface.co> | Inference and embeddings |
| **NVIDIA NIM** | <https://integrate.api.nvidia.com> | Hosted NIM models |
| **DeepSeek** | <https://api.deepseek.com> | Chat and reasoning |
| **OpenRouter** | <https://openrouter.ai/api/v1> | Unified multi-provider gateway |
| **Baseten** | <https://inference.baseten.co> | Hosted open models (incl. GLM) |
| **DigitalOcean Serverless Inference** | <https://inference.do-ai.run/v1> | Llama, DeepSeek-R1 distill, gpt-oss, embeddings |
| **Kimi (Moonshot AI)** | <https://api.moonshot.ai/v1> | Kimi K2.7 Code / K2.6 / K2.5 / K2 |
| **Z.ai (GLM)** | <https://api.z.ai> | GLM chat models |
| **Ollama** (local) | <http://localhost:11434> | Self-hosted; no data leaves the server |
| **LM Studio** (local) | <http://localhost:1234> | Self-hosted; no data leaves the computer |
| **Cloudflare Workers AI** | Cloudflare account binding | Image generation and inference |
| **Azure OpenAI** | Custom OpenAI-compatible base URL | Enterprise proxy deployment of the OpenAI client |
| **TypeSafe Jev** | Decision-only provider | Powers `typesafe_decide`; never used as a chat provider |
| **WebLLM** | In-browser runtime (Apache-2.0) | Embedded inference in the browser |
| **Embedded runtime** | llama.cpp (external system binary) | Local inference; not a remote API |

### Other external services

The full, authoritative list of **48 runtime services** — with purpose, data
sent, service URL, Terms, and Privacy links — lives in:

* [`readme.txt`](readme.txt) → `== External Services ==`
* [`docs/reference/EXTERNAL_SERVICES.md`](docs/reference/EXTERNAL_SERVICES.md)

Grouped for orientation: search and research (Brave, Tavily, Exa, Perplexity,
DuckDuckGo, Crawl4AI), weather and hazards (Open-Meteo, NHC/NOAA, GDACS,
ReliefWeb), commerce and payments (Stripe, WooCommerce, PayHere, Plaid),
productivity and identity (Google Workspace, Microsoft, Auth0, GitHub,
WordPress.com/Gravatar), cloud and hosting (Cloudflare, Cloudways,
DigitalOcean), media (remove.bg, Mubert, QR Server), and communication
(Gmail, Mailjet, Meta/Facebook, LinkedIn, Twitter/X).

---

## Attribution Exceptions & License Constraints

1. **`ffmpeg-static` is GPL-3.0-or-later.** The Pro addon ships the binary and
   invokes it as a separate process. The release bundle must include the GPL
   notice and a written source offer. This is the one GPL runtime binary in a
   proprietary product; legal sign-off is required before changing how it is
   linked or bundled.
2. **Remotion uses a custom license.** Pro deployments that render video at
   scale may need a separate Remotion license. See
   <https://www.remotion.dev/license>.
3. **Facebook Node SDK** is governed by Facebook's Platform Policy in addition
   to its SDK license.
4. **`@strudel/web` is AGPL-3.0.** The algorave addon is a combined AGPL-3.0
   work; distribution must satisfy the network-use source-availability clause.
5. **Ultralytics YOLO weights are AGPL-3.0.** They are downloaded at runtime
   by Dictate and never bundled. If they are ever bundled, the product license
   posture changes.
6. **`cornerstone` is unresolved.** `addons/pro/assets/vendor/cornerstone` is
   vendored without a `package.json`, so its version and license cannot be
   verified. This is an open attribution item; resolve or remove the copy.
7. **`linkedin-api-client`** reports `SEE LICENSE IN LICENSE.md`. The actual
   terms must be read from the package license file; do not assume Apache-2.0.
8. **`schedule-anything-spa` bundles `@wordpress/api-fetch` and
   `@wordpress/i18n` (GPL-2.0-or-later)** into a product without a declared
   public license. Confirm the product license and state GPL compatibility
   explicitly before publishing a binary.
9. **`CREDITS.md` is not shipped in the release ZIPs.** Shipped attribution is
   `readme.txt` plus the Pro Packages admin screen. If a self-contained notice
   file is required inside the plugin, generate one from this document and add
   it to the build.

---

## How to Update This File

The scope of this file is declared in
[`credits.scope.json`](credits.scope.json). Every shipped manifest is listed
there; development-only and generated surfaces are listed under `exclude` with
a reason.

| You changed… | Do this |
|--------------|---------|
| Any `composer.lock` / `package.json` / `pyproject.toml` / requirements file | Run `npm run credits:draft`, merge the relevant rows into this file, then run `npm run credits:check:versions` and `npm run credits:licenses` |
| A new shipped product (addon, plugin, app, service) | Add a section here, add its manifest to `credits.scope.json`, and create/refresh its `THIRD_PARTY_NOTICES.md` or `NOTICE.md` |
| A new vendored JS tree | Add the row to the matching tier table and refresh the per-addon `README.md` Credits section |
| A new bundled skill pack curated upstream | Update the matching `bundled-skills/THIRD_PARTY_NOTICES.md` (do **not** duplicate here) |
| A new font under `addons/pro/vendor/dompdf/dompdf/lib/fonts/` | Update the Fonts table in Tier 2 |
| A new runtime-downloaded model weight | Update the Model Weights table |
| A new methodology / paper citation | Update the Methodology section |
| A new release | Refresh the review stamp at the top and the `== Credits ==` block in [`readme.txt`](readme.txt) |

Commands:

```bash
npm run credits:check          # verify every in-scope package is credited
npm run credits:check:versions # also verify locked/declared versions
npm run credits:licenses       # strong-copyleft packages need an explicit exception
npm run credits:draft          # write CREDITS.draft.md for merging
npm run credits:manifest       # verify the Pro vendor manifest is current
```

In-product attribution lives on the **NV oOS → Pro Packages** admin screen
for Pro npm packages: the page renders upstream URL + license + copyright
from the same data this file mirrors. See
[`addons/pro/includes/admin/class-wp-mcp-ai-pro-packages-settings-page.php`](addons/pro/includes/admin/class-wp-mcp-ai-pro-packages-settings-page.php).

---

## Reporting an Attribution Error

If something on this page is missing, mis-licensed, or pointing at the wrong
upstream, please open an issue at
<https://github.com/nvdigitalsolutions/mcp-ai-wpoos/issues> with the label
`credits`. Attribution corrections are always treated as priority fixes.
