# WPCS / phpcs sweep playbook

How the `tests/` commenting class went **878 → 0** in six PRs (2026-11-23)
without breaking the tree, and the traps that would otherwise be relearned.
Applies to any tree-wide phpcs cleanup gated by the budget ratchet.

## The gate you are feeding

- Budget: `.github/phpcs-budget.json`. Runner:
  `.github/scripts/phpcs-ratchet.php`. `composer run lint:ratchet` /
  `composer run lint:ratchet:update`.
- `errors` / `warnings` per scope are **ceilings**. Five rules: no scope over
  budget (`noise` 10 absorbs run-to-run drift), no stale slack beyond
  `tolerance` 25, named sources own budgets, `zero_tolerance` sniffs must be
  zero, and the `0/0` catch-all fails on any uncovered tree.
- **Local and CI agree exactly on errors**; warnings drift by ±1–2. Record
  the local error count. Leave warnings alone unless the change genuinely moved
  them — raising a committed budget to absorb drift is against the policy.

  **Only the gate's own command is a comparable measurement.** The runner
  executes
  `vendor/bin/phpcs --standard=phpcs.xml.dist --report=json --basepath=. -q .`
  in the repo root with **no `--error-severity` / `--warning-severity`
  overrides and no cache**, so the ruleset's severities decide what counts. A
  hand run that passes those flags reports a different total and cannot be
  compared to the budget — 99 vs the gate's 482 on the same `addons/pro` tree
  (2026-12-10). For triage, produce one full JSON report and iterate against
  it without re-scanning:

  ```sh
  php -d memory_limit=2G vendor/bin/phpcs --standard=phpcs.xml.dist \
    --report=json --basepath=. -q . > build/phpcs.json
  php .github/scripts/phpcs-ratchet.php --check --input=build/phpcs.json
  ```

  Sub-scope scans still attribute a delta quickly —
  `addons/pro/includes/tools/crm` linting 0/0 exonerates a new slice in a
  minute — but never read them as the budget number.

### When it reports `Budget is stale`

The failure names the scope whose improvement outran `tolerance` (25):

```
❌ Budget is stale — findings dropped by more than 25 without being recorded:
   - addons-other errors: 133 (budget 184)
```

Record **only the stale scope**. `--update` rewrites every scope and refuses
while any scope is over budget; adding `--allow-increase` then ratchets the
unrelated noise-level scopes *up*, which the "budgets only shrink" policy
forbids. The precedent is `8a42df22c4` ("Record the plugins scope improvement"):
both metrics of the named scope move, `measured_at` moves, `measured_on` gains
the numbers and the cause, and every other scope is left alone because its
delta is inside `noise`.

1. **Attribute the drop before recording it** — find the commits that changed
   the scope since the last measurement:

   ```sh
   git log --oneline <last-measured-sha>..HEAD -- addons/
   ```

   A drop nobody can attribute is a measurement error, not an improvement.
2. **Put the budget commit on the branch that caused the drop.** In a stack
   that is the parent PR, even when CI surfaced the failure on the child;
   otherwise the parent stays red and the child cannot land.
3. **Take the number from CI when the local scan cannot finish.** The job
   (`php-linting.yml` → `Run the tree-wide WPCS budget check`, PHP 8.2,
   40-minute timeout) is authoritative; two runs must agree (`133/767` did).
   Recording a Windows/PHP-8.4 count that CI has never produced turns a green
   gate red on the next push.
4. **Record both metrics of the stale scope**, not just the one named in the
   failure line — the CI table shows the pair (`133 / 767`).

The gate deliberately runs **before** `tj-actions/changed-files`, which has
wedged `in_progress` for hours; a check placed after it is decorative because a
pending check does not fail a PR.

### When a scope is OVER budget: is it your PR or base drift?

The failure says `addons-pro warnings: 1660 (budget 1643 + noise 10)`. Before
changing anything, prove whether the overshoot is yours — a PR that touches
**zero** files in the scope cannot have caused it (2026-12-21, Proposal 221):

```sh
git diff --name-only origin/alpha-working...HEAD -- addons/pro/ | wc -l   # 0 = not yours
# strongest proof: the scope subtree is byte-identical on base and your branch
git rev-parse origin/alpha-working:addons/pro
git rev-parse HEAD:addons/pro
```

