# NV oOS Frappe Bridge

**Status:** Source implemented (M0–M5) on 2026-12-04. The local validation
harness (V0) runs on Docker: `bench-reset.sh` brings up a seeded bench and
`bench-acceptance.sh` runs a 13-check L2 suite (CSRF, method gating, roles,
rate limit, error envelope, audit, secret-at-rest, log scan) — all green on
2026-12-04. **Live targets (V4) ran on 2026-12-06** against
`console.nvoos.cloud` (WordPress) and `estate.nvoos.cloud` (Laravel): chat,
tool calls, audit, Health transitions and the bad-credential path are recorded
in the [bench validation plan](../../docs/project/proposals/187-frappe-bridge-bench-validation-plan.md).
**V5 also ran on 2026-12-06**: two-site isolation, ERPNext coexistence, and a
read-only ERPNext MCP turn through the bridge
([facade](../erpnext-mcp-readonly/)). Release hardening (V6) remains.

A proprietary Frappe app that gives NV oOS a Frappe-native chat and admin
surface without mirroring NV oOS data. The browser talks to same-origin Frappe
methods; a Python client talks to the NV oOS REST contract; the credential
never leaves the server. ERPNext MCP, when used, is attached to NV oOS.

## Design documents

- [Proposal 187](../../docs/project/proposals/187-frappe-bridge-proposal.md)
- [Research](../../docs/project/proposals/187-frappe-bridge-research.md)
- [Implementation plan](../../docs/project/proposals/187-frappe-bridge-implementation-plan.md)
- [Operations](docs/operations.md) — install, configure, rotate, troubleshoot
- [ERPNext MCP](docs/erpnext-mcp.md) — attach it on the NV oOS side

## Proprietary notice

This directory is **proprietary and confidential**. The repository root is
GPL-3.0-or-later, so this subtree is marked explicitly rather than relying on
the default:

- [`LICENSE.txt`](LICENSE.txt) — the licence record;
- [`LICENSES/LicenseRef-Proprietary.txt`](LICENSES/LicenseRef-Proprietary.txt) — REUSE text;
- [`NOTICE.md`](NOTICE.md) — third-party licences and the GPL boundary;
- [`.reuse/dep5`](.reuse/dep5) — covers files without headers;
- [`pyproject.toml`](pyproject.toml) — PEP 639 `license`/`license-files`.

Do not copy code from the GPL plugin (`includes/`, `addons/`) into this tree,
and do not add MIT/GPL headers to first-party files.

The repository's packaging excludes `/examples` from the WordPress plugin ZIP
(`.distignore`) and from `git archive` (`.gitattributes`), so the app cannot
leak into a GPL release artifact. The repository is public, so the source is
visible; visibility does not grant a licence. If confidentiality is required,
the app must move to a private repository before implementation.

## Layout

```
examples/nvoos-frappe-bridge/          # == apps/nvoos_bridge on a bench
├── LICENSE.txt / LICENSES/ / NOTICE.md / .reuse/dep5
├── pyproject.toml
├── nvoos_bridge/                      # Python package
│   ├── hooks.py / api.py / install.py
│   ├── nvoos/                         # client, errors, redact, cache,
│   │                                   # audit, health, tasks
│   ├── nvoos_bridge/doctype/          # Settings / Health / Audit
│   ├── public/js/                     # Settings form buttons
│   ├── public/nvoos_bridge/           # Vite build output (generated)
│   └── www/nvoos.{py,html}            # /nvoos page shell
├── frontend/                          # React 19 + kit 1.3.0
├── docker/                            # local bench compose + bootstrap
├── fixtures/nvoos-fixture/            # contract server + self-check
├── tests/                             # Python unit + static guards
├── docs/                              # operations + ERPNext MCP runbooks
└── scripts/                           # licence gate, verify, bench harness
```

## Prerequisites

- A Frappe bench (v15 or v16) for the app.
- Node.js 24 for the frontend build (`@rtcamp/frappe-ui-react` documents
  Node 24 and Tailwind 4).
- Python 3.10+.

## Install on a bench

```sh
ln -s <repo>/examples/nvoos-frappe-bridge apps/nvoos_bridge
bench --site dev install-app nvoos_bridge
bench --site dev migrate
```

The app is already scaffolded; `bench new-app` is not required. If a scaffold
rewrites `pyproject.toml`, merge the `license`, `license-files` and
`flit_core >=3.11` entries back.

## Verify

```sh
bash scripts/verify.sh
```

It runs the licence gate, Python compile + tests, the fixture contract checks,
and (when `frontend/node_modules` exists) the frontend unit, build and E2E
lanes. On a bench, follow [operations](docs/operations.md) for the
install/migrate/role checks that this script cannot run.

## Local bench (Docker)

```sh
bash scripts/bench-reset.sh          # compose up + site + roles + Settings
bash scripts/bench-acceptance.sh     # 13-check L2 suite against the bench
```

Browse `http://localhost:8090/nvoos` and sign in as `Administrator` / `admin`.
The harness seeds three identities (`nvoos-manager`, `nvoos-user`,
`nvoos-nobody` @ `example.test`) and points Settings at a contract fixture that
it starts inside the bench container. Secrets are generated into the gitignored
`.bench-seed.env`; rerun with `--rotate` to replace them. A full reset drops the
volumes and re-runs `bench init`, so the first boot is slow; use
`bench-reset.sh --keep-volume` for a restart.

## Licence check

```sh
bash scripts/check-licence.sh
```

Run it before every commit. The repository-wide
`bin/check-license-boundary.sh` does not scan `examples/`, so this local gate
is the author-owned control (Proposal 187 §6.3).

## Contributing

By contributing, you confirm that you have the right to submit the work and
agree that it becomes the proprietary property of NV Digital Solutions under
the applicable contributor terms. Do not paste code from the GPL plugin or
from any third-party source without recording its licence in `NOTICE.md`.
