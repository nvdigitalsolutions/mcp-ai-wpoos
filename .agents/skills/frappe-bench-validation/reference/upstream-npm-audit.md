# Auditing a pinned npm upstream

Use before trusting a third-party MCP server (or any npm package) as a child
process, and re-check on every version bump.

## 1. Fetch and verify the exact artifact

```sh
mkdir /tmp/upstream-audit && cd /tmp/upstream-audit
npm pack @scope/pkg@1.2.3
# npm prints: notice integrity: sha512-...
python -c "import hashlib;print(hashlib.sha1(open('scope-pkg-1.2.3.tgz','rb').read()).hexdigest())"
```

Compare **both** the sha512 from `npm notice` and the sha1 of the tarball with
the values recorded in the app's README. A mismatch is a failed deploy, not a
warning. Keep a mirror/fork and record the upstream `gitHead`.

## 2. Contents and install scripts

```sh
tar -tzf scope-pkg-1.2.3.tgz
tar -xzf scope-pkg-1.2.3.tgz
cat package/package.json
```

- Every file must be explainable (entry file, UI assets, docs).
- **Any `scripts` entry is code that runs at install time.** A package with no
  scripts cannot run a postinstall payload; run it with
  `npm_config_ignore_scripts=true` anyway.
- Check `bin` points at the entry you expect.

## 3. What the tools actually do

For a bundled MCP server, extract each tool block and its annotations/verbs:

```python
import re
src = open("package/<entry>.mjs", encoding="utf-8").read()
allowed = ["erp_customer_list", "erp_doc_get"]          # your allowlist
starts = [(m.start(), m.group(1)) for m in
          re.finditer(r'name:\s*"([a-z0-9_]+)"', src)]
for i, (pos, name) in enumerate(starts):
    if name not in allowed:
        continue
    end = starts[i + 1][0] if i + 1 < len(starts) else len(src)
    block = src[pos:end]
    readonly = re.search(r"readOnlyHint:\s*(true|false)", block)
    calls = sorted(set(re.findall(r"ctx\.client\.([a-z_]+)\(", block)))
    print(name, readonly.group(1) if readonly else "NONE", calls)
```

Then confirm the client helpers:

- `client.list`/`client.get` → `GET /api/resource/...`;
- `client.create/update/delete` → `POST/PUT/DELETE`;
- any `callMethodRaw` names an explicit `httpMethod`.

Every tool on the allowlist must be `readOnlyHint: true` **and** use only
`list`/`get` (or a `GET` method call). A name that looks read-only but calls
`client.create` is the failure this check exists for.

## 4. Dangerous primitives and exfiltration

```sh
grep -nE "child_process|execSync|spawnSync|\beval\(|new Function\(|writeFileSync|createWriteStream" package/<entry>.mjs
grep -o "process\.env\.[A-Z_]*" package/<entry>.mjs | sort | uniq -c
grep -oE "https?://[a-zA-Z0-9.-]+" package/<entry>.mjs | sort | uniq -c
```

Judge each hit in context:

- `new Function` inside bundled **ajv** validator codegen is expected;
- `spawn` inside an optional **inspector launcher** is dev-only;
- any host that is not docs/schema/error links deserves an explanation;
- enumerate the env vars it reads — that is exactly what the proxy should pass.

For UI resources (`ui-*.html`), check for external `<script>`/`fetch`, and treat
`dangerouslySetInnerHTML` as a finding unless it is React internals.

## 5. Pin and deploy

- Default the proxy to `npx -y @scope/pkg@x.y.z`; never float `latest`.
- Set `npm_config_ignore_scripts=true` in the child environment.
- On deploy, re-run the integrity check; a missing registry entry means building
  from the mirror at the recorded commit and comparing the tarball sha1.
- Do not patch the mirror for features: put the policy in the proxy and send
  genuine fixes upstream.