If the tree hashes match (and `.github/phpcs-budget.json` is unchanged from
base), the overshoot is **pre-existing base drift** — other merges since
`measured_at` pushed the scope over. Do NOT "fix" it by touching your PR's
scope or by editing the budget: check `gh pr list --head
fix/wpcs-budget-*-drift` / search open PRs first, because a parallel agent is
often already recording the drift (there was a `fix/wpcs-budget-addons-pro-drift`
PR #9093 for exactly this). If none exists, open a tiny separate PR that only
bumps the drifted scope via `phpcs-ratchet.php --update --allow-increase` (see
above), then merge that first and re-merge/update your branch so your own
gate goes green.

The diagnosis must be written down (PR comment) so the red check is not
misread as a blocker from your PR: state the CI numbers, the 0-files-touched
fact, and the tree-hash equality.

## 1. Measure, then do arithmetic

```bash
php -d memory_limit=2048M vendor/bin/phpcs --standard=phpcs.xml.dist \
  --report=json --report-file=.tmp-tests.json -q tests/
```

Read `totals.errors` / `totals.warnings` from the JSON. The summary
report's `A TOTAL OF …` line scrolls past in a long log — piping `tail`
over it loses the only number the arithmetic needs.

**The contract**: `previous_measured − slice_size == new_measured`. If it is
not, you introduced or missed something — and the delta is the only signal
that says so:

| PR | Predicted | Measured | What the delta actually was |
|---|---|---|---|
| #8123 | 1,298 | 1,300 | `@return` on a throwing stub (`InvalidNoReturn`) |
| #8126 | 1,136 | 1,137 | my own extra alignment space (`DocCommentAlignment`) |
| #8132 | 927 | 1,016 | an 87-error `ScopeIndent` cascade from a reindent helper |

A scoped sniff scan reported "0 remaining" in every one of those cases.

### A file-level exclusion must be global, not inside a `<rule>`

`<exclude-pattern>` is scoped to where it sits. Inside a `<rule ref="...">`
block it silences **that one sniff** for matching paths — the file is still
linted by every other rule, so the scope total barely moves. Global file-level
exclusions live at `<ruleset>` level, beside the existing `*/vendor/*`,
`*/lib/*`, `*/docker/*`, `*/tests/helpers/*`, `*/tests/fixtures/*` entries.

The symptom catches people out: `phpcs <that-dir>/` reports **no findings**
(the sniff is excluded) while a full-scope run still counts the file — 140
errors in `tests/database/` appeared only in the `tests/` scope run
(2026-11-28). Put the pattern at ruleset level and re-measure.

Two related facts from the same sweep:

- The scope budget is a **total for the scope**, not headroom. Sixteen new
  files added 806 errors to a `tests` budget of 357 and failed the ratchet,
  even though each file "only" had a few dozen.
- A new suite written in another package's style (PSR-12, mirroring
  `addons/pro/lib/database/tests/`) is excluded beside `*/lib/*` with the
  reason in a comment: the repo keeps one style per suite rather than two
  divergent copies, and WPCS still covers the tests that touch the plugin.

## 2. The sniff set is five, not four

`Squiz.Commenting.DocCommentAlignment` sits outside the obvious four and is
what catches a docblock whose `*` column has drifted:

```bash
phpcs --standard=phpcs.xml.dist \
  --sniffs=Squiz.Commenting.FunctionComment,Squiz.Commenting.InlineComment,Squiz.Commenting.VariableComment,Generic.Commenting.DocComment,Squiz.Commenting.DocCommentAlignment \
  --report=source --no-colors --warning-severity=0 <files>
```

`--sniffs` takes **full sniff codes** — not categories (`Squiz.Commenting`)
and not message codes (`….SuccessFalseArray`).

## 3. Never blind-`phpcbf` the array or signature sniffs

In this tree `WordPress.Arrays.ArrayDeclarationSpacing` and
`PEAR.Functions.FunctionCallSignature` re-emit tab-indented code as
**space-indented blocks with trailing whitespace**:

```
-			->willReturn( array(
+			->willReturn(
+                array(          <- spaces, not tabs
				'response' => '…',
-			) );
+                )               <- trailing whitespace
+            );
```

Always read the diff first:

```bash
phpcs --standard=phpcs.xml.dist --sniffs=<codes> --report=diff <paths>
```

`PSR12.Traits.UseDeclaration` was safe (a single blank line). Treat every
other "auto-fixable" sniff as suspect until its diff has been read.

