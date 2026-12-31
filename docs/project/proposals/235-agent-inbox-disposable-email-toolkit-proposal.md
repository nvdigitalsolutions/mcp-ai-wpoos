# Agent Inbox — Disposable Email Inbox Toolkit (Proposal 235)

**Date:** 2026-12-28
**Status:** 📋 Proposed
**Phase:** 1 — Proposal / Research
**Related:** [234 Open-GSD ecosystem & standards adoption](./234-open-gsd-ecosystem-and-standards-adoption-proposal.md) (agent-inbox promoted to the product track, D-8a) · [222 Hermes MCP-first orchestration](./222-hermes-mcp-first-orchestration-and-skills-proposal.md) · [016 Security architecture hardening](./016-security-architecture-hardening-code-review-2026-08.md)

**Upstream inspiration:** [`open-gsd/agent-inbox`](https://github.com/open-gsd/agent-inbox) — an MIT MCP server ("Give any AI agent a disposable email inbox in one tool call") using mail.tm with a 1secmail fallback.

---

## Executive Summary

NV oOS agents can *send* email (SMTP, group email, newsletters, Gmail search) but cannot
**receive** it. That blocks every flow that needs an address: sign-up forms, email
verification links, invite acceptance, password-reset testing, webhook signup verification.

Users do not want to hand their own address to an agent signing up for a third-party service.

Add an **Agent Inbox** toolkit to NV oOS: a small set of tools an assistant can call to
create a disposable inbox, wait for the verification email, extract the confirmation link,
visit it (through the URL Guard), and delete the inbox when done.

**What a user gets:** "Sign me up for X and verify the email — don't use my address."

**What it is not:** a mail server, a bulk-email tool, or a deliverability service.

---

## 1. Problem

| Today | Consequence |
|---|---|
| NV oOS has outbound email tools only | An agent that must complete a sign-up form gets stuck at "confirmation email sent" — the human has to step in |
| Users must supply their own address | Real inbox gets exposed to unknown third-party services; spam; unmanageable |
| No inbox abstraction | Sign-up E2E testing (webhooks, invite flow, reset flow) is manual |

Competing agents already ship this (e.g. the open-gsd MCP server: `create_inbox`,
`check_inbox`, `wait_for_email`, `verify_email`, `list_inboxes`, `delete_inbox`). It is a
straightforward, self-contained capability that fits the NV oOS toolkit model.

## 2. Proposed capability

### 2.1 Tools (6)

| Tool slug | Capability flags | Behaviour |
|---|---|---|
| `agent_inbox_create` | `write`, `external-api`, `state-changing` | Create a disposable inbox. Optional `prefix` (readable local part) and `name` (reference). Returns the address + inbox id + TTL. |
| `agent_inbox_check` | `read-only`, `external-api` | Fetch messages for an inbox: subject, sender, timestamp, body excerpt, and auto-extracted verification links (HTML + text). |
| `agent_inbox_wait` | `read-only`, `external-api`, `cacheable` | Poll until a matching email arrives (filters: sender, subject_contains; bounded timeout with backoff). |
| `agent_inbox_verify` | `write`, `external-api`, `state-changing` | One-shot: wait for the confirmation email → extract the link → **visit it through the URL Guard** → return the HTTP status. |
| `agent_inbox_list` | `read-only` | List the caller's active inboxes (name, address, created, message count, TTL). |
| `agent_inbox_delete` | `write`, `state-changing` | Delete an inbox and its backing account. |

Every tool returns the canonical envelope (success array or `WP_Error`) and obeys the
two-gate sanitisation rule.

### 2.2 Provider layer

A small interface, two implementations, no API keys:

```php
interface WP_MCP_AI_Agent_Inbox_Provider_Interface {
    public function create( string $prefix ): array|WP_Error;      // address, id, expires
    public function messages( string $inbox_id ): array|WP_Error;  // list of messages
    public function delete( string $inbox_id ): bool|WP_Error;
}
```

- **Primary:** mail.tm (free, no key).
- **Fallback:** 1secmail (free, no key) — used when the primary fails, like the upstream server.
- Transport: WordPress HTTP API (`wp_remote_post` / `wp_remote_get`), short timeouts, bounded
  retries, per-provider rate limiting (reuse the existing rate-limit settings).
- Optional: bring-your-own provider credentials (later) via the API key store.

### 2.3 Inbox registry

- Store created inboxes in a **transient** (or a small custom table if a TTL listing is
  needed), keyed per user: `wp_mcp_ai_agent_inbox_{user_id}_{name}`.
- Bind an inbox to the creating user; a tool call resolves only the caller's inboxes.
- TTL default 1 hour (configurable); cron cleanup deletes expired inboxes on the provider
  (best-effort) so accounts do not pile up.
- Never persist message bodies in the option store — fetch on demand and cache for seconds.

### 2.4 Settings

| Setting | Default | Notes |
|---|---|---|
| `agent_inbox_enabled` | **off** | Tools are not registered / fail closed when off |
| `agent_inbox_providers` | `mail.tm, 1secmail` | Ordered provider list |
| `agent_inbox_max_inboxes_per_user` | `3` | Abuse bound |
| `agent_inbox_ttl` | `3600` s | Inbox lifetime |
| `agent_inbox_max_wait_seconds` | `120` s | `wait`/`verify` upper bound |
| `agent_inbox_allow_verify_visit` | `true` | Permit `agent_inbox_verify` to GET the extracted link |
| `agent_inbox_max_body_bytes` | `65536` | Truncate message bodies |

Consistent with NV oOS settings storage: non-sensitive keys in `wp_mcp_ai_settings`.

## 3. Security & privacy

`agent_inbox_verify` fetches a link **chosen by a third-party email** — treat it as hostile input.

| Risk | Control |
|---|---|
| **SSRF / internal network probing** (link → `http://192.168.1.1/…`, cloud metadata) | Route the visit through `WP_MCP_AI_URL_Guard` — https-only, block private/loopback/link-local ranges, re-validate each redirect hop (max 2), 10 s timeout, no shell |
| **XSS / `javascript:` URLs** | URL Guard scheme allowlist (`http`/`https` only) before any request |
| **Abuse — bulk sign-ups / spam** | Off by default; `max_inboxes_per_user`; provider rate limits; existing tool rate limiter; destructive-ops gate for `delete` |
| **PII in message bodies** | Bodies are never logged or written to transcripts; short cache; truncated; deleted with the inbox |
| **Credential leakage** | No API keys required; provider tokens (if added later) in the API key store |
| **Memory/context poisoning** (OWASP ASI06) | Inbox content is not stored in agent memory; must not auto-ingest into vector stores |
| **Third-party supply chain** (ASI04) | Providers are allowlisted and documented; an outage degrades gracefully; no new npm/composer dependency (WordPress HTTP API only) |

Maps cleanly to the OWASP Agentic Top 10 (ASI01–ASI10) and the MCP security best practices
crosswalk that Proposal 234 §2.3 will add.

**Privacy note:** disposable inboxes are created on a third-party service (mail.tm /
1secmail). Only ephemeral test data belongs in them; nothing sensitive.

## 4. Placement and licensing

- **Pro addon toolkit** recommended: it calls third-party APIs (fits the "Pro = third-party /
  paid API" rule in `CLAUDE.md` → Base vs Pro Decision), is toggleable, and keeps the base
  plugin free of an abuse-prone surface.
- Namespace: `addons/pro/includes/tools/agent-inbox/` — one folder, one toolkit.
- Licence: reimplementation in NV oOS style (no code copied from `open-gsd/agent-inbox`);
  record provider attribution in `THIRD_PARTY_NOTICES.md` / `CREDITS.md` if any reference code
  or constants are reused. (The upstream is MIT — attribution is cheap if reused.)
- No new Composer or npm runtime dependency: WordPress HTTP API only.

## 5. Rollout phases

| Phase | Scope | Est. |
|---|---|---|
| 0 — Design + security review | Provider choice, settings, URL-guard path for link visits, provider TOU check | 0.5 d |
| 1 — Core toolkit | Provider interface + mail.tm/1secmail clients, inbox registry (transient + TTL), 6 tool classes, settings toggle | 2–3 d |
| 2 — Tests | Unit tests with mocked `pre_http_request` (create / check / wait / verify / delete), URL-guard block tests, TTL cleanup test | 1 d |
| 3 — Docs | `docs/tool-reference.md`, toolkit docs, `.context/` note, settings docs | 0.5 d |

**Acceptance criteria**

- [ ] Six tools registered, canonical envelope, two-gate sanitisation, capability flags.
- [ ] Tools are not registered when `agent_inbox_enabled` is off.
- [ ] `agent_inbox_verify` refuses `http://` and private/loopback targets (unit-tested via URL Guard).
- [ ] Inbox registry is per-user; TTL cleanup deletes expired inboxes.
- [ ] No message bodies are logged or persisted beyond the inbox TTL.
- [ ] Unit tests green (mocked HTTP; no live provider calls in CI).
- [ ] `CREDITS.md` / `THIRD_PARTY_NOTICES.md` updated if upstream code/attribution reused.

## 6. Open questions

- **OQ-1:** Pro vs Base — recommend Pro (third-party API + abuse surface).
- **OQ-2:** Provider set — mail.tm + 1secmail only, or bring-your-own provider credentials?
- **OQ-3:** Should `agent_inbox_verify` visit the link itself, or only return the link for the
  agent to open? (Recommend: visit allowed, gated by URL Guard + setting.)
- **OQ-4:** Capability floor — `edit_posts` + toolkit toggle, or `manage_options`?
- **OQ-5:** Retention — 1 hour default enough, or a per-site setting up to 24 h?
- **OQ-6:** Naming — `agent_inbox_*` vs a `disposable_email_*` prefix to avoid confusion with
  the upstream `gsd-agent-inbox` package.

## 7. Risks

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Provider blocks disposable domains | Med | Med | Two providers + fallback; document limitation; clear error message |
| Provider outage / API change | Med | Med | Fail soft, surface `WP_Error`, provider interface isolates the change |
| Abuse for bulk sign-ups | Med | Med | Off by default, per-user cap, rate limit, capability floor, toolkit toggle |
| SSRF through verification links | Low (with guard) | High | URL Guard + https-only + redirect re-validation + timeout |
| User expects a real mailbox | Low | Low | Docs + tool descriptions state "disposable, ephemeral" |
| Confusion with `open-gsd/agent-inbox` MCP server | Low | Low | Distinct slugs, docs note |

## 8. Success metrics

- Agent completes a sign-up → verify → delete flow in a single tool sequence (demonstrated E2E).
- Zero SSRF findings for `agent_inbox_verify` in the security test suite.
- Tools registered under the Pro toolkit; settings toggle default off; no regressions in the
  tool registry count tests.

---

## References

- Upstream MCP server: https://github.com/open-gsd/agent-inbox (MIT; mail.tm + 1secmail)
- MCP security best practices (2025-11-25): https://modelcontextprotocol.io/specification/2025-11-25/basic/security_best_practices
- OWASP Top 10 for Agentic Applications 2026: https://genai.owasp.org/resource/owasp-top-10-for-agentic-applications-for-2026/
- Proposal 234 §0 (outcome), §6 D-8a — agent-inbox promoted to the product track
