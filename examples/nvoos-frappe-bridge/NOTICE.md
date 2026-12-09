# Third-party notices and licence boundary

The NV oOS Frappe Bridge (`examples/nvoos-frappe-bridge/`, bench app
`nvoos_bridge`) is proprietary NV Digital Solutions software. See
[`LICENSE.txt`](LICENSE.txt) and
[`LICENSES/LicenseRef-Proprietary.txt`](LICENSES/LicenseRef-Proprietary.txt).

## Licence boundary

- The bridge is a **separate program**. It talks to the GPL-3.0-or-later
  NV oOS WordPress plugin over HTTP at arm's length, and to the commercial
  Laravel runtime over HTTP. It does not import, embed or link either tree.
- The bridge does **not** import or link ERPNext. ERPNext is reached only
  through an MCP server attached to NV oOS, in a separate process.
- No GPL code is copied into this tree. Do not copy from `includes/`,
  `addons/`, or any other GPL tree. Use the HTTP contract.

## Third-party components

| Component | Licence | Use |
|---|---|---|
| Frappe Framework | MIT | Host framework |
| ERPNext | GPL-3.0 | Not linked; optional MCP target behind NV oOS |
| React / React DOM | MIT | Frontend runtime |
| `@rtcamp/frappe-ui-react` 1.3.0 | MIT | UI components |
| Tailwind CSS | MIT | Styling |
| Vite | MIT | Frontend build |
| Python `requests` | Apache-2.0 | HTTP client (when added) |

The bridge's own files are `LicenseRef-Proprietary`; the licences above apply
only to those third-party components. A release must regenerate this list from
the lockfiles (`npm licenses`, `pip-licenses`) and attach the full licence
texts.

## Source marking

- Every first-party source file **SHOULD** carry:
  `SPDX-FileCopyrightText: 2026 NV Digital Solutions` and
  `SPDX-License-Identifier: LicenseRef-Proprietary`.
- Files that cannot carry a header are covered by
  [`.reuse/dep5`](.reuse/dep5) (`Files: *`).
- Do not add MIT, Apache, BSD or GPL SPDX identifiers to first-party files.

## Legal review

This notice and the licence text are engineering artefacts, not legal advice.
The commercial EULA, support terms and update channel should be reviewed by
counsel before the app is distributed.

## Trademarks

Frappe and ERPNext are trademarks of Frappe Technologies. This app is not
affiliated with, endorsed by, or sponsored by Frappe Technologies.
