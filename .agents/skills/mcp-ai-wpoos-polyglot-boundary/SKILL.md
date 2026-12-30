---
type: Skill
name: mcp-ai-wpoos-polyglot-boundary
description: "Polyglot boundary doctrine (Proposal 174): why lib/core stays PHP and other languages join as clients, gateways or sidecars over the MCP wire. The three licence tiers, the shared conformance-vector workflow, and the boundary gate commands."
license: Proprietary. See LICENSE.txt
metadata:
  type: Skill
  plugin: mcp-ai-wpoos
---

# Polyglot boundary

Proposal 174. Load this when you are adding a non-PHP surface, touching `lib/core`'s dependency
surface, adding an npm/PyPI package, or deciding which licence a new tree carries.

## 1. The decision, and why it is not negotiable

**The core stays PHP.** The question "adapter or convert?" was answered **neither**.

A hexagonal adapter is an **in-process PHP implementation**. `Nvoos\Core\Domain\Port\*` is a PHP
interface; a Python class cannot implement it. So a non-PHP language can only occupy one of four
roles, and none of them is "adapter":

| Role | Owns | Example |
|---|---|---|
| **Client** | Calls an MCP server | `packages/nvoos-mcp-client`, `packages/nvoos-mcp-client-py` |
| **Gateway** | Re-publishes an upstream catalogue | `addons/mcp-gateway`, `addons/mcp-wordpress-gateway` |
| **Tool pack** | Authors its own tools; no upstream | `addons/nvoos-mcp-tool-pack` |
| **Sidecar** | Runs a workload the host cannot | `addons/media-worker`, `examples/nvoos-dictate` |

What crosses the boundary is the **MCP wire**. What is shared is **data, not code**: conformance
vectors, JSON schemas, the protocol.

**Do not start a translation of `lib/core` into any language.** It is 215k LOC, zero-dependency,
and every port creates a second source of truth for behaviour. The measured alternative — clients
and tool packs over the wire — is 25–40 dev-days against 1.5–3× a rebuild.

## 2. The three licence tiers

The tier decides the licence; the licence never decides the tier.

| Tier | Licence | Trees |
|---|---|---|
| **Shared kernel** | **MIT** | `lib/core`, `lib/forms-core`, `lib/craft-adapter`, `packages/*` (22 of 23), `addons/nvoos-astro-bridge/src/`, `addons/nvoos-mcp-tool-pack/` |
| **Distribution channel** | **GPL-3.0-or-later** | `includes/`, `lib/wordpress-adapter`, `bin/`, `packages/nvoos-mcp-bridge` |
| **Sold product** | **Proprietary** | `addons/pro`, `addons/canvas`, `lib/laravel-adapter`, `docker/laravel`, `examples/nvoos-dictate`, `addons/nvoos-astro-bridge` (PHP) |

Two failure modes:

- **"Tidying" the GPL outlier to MIT.** `packages/nvoos-mcp-bridge/bin/` is byte-identical to
  `bin/mcp-bridge.js`, which is GPL, so the copy is GPL. `bin/check-license-boundary.sh` asserts the
  GPL **positively** — the well-meant fix fails the build with an explanation.
- **Moving content without recording it.** Only first-party NV Digital code may move, and every
  move is logged in `docs/developer/licence-transitions.md`.

**No relicensing is needed for anything in Proposal 174.** The work was making the one outlier
*visible and enforced*; the licence fix was the gate, not a licence change.

## 3. The conformance-vector workflow

Second implementations are only evidence if they are **re-derivations**. So the contract is data:

```
packages/nvoos-mcp-client/conformance/wire.json      <- the contract, one home
        |  python packages/nvoos-mcp-client-py/scripts/sync-vectors.py
        v
packages/nvoos-mcp-client-py/conformance/wire.json   <- byte-identical copy
```

Rules that make it work:

1. **Implement against the vectors, never against the other language's source.** A translator
   proves one person can transliterate; a re-derivation proves the contract is language-neutral.
2. **Two homes need a drift gate.** `sync-vectors.py --check` runs in CI; a copy that drifts fails.
3. **A vector only one language satisfies is a defect**, not a passing test. When they disagree,
   the vectors win and the implementation that drifted is wrong.
4. **Never edit the vectors to match your code.** That inverts the whole point. If a vector is
   genuinely ambiguous, say so and fix the vector deliberately, in both packages.

Adding a language: write the runner first, copy the vectors mechanically, add a job to
`.github/workflows/polyglot-conformance.yml`, licence it MIT.

