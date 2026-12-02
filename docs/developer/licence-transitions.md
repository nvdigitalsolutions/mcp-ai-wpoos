# Licence transitions into `lib/core`

`lib/core` is MIT. The plugin's `includes/` is GPL-3.0-or-later and the Pro addons are
proprietary. GPL may depend on MIT in the direction the repository already uses, but moving
*content* from a GPL file into an MIT package is a relicensing act and is recorded here.

The rule (from [Proposal 145 §7](../project/proposals/145-okf-core-extraction-and-licence-proposal.md)):
a repository is not a licence unit — a distributed artefact is. Per-file SPDX headers identify
which artefact a file belongs to, and `bin/check-license-boundary.sh` asserts the boundary.

## The three tiers

Every tree in this repository belongs to exactly one tier. The tier decides the licence; the
licence never decides the tier. This is the doctrine
[Proposal 174 §1.1](../project/proposals/174-polyglot-boundary-and-cross-language-sdk-implementation-plan.md)
records, and both mechanisms below already enforce it.

| Tier | Licence | What lives there | Why |
|---|---|---|---|
| **Shared kernel** | **MIT** | `lib/core`, `lib/forms-core`, `lib/craft-adapter`, `packages/*` (23 of 24), `addons/nvoos-astro-bridge/src/`, `addons/nvoos-mcp-tool-pack/` | Consumed across the licence boundary — permissive enough for a GPL product *and* a proprietary one to absorb |
| **Distribution channel** | **GPL-3.0-or-later** | `includes/`, `lib/wordpress-adapter`, `bin/`, `packages/nvoos-mcp-bridge` | WordPress.org requires it, or the file is a derivative of something that does |
| **Sold product** | **Proprietary** | `addons/pro`, `addons/canvas`, `lib/laravel-adapter`, `docker/laravel`, `examples/nvoos-dictate`, `addons/nvoos-astro-bridge` (PHP) | Never appears in a tree a permissive consumer must absorb |

Two rules follow, and they are the ones people get wrong:

- **A copy inherits its source's licence.** `packages/nvoos-mcp-bridge/bin/` is byte-identical to
  `bin/mcp-bridge.js`, which is GPL, so the copy is GPL. Relicensing it to MIT is a licence
  violation rather than a tidy-up, and `bin/check-license-boundary.sh` asserts the GPL
  *positively* so that "fix" fails the build.
- **Moving content is a relicensing act.** Only first-party NV Digital code can move, and every
  move is recorded below.

Enforcement is two mechanisms, not one: `bin/check-license-boundary.sh` (tree directionality) and
`bin/add-spdx-headers.php` + `.github/docs-scopes.json` (per-file SPDX, generated from the manifest).
For an actual relicence, work through the eight-artefact checklist in
[Proposal 174 §1.3](../project/proposals/174-polyglot-boundary-and-cross-language-sdk-implementation-plan.md).

---

## Requirements for an entry

1. The copyright holder must be able to relicense — first-party NV Digital code, not
   third-party GPL content.
2. Any third-party material must be referenced, not reproduced.
3. The file that moves carries a header note naming its previous licence and location.
4. The entry below records source, destination, and what was actually carried over.

---

## 2026-11-13 — Prompt cue catalogue → `Nvoos\Core\Domain\Service\Harness\PromptCueLibrary`

| | |
|---|---|
| **From** | `includes/harness/class-wp-mcp-ai-prompt-cue-library.php` (GPL-3.0-or-later) |
| **To** | `lib/core/src/Domain/Service/Harness/PromptCueLibrary.php` (MIT) |
| **Carried over** | The registry behaviour and the eight seeded cue definitions (slug, label, description, template, task classes, citation). |
| **Not carried over** | The `wp_mcp_ai_register_prompt_cues` action and the `wp_mcp_ai_discovered_cues` option registry — platform extensibility, not catalogue content. They stay in the WordPress library. |

**Why relicensing is available.** The cue text, labels, descriptions and task-class maps were
authored by NV Digital Solutions for this plugin; there is no third-party prose in them.

**Third-party material.** The `citation` fields name papers and patterns
(Wei et al. 2022; Wang et al. 2023; Lewis et al. 2020; Yao et al. 2022; Schick et al. 2023;
OWASP LLM01; NeMo Guardrails). They are bibliographic references — author, year, title,
pattern name — not reproductions of the cited text. Short titles are used descriptively, which
is ordinary scholarly practice, not extraction.

**Verification.** `tests/fixtures/harness/prompt-cues.json` records the WordPress tool's exact
output for fourteen task-class filters, including the full cue text. Both
`lib/core/tests/Unit/Tool/ListPromptCuesToolTest.php` and `tests/test-list-prompt-cues.php`
replay it, so the two catalogues cannot drift silently.

**Known duplication.** `plugins/nvoos-content-graph-ai-platform/src/Harness/PromptCueLibrary.php`
is a second GPL copy of the same library. It is not consumed by this change; consolidating the
two WordPress copies onto the core one belongs to the ecosystem-port track, which can now
compare both against the same fixture.

---

## Pending

Proposal 145's OKF extraction (parser and reader into `lib/core`) is the other intended entry.
Its header notes are in place in the ported files; the entry should be added here when that
track closes its own acceptance list.
