# Read-only MCP proxy: hardening checklist

A small Streamable-HTTP proxy in front of a third-party MCP server is the only
place to enforce a tool allowlist when the host's MCP app config has none.

**Two independent controls, deliberately:**

1. An **exact name allowlist** on `tools/list` and `tools/call`.
2. A **read-only upstream role**, so even a proxy mistake is refused by the ERP
   with 403.

## Tool gate

```python
ALLOWED = frozenset({"erp_customer_list", "erp_customer_get", "erp_item_list", ...})

def _filter_tools(result: dict) -> dict:
    tools = result.get("tools")
    if isinstance(tools, list):
        result["tools"] = [t for t in tools
                           if isinstance(t, dict) and str(t.get("name")) in ALLOWED]
    return result

def handle_rpc(message: dict) -> dict:
    method = str(message.get("method") or "")
    if method == "tools/call":
        params = message.get("params") if isinstance(message.get("params"), dict) else {}
        name = str(params.get("name") or "")
        if name not in ALLOWED:
            # Refuse BEFORE creating the child: a write call must not spawn npx.
            return _rpc_error(message.get("id"), -32602, f"Tool not enabled: {name}")
    reply = _upstream().request(message)
    if method == "tools/list" and isinstance(reply.get("result"), dict):
        reply["result"] = _filter_tools(reply["result"])
    return reply
```

Exact names only. A suffix rule (`*_list`) silently admits a future write tool
whose name happens to match; add a unit test that asserts no allowed name ends
in `_create/_update/_delete/_submit/_cancel/_assign/_upload`.

## Request surface

| Threat | Control |
|---|---|
| Unauthenticated call | `Authorization: Bearer` with `hmac.compare_digest`; refuse all POSTs without it; an empty configured token authorises nothing |
| Memory exhaustion | Cap the body (`MCP_READONLY_MAX_BODY`, default 1 MiB); on `Content-Length > cap` answer **413 without reading**; bound chunked line/chunk/trailer sizes |
| Chunked uploads (WordPress Requests) | Parse `Transfer-Encoding: chunked` yourself; `BaseHTTPRequestHandler` only understands `Content-Length` |
| Slowloris | Set `Handler.timeout` (e.g. 30 s) so the socket read times out |
| State change via a safe method | `do_GET` only serves `/health`; every other path is 405 |
| Client confusion on close | `protocol_version = "HTTP/1.1"` plus `Connection: close` (an HTTP/1.0 close shows up as an HTTP/2 `PROTOCOL_ERROR` through Cloudflare) |
| Notification flood | A request with no `id` is sent upstream and answered `202` with no body |

## Child process

```python
OS_ENV = ("PATH", "HOME", "LANG", "LC_ALL", "TMPDIR", "TEMP", "TMP",
          "SYSTEMROOT", "SYSTEMDRIVE", "WINDIR", "COMSPEC", "PATHEXT",
          "APPDATA", "LOCALAPPDATA", "USERPROFILE")
PASSTHROUGH = ("ERPNEXT_URL", "ERPNEXT_API_KEY", "ERPNEXT_API_SECRET",
               "ERPNEXT_MAX_UPLOAD_BYTES", "ERPNEXT_METHOD_ALLOWLIST",
               "MCP_LOG_LEVEL", "LOG_STREAM", "LOG_TOKENS")

def _child_env() -> dict:
    env = {k: os.environ[k] for k in OS_ENV if k in os.environ}
    for k in PASSTHROUGH:
        if os.environ.get(k):
            env[k] = os.environ[k]
    env.setdefault("MCP_LOG_LEVEL", "error")
    env.setdefault("npm_config_ignore_scripts", "true")  # no lifecycle scripts from npx
    return env
```

The naive version (`dict(os.environ)`) hands the third-party package the proxy's
own bearer token and every unrelated secret on the host. Test it: start a stub
child that writes `MCP_AUTH_TOKEN in os.environ` to a temp file and assert false.

## Hung upstream

```python
def request(self, message: dict) -> dict:
    with self._lock:
        ...
        timer = threading.Timer(UPSTREAM_TIMEOUT, self._process.terminate)
        timer.daemon = True
        timer.start()
        try:
            reply = self._read_until(internal_id)
        finally:
            timer.cancel()
```

`readline` then returns EOF, the caller resets the client, and the **next**
request starts a fresh child. Guard `_upstream()` and `reset_upstream()` with one
lock, or two threads can spawn two children and leak one.

## Logging

Verbose mode logs request **length and headers only**. Tool arguments can carry
customer names, document content or search terms; never write the body.

## Test matrix

Unit (no network, no upstream):

- allowlist shape and exact-name matching; `_filter_tools` drops a write;
- `_child_env` excludes `MCP_AUTH_TOKEN`/unrelated secrets and sets
  `npm_config_ignore_scripts`;
- body: content-length, oversized (raises without consuming the stream), bad
  length, chunked ok, chunked over cap, empty/unterminated/truncated framing;
- auth: exact bearer, wrong scheme, empty configured token;
- a refused write never calls the upstream factory.

HTTP (real server + stub upstream on a free port):

- `/health` public; POST without bearer → 401;
- `tools/list` filtered; allowed call forwarded; write → `-32602`;
- notification → 202;
- oversized request answered **413 from headers alone** (send headers, no body);
- chunked upload accepted;
- a sleeping tool times out (~1 s with `ERP_MCP_TIMEOUT=1`) and the next call
  succeeds on a fresh child;
- the stub's env report proves the minimal environment.

## Residuals to document

- Generic `doc_list`/`doc_get` tools read **any DocType the upstream role can
  read**; the proxy limits tools, the role limits doctypes.
- Non-tool JSON-RPC methods (resources, prompts) are forwarded; confirm the
  upstream exposes only tools.
- `/health` is unauthenticated and returns a boolean and the tool count.
- Pin the upstream and verify its integrity on every deploy; see
  [`upstream-npm-audit.md`](upstream-npm-audit.md).