**The Python client's credential and trace layer (A4-5/A4-6, 2026-12-03).**
`TokenProvider` implements the client-credentials grant with PKCE S256 (the
RFC 7636 Appendix B vector is asserted), RFC 8707 `resource` indicators on both
requests (with `invalid_target` surfaced), issuer-keyed caching
(`(issuer, resource, client_id)` — a token from one AS is never replayed
against another), `authorization_url()` for the delegated flow and
`validate_issuer()` for the RFC 9207 check. `Token.__repr__` redacts the
access token and `TokenError` never carries the response body. An absent
`expires_in` gets a five-minute lifetime, and client credentials are
form-encoded before base64 (RFC 6749 §2.3.1). `create_mcp_client(trace_id=…)`
sends a W3C `traceparent` with a fresh parent id per request;
`new_trace_id()`/`format_traceparent()` reject all-zero and malformed ids.
Both layers are additive and keep the package's zero-runtime-dependency
claim; the LangGraph example imports without the optional dependency.

## 4. Gates

```bash
bash bin/check-license-boundary.sh > /tmp/l.log 2>&1; echo $?   # tree directionality
php bin/check-npm-parity.php > /tmp/p.log 2>&1; echo $?         # package.json <-> server.json <-> registry
php bin/add-spdx-headers.php > /tmp/s.log 2>&1; echo $?         # dry run; must show 0 changed
php bin/check-file-docs.php --strict > /tmp/d.log 2>&1; echo $? # SPDX + purpose header
php bin/check-domain-purity.php > /tmp/u.log 2>&1; echo $?
```

**Never pipe a gate through `grep`/`tail` — the exit code is the gate.** `php gate | tail` reports
the exit code of `tail`.

Two traps in the docs contract:

- It skips files that are **dirty relative to the index**, so running it against a brand-new
  untracked folder reports `New files: 0, violations: 0` — a **false green**. Stage into a scratch
  index (`GIT_INDEX_FILE=<gitdir>/tmp-idx`) and pass `--allow-dirty` to actually check them.
- `--new-files-only` uses `git diff`, so it cannot see untracked files either. The reliable local
  check is `--strict --allow-dirty` over a scratch index.

## 5. The eight-artefact relicence checklist

