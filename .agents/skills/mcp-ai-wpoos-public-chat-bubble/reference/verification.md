# Public bubble verification

Run these after every settings, snippet, or CSS change. Replace `example.com`
with the site host and `https://localhost` with the server's local endpoint.

## 1. Served HTML

`grep` the HTML, not the browser cache. A fresh cache-buster on localhost is
the most reliable view.

```bash
curl -sk "https://localhost/?cb=$(date +%s)" \
  -H 'Host: example.com' -o /tmp/bubble.html
```

| Check | Command | Expected |
|---|---|---|
| Slash bundle gone for guests | `grep -c 'slash-commands.js' /tmp/bubble.html` | `0` |
| Autocomplete gone for guests | `grep -c 'command-autocomplete.js' /tmp/bubble.html` | `0` |
| Snippet JS present | `grep -c 'stripJobs' /tmp/bubble.html` | `1` |
| Greeting CSS present | `grep -c 'panel-titlewrap' /tmp/bubble.html` | `1` |
| Bubble config uses the public assistant | `grep -o '"assistantId":[0-9]*' /tmp/bubble.html` | the public ID |

## 2. Console and network

Open the bubble, send one real question, and wait for the answer.

| Check | Expected |
|---|---|
| Console errors | none |
| `slash-command/list` | not requested |
| `cron-status` | not requested |
| `chat-sessions/session_id/stream` | not requested |
| `chat-client` | `200` |
| Reply | on-tone, no private details |

In DevTools, `performance.getEntriesByType('resource')` filtered on
`cron-status|slash-command|chat-sessions` should return an empty list after the
reply. `window.wpMcpAiCronStatus.sseConnections` and `fallbackPollers` should
both be empty.

## 3. Assistant directory

```bash
curl -s 'https://example.com/wp-json/mcp-ai/v1/assistants?per_page=50' | \
  jq '.assistants[] | {id, title, is_default}'
```

- The public assistant appears and is the default.
- Every internal assistant ID is absent.
- If an internal assistant still appears, it is still `publish`. Set it
  `private`; the required-capability meta is not an access gate.

## 4. Visual and mobile

Desktop (≈1440 px) and mobile (≈390×844):

- Trigger opens one panel; no duplicate widget.
- Header shows title + subtitle.
- AI disclosure is visible and readable.
- Only input + Send remain.
- Send and user bubbles use the brand colour (not indigo).
- Light theme, even when the OS is in dark mode.
- Keyboard: Tab reaches the trigger, Enter opens it, focus lands in the input,
  Escape closes it.

## 5. Cache purge

```bash
wp cache flush
wp breeze purge --cache=all
curl -sk -o /dev/null -w 'PURGE %{http_code}\n' \
  -X PURGE -H 'Host: example.com' https://localhost/
```

Also purge the CDN (Cloudflare) if the host is proxied. A passing localhost
check with a failing public check is usually edge cache.

## 6. Rollback drill

Before shipping, confirm you can reverse each layer:

- Deactivate the WPCode snippet → controls return, theme follows the OS.
- Remove the CSS block → colours return to plugin defaults.
- Restore the assistant status/classification and the two assistant options.
- Purge again.
