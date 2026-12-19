# Frappe Cloud and Press — Operator Runbook

Frappe Cloud and Press are **operational control planes**, not conversational
data. They are deliberately outside the NV oOS Frappe toolkits: no chat tool can
read sites, plans, backups or billing. This runbook covers the operator job.

Related: [Proposal 189 — Frappe Product Suite Integration](../../project/proposals/189-frappe-product-suite-integration.md) §4.16.

---

## 1. What each product is

| Product | Shape | What an operator needs |
|---|---|---|
| **Frappe Cloud** | Hosted control plane for benches and sites | Site inventory, release/upgrade state, backup status, plan and usage |
| **Press** | Self-hosted multi-tenant control plane (`frappe/press`) | Tenant/site provisioning, bench and release state, monitoring, billing records |

Both expose an API, but the surface differs by version and by account role.
**Verify every endpoint against the installed Press version or the account's
API documentation before scripting it.** Do not assume a path from this page.

## 2. Credential model

- **One credential per control plane, account-scoped, never an assistant
  credential.** Create a dedicated API user or token for operations.
- **Read-only first.** Start with a token that can list and read; add write
  scopes only when a runbook step requires them.
- **Store it in the host secret store**, not in an assistant prompt, a tool
  argument, a site `site_config.json`, or a committed file.
- **Rotate on a schedule and on operator change.** Record the rotation date in
  the ops log.
- **Never give an assistant the token.** If an assistant must summarise estate
  state, have the operator run the query and paste the result, or publish a
  read-only snapshot to a DocType the assistant can read.

## 3. Inventory runbook

Run at least weekly, and before any upgrade window.

1. **List sites and benches.** Record site name, bench, release, and status.
2. **Flag unsupported releases.** Compare each site's release with the
   supported matrix; an end-of-life release is an upgrade candidate.
3. **Flag failed or stale backups.** A site without a recent successful backup
   is an incident, not a backlog item.
4. **Check plan and usage.** Note sites near a limit (storage, CPU, seats) and
   any billing state that could suspend a site.
5. **Record the snapshot.** Keep the output in the ops log with a timestamp and
   the token identity used.

## 4. Change runbook

1. Open a change record: site, bench, target release, reason, window.
2. Confirm a fresh backup exists and can be restored (not just that it ran).
3. Apply the change through the control plane, not by hand on the host.
4. Verify: site responds, login works, the critical path (checkout, booking,
   chat) works.
5. If verification fails, restore the backup and close the change as rolled
   back. Do not "fix forward" during a customer-facing window.

## 5. Monitoring and incidents

- Alert on: site down, elevated 5xx, worker backlog, failed backups, disk and
  database growth, certificate expiry.
- Route alerts to the operator channel, not to a customer-facing assistant.
- For a suspected credential leak: revoke the token, rotate, audit the control
  plane's activity log, and confirm no unauthorised site or bench changes.

## 6. What stays out of reach

- **Billing and payment operations.** Never scripted, never exposed to an
  assistant.
- **Credential and secret management.** Read-only inventory at most; issuance is
  a human action in the control plane.
- **Destructive operations** (site deletion, bench rebuild, restore over a live
  site). Human-only, with a change record and a verified backup.
- **Customer data export.** Not a control-plane operation; use the site's own
  permissions and the Frappe toolkit instead.

## 7. Why no chat tools

A control-plane token is account-wide. Exposing it to a model would let one
prompted sentence reach every site on the account. The value an assistant can
add here — summarising an inventory or a release drift — is achieved by the
operator running the read and handing over the result, not by widening the
credential boundary.

If this changes, it needs a new proposal with: a separate read-only credential,
an explicit capability gate, an audit row per call, a hard site allowlist, and
no write operations.