For any future relicence (derived from #8483, which touched exactly these in one commit):

| # | Artefact |
|---|---|
| 1 | `LICENSE` / `LICENSE.txt` new text |
| 2 | Every source file's SPDX header |
| 3 | Manifest field (`composer.json` / `package.json` / `pyproject.toml`) |
| 4 | `README.md` licence section |
| 5 | `bin/check-license-boundary.sh` entry |
| 6 | `.github/workflows/license-boundary.yml` (new tree only) |
| 7 | **Mirror/sync workflow — public or private target** |
| 8 | `.context/` + folder `README.md` |

Item 7 is the one that is easy to miss and expensive to get wrong: a relicence that leaves the
mirror public is a distribution error, not a paperwork one.

## 6. Packaging rules for a new package

- **MIT**, and declare it with the modern mechanism. Python: PEP 639 — `license = "MIT"` plus
  `license-files = ["LICENSE"]` and **no** `License ::` classifier (build backends reject the pair).
- **Zero runtime dependencies** where the doctrine allows it. That is what keeps `attw`-style
  checks simple and the packages absorbable by any consumer.
- **A library does not commit a lockfile** (no `uv.lock`, no `package-lock.json`) — pinning dev
  tooling is an application concern.
- **`dist/` is committed where consumers install it**, and CI asserts it matches a fresh build.

### Python and uv (learned building the Phase 4 client)

- **`uv run --no-lock` does not exist** (uv 0.12.3 rejects it). To keep `.venv` out of the tree,
  point the environment elsewhere instead:
  `UV_PROJECT_ENVIRONMENT=C:/Users/<you>/AppData/Local/Temp/<name> uv run pytest`.
- **A test that passes locally because a dev venv has an optional extra will fail on CI** (2026-12-21,
  media-worker-py `test_transcribe_invalid_audio_is_400`). `uv sync --locked` installs **no** extra, so
  a route gated on an optional package (`faster_whisper`) answers `503 capability_unavailable` before
  it can decode the bad input the test feeds it — the assertion sees 503, not 400. Reproduce the CI
  environment exactly with `uv sync --locked` + a separate `UV_PROJECT_ENVIRONMENT`, and either
  assert against the capability-gate branch (`importlib.util.find_spec(pkg)` → 400 else 503) or
  skip when the extra is absent. Do NOT use `--no-dev` to "match CI": that drops pytest/httpx and
  breaks `conftest.py` imports. A raw `find_spec` check is the cheap, deterministic branch.
- **`uv run` builds the project before it runs anything**, so `pyproject.toml` must be honest. A
  `readme = "README.md"` with no README fails with
  `OSError: Readme file does not exist: README.md` — before a single test runs. Write the README
  first, or you will debug a build backend for a missing file.
- **PEP 735 `[dependency-groups]`** is what uv installs by default, and an older uv cannot read it:
  pin `astral-sh/setup-uv@v5` with `version: '0.12.3'` in CI.
- **PEP 639 needs the classifier gone.** `license = "MIT"` plus `license-files = ["LICENSE"]` and
  **no** `License ::` classifier — build backends reject the pair. Prove it with
  `uv build --out-dir <temp>`, which also keeps a stray `dist/` out of the tree.
- **Nothing in this repo ignored Python** until Phase 4: `__pycache__/`, `.pytest_cache/` and
  `.venv/` are untracked noise after one run. `.gitignore` now covers them.
- **Indentation is not optional.** The repo's JS habit is tabs; Python raises
  `TabError: inconsistent use of tabs and spaces` (or a silent `IndentationError` after a fuzzy
  edit). Write 4-space blocks, and if a file is already mixed, expand leading runs to 4-column
  stops rather than hand-fixing.
- **Test the module compiles before running it**: `python -c "import ast;ast.parse(open(p).read())"`
  turns a 200-line traceback into one line.
- **Don't write inline Python/PHP with a bash heredoc (`<<EOF`).** On this Windows/MSYS shell a
  quoted heredoc still eats `\\` in a string literal and expands `$path`, giving a *bogus*
  `SyntaxError` at the wrong line. Write the helper to a file (`build/<name>.py`) via the editor tool
  or a single-quoted `printf`, then run it. Full pitfall (incl. the `chr(92)` recipe):
  `mcp-ai-wpoos-test-suite/reference/shell-harness-pitfalls.md`.

## 7. Known findings (do not re-litigate, do act on them)

| ID | Finding | Status |
|---|---|---|
| **F-2** | Plans 054/055 described shipped work as pending | Fixed in Phase 5 |
| **F-3** | `npm-publish.yml` and `npm-publish-alpha.yml` both trigger on `v*.*.*-alpha.*`, so one tag dispatches both publishers | **Open** — owner decision: which is canonical |
| **F-4** | No CI job runs a suite for `addons/**` or `packages/**`; `javascript-tests.yml` runs root Jest only | Partly closed by `polyglot-conformance.yml` for the two MCP clients |
| **F-5** | Both clients send `Accept: application/json` alone, not the spec's `application/json, text/event-stream` | Recorded in the vectors' `knownDeviations`; resolving means implementing SSE parsing |
| **F-6** | `packages/nvoos-mcp-client` declares `"test": "vitest run"` with no `devDependencies`, so `npm test` fails from a clean checkout | **Open** — use `npm run test:conformance` |

## 8. Pitfalls

- **`urllib` re-cases header names** (`MCP-Protocol-Version` → `Mcp-protocol-version`). RFC 9110
  makes field names case-insensitive; assert the request contract before the transport, not on the
  wire.
- **Monkey-patching a global to make a test deterministic is a smell.** Both clients expose
  `generateId` (TS) / `generate_id` (Python) instead.
- **`npx --yes --package typescript@5.9.3 tsc`** is deliberate: the committed `dist/` was generated
  by that compiler, and CI asserts a rebuild is byte-identical.
- **Read the rendered artefact, not the patch.** A markdown table edit that looked plausible in the
  diff rendered as `| Zero  MIT |` because one string operation ate the pipe closing the previous
  cell. Rendering the table (or `git show <tree>:<path>` + `sed`) caught it; the diff did not. Any
  generated table or HTML should be verified as output, not as a change.
- **Adding a skill: keep the description byte-cheap.** The catalogue's summed `description:`
  frontmatter has a hard 46 KB budget enforced by `npm run validate:skills` in
  `examples/nvoos-service-exchange`; an unquoted `: ` in a description is invalid YAML and silently
  drops the skill.
- **This repository's pack is ~68 GB.** `actions/checkout` must use `fetch-depth: 1`; a full clone
  stalls CI for 15–20 minutes.

## 9. References

- `docs/project/proposals/174-polyglot-boundary-and-cross-language-sdk-proposal.md` — the decision record
- `docs/project/proposals/174-polyglot-boundary-and-cross-language-sdk-implementation-plan.md` — the plan, the doctrine table (L-1…L-9), the eight-artefact checklist
- `.context/polyglot-boundary.md` — the load-on-demand context page
- `docs/developer/licence-transitions.md` — the three tiers plus every recorded GPL→MIT move
- `packages/README.md` — the per-package licence matrix