### The restricted form is the trap, not `phpcbf`

`--sniffs=WordPress.Arrays.ArrayDeclarationSpacing` is the failing
combination, not the fixer itself. It expands the array but cannot indent
it, because `ArrayIndentation` and `MultipleStatementAlignment` are
excluded from the run: contents land at column 0 with no trailing comma.

Splitting the colliding closers afterwards by hand trades one error for
two classes — on the twelve-file slice, 173
`NormalizedArrays.CommaAfterLast.MissingMultiLine` and 101
`PEAR.Functions.FunctionCallSignature` appeared, a net **+100**.

The **full standard** converges in one pass: it adds the commas and reflows
the enclosing call so the PEAR signature rules stay satisfied. Verify with
`git diff --check` (clean), `php -l`, and a per-source delta that shows no
source count rising. Restricting `--sniffs` is right for measuring; wrong
for fixing.

### The safe way to use `phpcbf` for a structural refactor

`phpcbf` re-indents, which makes it the obvious tool after wrapping an existing
block in a new `foreach` or `if`. It is safe **only** under one precondition:
the file was PHPCS-clean before you edited it.

```bash
phpcs  --standard=phpcs.xml.dist --report=summary <file>   # must be clean FIRST
# ...structural edit, accepted with wrong indentation...
phpcbf --standard=phpcs.xml.dist <file>
phpcs  --standard=phpcs.xml.dist --report=summary <file>   # clean again
git diff -U0 -- <file> | grep '^@@'                        # hunks must stay local
```

With a clean baseline every fixable violation is one you introduced, so the
fixer cannot reach unrelated code. Without one it reformats code you never
touched and the diff stops being reviewable.

Verify the last two commands, not just the first: the hunk list is what proves
the change stayed in the region you edited. On a 15k-line controller, a
structural wrap plus `phpcbf` produced a 399-line diff whose every hunk sat
inside the 330-line window being refactored — that is the pass condition.

## 4. Split deterministic from manual

- **Deterministic** (safe to drive from the JSON report): append a full stop to
  a flagged `//` comment; capitalise the first letter of a short description.
  Fix only the flagged lines — `--report=json`, then rewrite by line number.
- **Manual**: `FunctionComment.Missing`, `DocComment.MissingShort`,
  `VariableComment.Missing` / `MissingVar`, `WrongStyle`, any `@param`.

Behaviour that surprises people:

- **A comment-only catch still counts as empty**
  (`Generic.CodeAnalysis.EmptyStatement.DetectedCatch`). The natural fix —
  leaving `// Expected: …` inside the block — does not suppress it, because
  the sniff treats a body with no statement as empty whatever the comment
  says. It needs the ignore on the `catch` line itself. Append it as a
  trailing comment rather than inventing a second convention: 72 sites in
  `tests/` already used that form, so check the family first and match it.
  Confirm placement on a file that is already clean before applying it at
  scale — an ignore on the following line only works if it is *above* the
  `catch`, which reads as a stray comment in the try block.
- **A sniff stops at the first problem in a docblock.** Capitalising the short
  description can reveal a `LongNotCapital` long description on the next run,
  so the count may not fall by exactly the number you fixed.
- **`WrongStyle` usually means "no docblock at all"** — a blank line above the
  function, not a formatting complaint. Same fix as `Missing`.
- **`@return` on a throwing function is an error** (`InvalidNoReturn`). Use
  `@throws`. A stub that declares `@return array` and returns a string is not
  flagged; only the no-return case is.
- **`VariableComment.MissingVar`** is a docblock that has a description but no
  `@var`; add the tag, not the description. Note that `WrongStyle` and
  `Missing` share the message suffix `Missing`, so the JSON `source` field is
  the reliable discriminator.

## 5. Structural edit recipes

- **Docblock indentation comes from the `/**` line**, never from a content
  line. A content line's indent already includes the alignment space; deriving
  from it yields two spaces and trips `DocCommentAlignment`.
- **Repeated identical stubs defeat text anchors.** Three anonymous classes
  with the same `get_tool()` need a **line-targeted, bottom-up** insert driven
  by the phpcs line numbers (bottom-up keeps earlier line numbers valid), with
  indentation read from the anchor line.
- **Do not write a "reindent every `*` line" helper.** One attempt rewrote 87
  lines and introduced 87 `ScopeIndent.IncorrectExact` errors to fix 8.
  Replace exact lines with exact text instead.
