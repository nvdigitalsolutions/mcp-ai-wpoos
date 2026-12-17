# Security model

This document describes the controls implemented in the app and the residual
risks an operator must own.

## Assets

- Ticket content, customer names/emails and attachments (potentially personal
  data).
- Agent/admin credentials and active sessions.
- SLA policy, assignment rules, audit trail and exports.
- Optional AI API key and webhook signing secret (environment only).

## Threat model and controls

| Threat | Control | Where |
|---|---|---|
| Credential stuffing / brute force | Per-IP and per-account login limits (8/15 min per account, 30/15 min per IP); generic failure message | `routes.mjs` `login`, `util.mjs` |
| Password cracking after a store leak | scrypt (N=16384, r=8, p=1) with per-user salt; no plaintext or reversible storage | `auth.mjs` |
| Session theft | Opaque 256-bit bearer tokens, only SHA-256 stored; HttpOnly, SameSite=Lax, Secure in production; 12 h idle / 7 d absolute expiry. The per-session CSRF token is not a credential and is stored so every tab receives the same value | `auth.mjs`, `config.mjs` |
| CSRF | Session-bound token required in `X-CSRF-Token` on every write; pre-auth double-submit for login/setup | `app.mjs`, `auth.mjs` |
| Cross-origin writes | `Origin` must match the request host or configured base URL | `app.mjs` |
| Broken access control | Server-side role checks; customer queries scoped to requester id/email; internal notes filtered before serialization; object-level checks on every ticket, upload and article | `routes.mjs`, `domain.mjs` |
| Stored XSS | All text stored as text; markdown renderer escapes input first and emits a fixed tag set; strict CSP with no inline scripts/styles | `lib/markdown.js`, `app.mjs` |
| Clickjacking | `X-Frame-Options: DENY` and `frame-ancestors 'none'` | `app.mjs` |
| MIME sniffing / drive-by download | `X-Content-Type-Options: nosniff`; upload type sniffed by magic bytes; served as `Content-Disposition: attachment` | `app.mjs`, `routes.mjs` |
| Malicious uploads | 5 MB cap, allowlist (PNG/JPEG/GIF/WebP/PDF/ZIP/TXT/CSV), random stored names, authorization on download | `routes.mjs` |
| Path traversal | Static paths resolved and verified inside the client root; extensionless fallback only | `app.mjs` |
| CSV formula injection | Cells starting with `= + - @`, tab or CR are prefixed with `'` | `util.mjs` |
| Request flooding | Fixed-window rate limits for login, uploads and AI; body size limits (1 MB JSON, 5 MB upload) | `util.mjs`, `routes.mjs` |
| Audit evasion | Every mutation, login, export and AI draft records actor, action, object and IP | `domain.mjs`, routes |
| Webhook forgery | HMAC-SHA256 over `${timestamp}.${body}` with `X-NVOOS-Signature`; timestamp header for replay windows | `webhooks.mjs` |
| Secret leakage in logs | Request logs contain method/path/status/user id/IP only; no bodies, tokens or cookies | `app.mjs` |
| AI data leakage | Disabled by default; only public ticket text is sent; internal notes, emails and attachments never leave the server | `ai.mjs` |
| Direct object reference on uploads | Download requires access to the owning ticket | `routes.mjs` |
| Session fixation | New session id and token on every login; CSRF rotated on bootstrap | `auth.mjs` |
| Enumeration | Login failures do not reveal whether an account exists; ticket access returns 404 for unauthorized ids | `routes.mjs` |

## Browser security headers

```
Content-Security-Policy:
  default-src 'self'; base-uri 'none'; connect-src 'self';
  font-src 'self'; form-action 'self'; frame-ancestors 'none';
  img-src 'self' data:; media-src 'self'; object-src 'none';
  script-src 'self'; style-src 'self'; worker-src 'none'
X-Content-Type-Options: nosniff
X-Frame-Options: DENY
Referrer-Policy: strict-origin-when-cross-origin
Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()
Cross-Origin-Opener-Policy: same-origin
Cross-Origin-Resource-Policy: same-origin
Strict-Transport-Security: max-age=86400   (HTTPS only; ramp after verification)
```

The CSP is enforced, not report-only. There are no inline scripts or styles in
the client.

## Deployment checklist

- [ ] `NODE_ENV=production` (or `NVOOS_HELPDESK_DEMO=0`) and no demo accounts.
- [ ] HTTPS terminated by Velocity; `NVOOS_HELPDESK_SECURE_COOKIES=1` and
      `NVOOS_HELPDESK_TRUST_PROXY=1`.
- [ ] `NVOOS_HELPDESK_DATA_DIR` is writable and included in backups.
- [ ] On Cloudways Velocity, the data directory is set as the app's persistent storage folder (deployments delete untracked files).
- [ ] One Node process (PM2 instances = 1).
- [ ] Webhook secret is long, random and distinct from other systems.
- [ ] AI key scoped to the minimum required model/provider permissions.
- [ ] Admin accounts use unique passphrases; shared accounts are prohibited.
- [ ] Retention and privacy notices reviewed by the operator.
- [ ] `GET /api/ready` monitored; logs shipped off-box.
- [ ] Restore drill completed from a data-directory backup.

## Residual risks / non-goals

- No MFA, SSO/SAML or SCIM in v1. Use a strong unique password and a
  restricted admin list until SSO lands.
- No email verification or self-service password reset; an admin sets
  passwords. Add an invite/reset flow with expiring single-use tokens before
  broad customer self-service.
- No application-level encryption at rest: rely on disk encryption and
  restricted file permissions (store files are created `0600`, directories
  `0700`).
- The JSON store is single-process. Running multiple writers can corrupt data.
- Rate limits are in-memory; a process restart resets them. Put a WAF/rate rule
  in front for internet-facing abuse.
- Uploads are not virus-scanned. Add a scanner (ClamAV or a cloud service) if
  untrusted parties can attach files.
- No security headers on proxied third-party content because there is no
  proxy.
- The app is not a records-management system; export and retain per policy.

## Reporting a vulnerability

Contact the maintainers privately. Do not open a public issue containing
exploit details, customer data or secrets.
