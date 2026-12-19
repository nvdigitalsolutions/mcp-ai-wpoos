# Chat Parity Implementation Plan — Frappe Bridge (Proposal 187)

**Date:** 2026-12-04
**Status:** 🚧 Implementing.
**Target:** `examples/nvoos-frappe-bridge/` — `nvoos_bridge` + `frontend/`
**Companions:** [Proposal 187](./187-frappe-bridge-proposal.md) · [Bench validation plan](./187-frappe-bridge-bench-validation-plan.md) · [V7 surface scope](./187-frappe-bridge-v7-surface-scope.md)

---

## 0. Scope

Close the gap between the bridge chat and the Complete Console's chat dock,
**without** importing spa-v2 (GPL) and without new upstream writes.

In scope:

- multiple conversations, a conversation rail, restore after reload;
- accessibility of the transcript (live region, status, error);
- human-readable error copy (the raw code is a support detail, not a heading);
- the assistant's provider/model readout;
- stop sending the upstream `raw` assistant object to the browser.

Out of scope (recorded so they do not creep in):

- **The dock overlay.** A persistent dock only makes sense over other surfaces;
  there are none yet (V7). The rail below is the dock's usable half today.
- Attachments — the bridge has no attach control, so there is nothing to gate.
- Server-side transcript storage. The conversation lives in the browser; NV oOS
  keeps its own transcript store and the bridge is not a mirror.
- Streaming. v1 is non-streaming by decision.

---

## 1. Baseline — what already exists

`ChatView.tsx` already has: a single rolling transcript in `sessionStorage`,
tool badges, a pending line, a retry banner, latency, copy, Enter/Shift+Enter,
a character counter, and a `chat` endpoint gate from the manifest.

What it does not have, and what this plan adds:

| Capability | Console dock | Bridge today | Change |
|---|---|---|---|
| Multiple conversations | ✔ | ✘ one transcript | Session store + rail |
| Restore after reload | ✔ localStorage 24 h | ✔ sessionStorage, tab-scoped | Versioned localStorage |
| Conversation list UI | ✔ | ✘ | Rail (desktop) + `<select>` (mobile) |
| Transcript semantics | `aria-live` on new content | ✘ only a sr-only status line | `role="log"` on the list |
| Pending state | Status | Plain `<li>` text | `role="status"`, removed on completion |
| Error copy | Sentences | **Raw code as heading** | Code → sentence map; code kept as detail |
| Model / provider | Status bar | ✘ | Projected by the server, shown under the assistant |
| Upstream assistant object | — | **`raw` sent to the browser** | Projected to four fields |

---

## 2. Standards applied

