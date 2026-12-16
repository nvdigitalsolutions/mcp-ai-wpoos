# Licensing

This repository is a **multi-licence monorepo**. It does not have a single
licence covering every file, and it cannot: the base plugin is GPL, the shared
kernels are MIT, and the commercial products are proprietary.

> **GitHub reports the licence badge as "Other", not GPL-3.0.** GitHub reads
> only the root [`LICENSE`](LICENSE) file, whose multi-licence scope preface
> sits above the verbatim GPL-3.0 text; the detector does not identify that
> combination. The badge is not authoritative — the per-file
> `SPDX-License-Identifier` headers are. GitHub's licence detection has no
> per-directory concept; it cannot see `REUSE.toml`,
> `.github/docs-scopes.json`, or the per-file SPDX headers.

## Authority

When two declarations disagree, use this order:

1. **The file's own `SPDX-License-Identifier` header** — authoritative for that
   file. PHP files additionally carry a WPCS-style `@license` tag, which must
   match; `bin/check-license-boundary.sh` enforces the agreement.
2. **`.github/docs-scopes.json`** (`product_licences`) — the map from product
   root to licence, used by the header tooling and the docs contract.
3. **[`REUSE.toml`](REUSE.toml)** — covers files that cannot carry a comment
   header (lockfiles, vendored assets), plus the few deliberate exceptions
   (e.g. the MIT canvas library inside a proprietary tree).
4. **This document** — prose summary. If it disagrees with (1)–(3), it is wrong;
   please open an issue.

Licence texts live in [`LICENSES/`](LICENSES/), named by SPDX identifier, as the
[REUSE specification](https://reuse.software/spec/) requires.

The root [`LICENSE`](LICENSE) file carries a short scope preface above the
verbatim GPL-3.0 text; [`LICENSES/GPL-3.0-or-later.txt`](LICENSES/GPL-3.0-or-later.txt)
remains the canonical copy used by the REUSE tooling.

## Scope

| Path | Licence | Ships to WordPress.org |
| --- | --- | --- |
| `includes/`, `assets/`, `mcp-ai-wpoos.php`, `languages/`, `templates/` | GPL-3.0-or-later | Yes |
| `addons/pro/` | `LicenseRef-Proprietary` | No |
| `lib/core/` (framework-agnostic engine) | MIT | No |
| `lib/forms-core/` (shared form-ingress core) | MIT | No |
| `lib/laravel-adapter/` | `LicenseRef-Proprietary` | No |
| `docker/laravel/` | `LicenseRef-Proprietary` | No |
| Other `addons/*` | Per `composer.json`/`package.json` and the file headers — GPL-3.0-or-later, AGPL-3.0-or-later, or `LicenseRef-Proprietary` | No |
| `examples/`, `packages/`, `plugins/` | Per manifest and headers — MIT, GPL-3.0-or-later, or `LicenseRef-Proprietary` (authoritative map: `.github/docs-scopes.json`) | No |

`LicenseRef-Proprietary` is a local SPDX reference, not an SPDX-listed licence.
Its terms are in [`LICENSES/LicenseRef-Proprietary.txt`](LICENSES/LicenseRef-Proprietary.txt).
The Pro add-on additionally carries a scope statement in
[`addons/pro/LICENSE`](addons/pro/LICENSE). Proprietary components are
published in this public repository on a **source-available** basis;
publication grants no licence to use them.

## Rules the boundary enforces

1. **A tree may only declare the licence it owns.** No GPL header inside a
   proprietary tree, no proprietary header inside the GPL base.
2. **One SPDX tag per file.** Under REUSE and SPDX, multiple
   `SPDX-License-Identifier` tags are a **conjunction**, not a choice — a file
   tagged both `LicenseRef-Proprietary` and `GPL-3.0-or-later` grants GPL rights
   on that file. This is checked explicitly.
3. **Permissive licences flow one way.** MIT may be consumed by GPL and by
   proprietary code; GPL and proprietary code may not flow back into an MIT
   tree, and GPL may not flow into a proprietary one.
4. **Proprietary code never enters a public artefact.** `.distignore` excludes
   `addons/` from the WordPress.org deploy, `.gitattributes` `export-ignore`s the
   proprietary trees from `git archive`, and `bin/build-plugin-zip.sh` excludes
   the same paths.

Run the gate locally:

```bash
bash bin/check-license-boundary.sh
```

CI runs it as part of the **Docs Contract** workflow.

## Commercial use

The base plugin is free software under GPL-3.0-or-later: you may use, study,
share, and modify it. The Pro add-on requires a commercial licence key. If you
are unsure whether a given use needs one, contact
<https://nvdigitalsolutions.com/wpoos/license>.