- **A docblock edit can match twice.** Two identical `get_parameters_schema()`
  docblocks in one file: anchor on the body that differs (`throw …`), not on
  the docblock.

## 6. Platform notes (Windows / MSYS)

- `git show origin/branch:path` is path-mangled (the colon becomes `;`).
  Prefix `MSYS_NO_PATHCONV=1`
  (`MSYS_NO_PATHCONV=1 git show origin/branch:path`), or use
  `git grep -n '<pat>' origin/branch -- path`.
- `/tmp` is not writable by native Windows PHP — keep helper scripts
  repo-local and delete them before committing.
- ~1,200 path arguments exceed the shell limit. Run `--report=json` over the
  directory and filter with a small PHP script instead.
- `phpcs` OOMs at the default 128 MB on a large scope: always
  `-d memory_limit=2048M`.
- phpcs has **no `total` report class**. Use `--report=summary` and read its
  tail, `--report=source` for per-sniff counts, `--report=full -s` for
  `file:line:source`.

## 7. Slice cadence that worked

1. Rank with `--report=json` plus a filter script (root files vs
   subdirectories).
2. Take 10–20 files / ~80–200 violations. Subdirectories first — once done
   they never resurface.
3. Deterministic pass from the report.
4. Manual pass, file by file; `php -l` after each batch.
5. Five-sniff scan of the slice → must exit 0.
6. Full-scope measurement; assert the arithmetic from §1.
7. Budget edit in the same commit; the PR body states `prev → new`.
8. Merge the fix-PR before the sweep-PR when the sweep depends on it — see
   `mcp-ai-wpoos-git-ops` § "Sequencing a fix-PR against a sweep-PR".


## 8. New-file traps that cost a CI round (2026-12-25)

Three classes came up while adding new classes to a `plugins/` standalone
plugin (commerce + MCP parity, Proposal 232) — each fails the ratchet on the
first push and is fixed at the file, not the ruleset.

- **`Class name is not valid` for a new `NV_oOS_*` class in `plugins/`.**
  `phpcs.xml.dist` excludes `PEAR.NamingConventions.ValidClassName` for
  `*/addons/*` only, **not** `*/plugins/*`. The addon convention
  (`NV_oOS_Docs_Hub_*`) therefore passes in `addons/` and fails in `plugins/`
  (Forge Bridge's `phpcs.xml.dist` is the full `WordPress` standard with no
  such exclusion). Fix: put new plugin classes in the plugin's own namespace
  and drop the prefix (Forge Bridge →
  `NvoosForgeBridge\Checkout\Checkout`, `NvoosForgeBridge\MCP\MCP`),
  matching the existing `Claims\*` classes; the plugin's autoloader maps
  `NvoosForgeBridge\<Dir>\<Short_Name>` to
  `includes/<dir>/class-nvoos-forge-bridge-<short-name>.php`. Then prefix
  global WordPress classes (`\WP_Error`, `\WP_REST_Server`, `\stdClass`)
  in the namespaced files — bare ones resolve to `NvoosForgeBridge\…`.
- **Placeholder templates in `docs/` are scanned by the root ruleset.**
  `docs/project/templates/**` holds copy-in PHP whose `PREFIX` tokens are
  deliberately unexpanded (rewritten by `port.py`, not loadable PHP). It is
  not excluded anywhere, so it lands in the `uncovered` (catch-all) scope and
  adds ~323 errors to a `0` budget. Exclude the subtree in `phpcs.xml.dist`
  (`<exclude-pattern>*/docs/project/templates/**</exclude-pattern>`) — like
  the `plugins/nvoos-content-graph/**` exclusions — instead of adding a
  per-file `phpcs:ignore`.
- **Test-method docblocks use `/** @test */`** (PHPUnit annotation). WPCS
  (`WordPress.Commenting.FunctionComment` / `Squiz.Commenting`) wants a short
  description, so every `/** @test */` one-liner is an error in a scanned
  scope (`addons/*/tests/` is scanned; Forge Bridge's own phpcs config
  excludes `tests/`). Give each its own block — `/**
 * <Short description>.
 *
 * @test
 */` —
  or exclude the file if the suite uses the annotation style.

The trialware-marker (`wporg-ok:`) vs `ContentAfterBrace` interaction is in
`.agents/skills/mcp-ai-wpoos-wporg-submission/SKILL.md` (trialware gate).
