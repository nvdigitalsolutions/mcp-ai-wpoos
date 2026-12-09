# Standards and best-practice mapping

This project was designed against published operational and engineering
standards rather than invented ad hoc. This page records the sources and how
each one maps to the implementation.

## Sources

| Source | What it contributes |
|---|---|
| [Frappe Helpdesk](https://github.com/frappe/helpdesk) and [docs](https://docs.frappe.io/helpdesk) | Product contract: dual agent/customer surfaces, configurable SLAs, assignment rules, knowledge base, saved replies |
| [Atlassian — What is an SLA?](https://www.atlassian.com/itsm/service-request-management/slas) | First-response vs resolution targets, priority-based goals, pausing while waiting on customers, business-hour calendars, holiday handling, quarterly review |
| [Atlassian — What is incident management?](https://www.atlassian.com/itsm/incident-management) | Log, categorize, prioritize, respond, resolve, close; communication and closure confirmation |
| [ITIL 4 service management](https://www.axelos.com/certifications/itil-service-management) | Lifecycle concepts: incident vs service request, knowledge management, continual improvement |
| [Zendesk help desk comparison](https://www.zendesk.com/service/help-desk-software/) | Feature norms: unified agent workspace, routing, knowledge, CSAT, reporting, omnichannel roadmap |
| [NIST SP 800-63B](https://pages.nist.gov/800-63-3/sp800-63b.html) | Password length over composition, blocklists, no forced rotation, rate limiting, session expiry |
| [OWASP ASVS](https://owasp.org/www-project-application-security-verification-standard/) / [WSTG](https://owasp.org/www-project-web-security-testing-guide/) | Authentication, session management, access control, input validation, output encoding, uploads, logging, CSRF |
| [OWASP CSV Injection](https://owasp.org/www-community/attacks/CSV_Injection) | Formula neutralisation in exports |
| [WCAG 2.2 AA](https://www.w3.org/TR/WCAG22/) | Keyboard access, focus visibility, labels, contrast, reduced motion, semantic landmarks |
| [GDPR](https://gdpr-info.eu/) (principle-level) | Data minimisation, purpose limitation, documented retention, export and deletion planning |

> These references describe good practice; they are not legal advice and do not
> imply certification.

## Mapping

| Standard / practice | Implementation |
|---|---|
| Log every request with reporter, time, description and unique id | `tickets` + `T-<number>` reference + initial message |
| Categorize incidents for trend analysis | `category` enum, dashboard breakdown |
| Prioritize by impact/urgency and SLA | P1–P4 priorities; targets per priority; escalation |
| Respond, communicate, resolve, confirm closure | Public replies, internal notes, resolved → CSAT → reopen on reply |
| First response is distinct from resolution | Two SLA clocks, separate states and reporting averages |
| Targets differ by priority | `slaPolicies.targets[priority]` |
| Business hours, holidays and breaks | IANA timezone calendar with weekday windows, one break, holiday list |
| Pause the clock while waiting on the customer or a third party | `pending_customer` / `pending_third_party` pause and extend due dates |
| At-risk warning before breach | `max(30 min, 20% of target)` threshold |
| Don't create too many SLA goals | One default policy, four priorities, two targets each |
| Review SLAs regularly | Dashboard KPI + documentation guidance |
| Route work by type, priority, channel or skill | Ordered assignment rules; direct or round-robin team assignment |
| Knowledge-centred service | Public/customer/staff knowledge base, draft/publish/archive, helpful votes, suggestions before submitting |
| Consistent replies | Saved replies with ticket/requester/agent variables |
| Shared and personal work queues | Built-in and saved views, filters, bulk actions |
| Measurable service quality | FRT, resolution time, SLA compliance, CSAT, workload, volume series |
| Least privilege | Server-enforced `customer` / `agent` / `admin` roles; object-level scoping |
| Auditability | Append-only audit entries for every mutation, login and export |
| Secure session management | Opaque server-side sessions, hashed tokens, idle + absolute expiry, HttpOnly/SameSite/Secure |
| Password guidance | scrypt, ≥10 characters, common-password blocklist, no forced rotation |
| CSRF protection | Session-bound token + same-origin Origin check |
| Output encoding | Escaped markdown subset, strict CSP, no inline script/style |
| Safe uploads | Magic-byte allowlist, 5 MB cap, random names, attachment disposition, authorized download |
| Safe exports | UTF-8 CSV with formula-injection neutralisation |
| Machine-to-machine events | HMAC-SHA256 signed webhooks with retry/backoff |
| Privacy by design | Disabled AI by default; public transcript only when enabled; documented retention |
| Accessible UI | Skip link, landmarks, labelled fields, visible focus, native dialogs, keyboard triage, reduced motion |

## Deliberate deviations

| Area | Decision | Why |
|---|---|---|
| Status model | Six states instead of the NV oOS Pro CPT's seven | `triaged` folded into `new → open` for a simpler agent flow; field names remain bridge-compatible |
| Email | No IMAP/SMTP adapter in v1 | Requires credentials, idempotent `Message-ID` handling and deliverability work; documented as the next integration |
| Live chat / telephony | Out of scope | Channel is recorded, but no realtime transport |
| Custom fields | Not user-editable | Keeps the API and schema stable; the Pro CPT already has a field system |
| Multi-tenancy | One workspace per deployment | Avoids cross-tenant query risk; a tenant id is the documented scale path |
| Data deletion | Documented retention, no automatic purge | Automatic deletion is a one-way operation; operators should review |
| AI | Opt-in drafting only | Avoids sending customer data to a model without explicit configuration |
| Reopened tickets | Keep the original deadline | Reopening must not erase a missed commitment |

## Verification of the standards

- `test/sla.test.mjs` covers working hours, breaks, weekends, holidays, DST
  gaps/overlaps, pause extensions, at-risk thresholds and met/breached states.
- `test/auth.test.mjs` covers password hashing, policy, session resolution,
  CSRF and expiry.
- `test/api.test.mjs` covers RBAC, customer scoping, internal-note hiding,
  CSRF rejection, reopen-on-reply, CSAT, KB publication, CSV export, audit and
  login rate limiting.
- The browser pass checks keyboard-accessible flows, focusable controls, no
  console errors and no CSP violations.