| Standard | What it decides here |
|---|---|
| [ARIA `log` role](https://developer.mozilla.org/en-US/docs/Web/Accessibility/ARIA/Roles/log_role) | The transcript is a `role="log"` with an **accessible name**, implicit `aria-live="polite"`, `aria-atomic="false"`; new items are only appended at the end |
| [WCAG 2.2 SC 4.1.3](https://www.w3.org/WAI/WCAG22/Understanding/status-messages.html) | Waiting state is `role="status"` (ARIA22); a sequential transcript is `role="log"` (ARIA23); errors use `role="alert"` (ARIA19) |
| WCAG 2.2 SC 2.5.8 | Rail buttons, message actions and the send control keep a ≥ 24×24 CSS px target |
| WCAG 2.2 SC 1.4.3 | Muted text ≥ 4.5:1 — the current `text-slate-400` footer hint fails and is darkened |
| [OWASP API3:2023](https://owasp.org/API-Security/editions/2023/en/0x11-t10/) | The `assistants` response is projected to named fields; the upstream object is never forwarded |
| [Playwright best practices](https://playwright.dev/docs/best-practices) | Role-based locators, web-first assertions, one trace on retry |

### 2.1 One deliberate deviation

The earlier M5 note said "focus moves to the reply". With a `role="log"` the
reply is announced when appended; moving focus on every turn interrupts anyone
typing the next message and risks a 3.2.5 / 2.4.3 complaint. **Verdict: no focus
steal.** The log announces; focus stays in the composer. Recorded here so the
deviation is intentional rather than forgotten.

---

## 3. Design

### 3.1 Session store (`frontend/src/sessions.ts`)

A pure module, no React, so it is testable without a DOM:

```ts
interface Session {
  id: string;            // crypto.randomUUID() with a counter fallback
  title: string;         // first user message, 60 chars
  createdAt: number;
  updatedAt: number;
  messages: Message[];
}
```

- Storage: `localStorage['nvoos_bridge.sessions.v2']`, `MAX_SESSIONS = 20`,
  `MAX_MESSAGES = 50` per session.
- Migration: on first read, if `sessionStorage['nvoos_bridge.transcript.v1']`
  exists, it seeds one session titled from its first user message. The old key
  is left in place (sessionStorage dies with the tab anyway).
- Corrupt JSON, blocked storage and quota errors all degrade to an in-memory
  store — chat must never break because storage did.
- `titleFrom(text)` collapses whitespace and truncates at a word boundary.

### 3.2 Error copy (`frontend/src/errors.ts`)

```ts
errorCopy(error: ApiError): { title: string; detail: string }
```

A map from the bridge's stable codes to one sentence each (`credential_invalid`,
`rate_limited`, `timeout`, `upstream_unavailable`, `disabled`, `invalid_target`,
`permission_denied`, …), with a generic fallback. The raw code stays visible as
small muted detail so support can still read it.

### 3.3 Assistant projection (`nvoos_bridge/nvoos/present.py`)

```python
def present_assistants(rows):
    """Project upstream assistants to the four fields the UI renders."""
```

- Lives in `nvoos_bridge/nvoos/` (no `frappe` import) so `tests/` can run it
  without a bench.
- Returns `{id, label, provider, model}`; drops `raw` and everything else.
- `api.assistants()` returns the projection. The fixture gains `provider` and
  `model` so the readout is exercised.

### 3.4 Component structure

```text
ChatView
├── ConversationRail (aside, aria-label="Conversations")
│   ├── New chat (button)
│   └── ul > li > button (title + relative time) + delete
├── MessageLog  <ol role="log" aria-label="Conversation">
│   ├── Message (user | assistant) + tool badges + latency + copy
│   └── Pending  <li role="status">Assistant is responding…</li>
├── ErrorBanner  role="alert"  (title + detail + code + retry/dismiss)
└── Composer (textarea + Send)
```

Mobile: the rail collapses to a `<select aria-label="Conversation">` above the
log; the rail is `hidden` below `md`.

### 3.5 A11y contract

| Element | Contract |
|---|---|
| Message list | `<ol role="log" aria-label="Conversation" aria-live="polite" aria-relevant="additions">` |
| Pending | `<li role="status">` — removed when the reply lands, so the log's addition signals completion |
| Errors | `role="alert"`; retry re-sends the last text |
| Rail | `<aside aria-label="Conversations">`, buttons ≥ 24 px, current item `aria-current="true"` |
| Assistant select | Wrapped `<label>`, visible text |
| Composer | `aria-label="Message"`, `maxLength` from boot, `aria-describedby` for the counter |
| Colour | No `text-slate-400` body text; muted copy uses `text-slate-600`/`slate-500` on light backgrounds |

---

## 4. Phases

### C0 — Contracts (0.5 day)

- [x] `present_assistants` + `tests/test_present.py` (key-set equality, `raw` absent).
- [x] `api.assistants()` returns the projection.
- [x] Fixture + harness gain `provider`/`model`.

**Gate C0:** a unit test fails if a field is added to the projection without the
expectation changing; the response contains no `raw`.

### C1 — Session store (0.5 day)

- [x] `sessions.ts` + `sessions.test.ts` (create, append, title, cap, corrupt JSON,
      blocked storage, migration from v1).
- [x] `errors.ts` + `errors.test.ts` (every code mapped, unknown falls back).

**Gate C1:** 100 % of the store's branches covered by unit tests; no DOM needed.

### C2 — ChatView rewrite (1 day)

- [x] Rail + mobile select; New chat; delete; restore on reload.
- [x] `role="log"`, `role="status"`, error copy, provider/model readout.
- [x] `ChatView.test.tsx`: rail switches sessions, a message lands in the active
      session, pending clears, error shows the sentence and keeps the code.

**Gate C2:** component tests green; axe rules for the new markup satisfied by
construction (named log, labelled controls, no colour-only state).

### C3 — Browser verification (0.5 day)

- [x] Extend `frontend/e2e/smoke.spec.ts`: log role + accessible name, send,
      tool badge, rail, new chat, reload restores, no secret in source.
- [x] Run against the harness, then against the bench (rendering only; the bench
      has no NV oOS target).

**Gate C3:** harness suite green; bench `/nvoos` renders the new layout.

### C4 — Docs (0.25 day)

- [x] `docs/operations.md` chat section: conversations are browser-local, what
      clearing site data does, and that no transcript is stored server-side.
- [x] Implementation plan record updated.

**Verified 2026-12-06:** `npm test` 33/33 (4 files), `npm run test:e2e` 2/2, and
a live browser turn on the bench (`/nvoos` → "pong", 560 ms) against the
Laravel profile.

---

## 5. Test matrix

| Case | Layer | Assertion |
|---|---|---|
| Assistants projection | Python unit | exact key set, `raw` absent |
| Session create/append/cap | Vitest | newest first, caps enforced |
| Corrupt storage | Vitest | empty store, no throw |
| Migration v1 → v2 | Vitest | one session seeded with the old transcript |
| Error mapping | Vitest | sentence per code, fallback for unknown |
| Rail switch | RTL | the log shows the selected session only |
| Pending → reply | RTL | status removed, reply appended |
| Error banner | RTL | sentence + code + retry |
| Live region | Playwright | `role=log` with accessible name |
| Restore | Playwright | reload keeps the transcript |
| No secret | Playwright | page source contains no credential |

---

## 6. Risks

| Risk | Mitigation |
|---|---|
| Double announcement (log + sr-only status) | One live region only; the status line is `role="status"` and short-lived |
| localStorage holds conversation text | Documented; no PII beyond what the user typed; cleared by site-data clear |
| Session cap truncates history | 20 sessions, newest first; the rail shows the cap behaviour |
| `raw` removal breaks a consumer | grep the frontend for `raw`; only the label uses it today |
| Error copy drifts from server codes | The map has a fallback; an unmapped code still renders |
| Rail steals width on mobile | Rail `hidden` below `md`; select takes over |

---

## 7. Definition of done

- `bash scripts/verify.sh` green (licence, python unit, fixtures, frontend unit,
  build, e2e).
- `api.assistants()` returns four fields per assistant and no `raw`.
- `/nvoos` shows the rail, restores on reload, announces replies, and renders a
  sentence (not a code) on failure.
- The deviation on focus is recorded in the implementation plan's record.
