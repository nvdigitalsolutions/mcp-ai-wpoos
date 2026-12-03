# PD-4 — LangSmith read access

- **Status:** proposed
- **Date:** 2026-12-03
- **Decision-makers:** Partner data owner; NV oOS eval lead
- **Consulted:** Partner platform administrator
- **Informed:** Pilot squad
- **Scope:** pilot
- **Parent:** [177 — Decision checklist](../177-pilot-readiness-decision-checklist.md)

## Context and Problem Statement

The dataset foundry needs real traces fast, but a live integration would make eval runs non-reproducible and widen credential scope. LangSmith versions datasets automatically and can pin an evaluation to a version with `as_of`.

## Decision Drivers

- Least-privilege, revocable read access.
- Reproducible inputs (hash + version tag).
- No live dependency at test time.
- PII scrubbed before storage.

## Considered Options

1. Workspace-scoped Viewer service key + hashed JSONL snapshot.
2. A partner employee personal token.
3. Live API pull at eval time.
4. Synthetic data only.

## Decision Outcome

Chosen option (recommended): **Workspace-scoped `Workspace Viewer` service key, then a hashed JSONL snapshot**, because it is read-only, revocable after ingest, and makes every later run comparable.

> This is a stub. Replace `proposed` with `accepted` only after the evidence
> in "More Information" is attached and the confirmation below has passed.

### Consequences

- Good, because the partner can revoke one key and lose nothing.
- Good, because the export hash anchors provenance.
- Bad, because the snapshot must be refreshed deliberately when the partner changes data.

### Confirmation

The key role is `Workspace Viewer` (or a custom read-only role); one dataset and one run are read successfully; the export hash and dataset version tag are recorded.

## Pros and Cons of the Options

### Option 1 — Viewer service key + snapshot

- Good, because it is least privilege and reproducible.
- Bad, because refresh is manual.

### Option 2 — Personal token

- Good, because it is quick.
- Bad, because it is tied to a person and usually broader than read.

### Option 3 — Live pull

- Good, because it is always current.
- Bad, because silent dataset drift invalidates baselines.

### Option 4 — Synthetic only

- Good, because there is no dependency.
- Bad, because it is weak evidence.

## More Information

**Evidence to attach**

- Key role and workspace recorded (never the secret).
- Read test output.
- Export SHA-256 and dataset version tag.
- PII-scrub report.
- Written revocation confirmation.

**Sources**

- [LangSmith RBAC](https://docs.langchain.com/langsmith/rbac)
- [LangSmith — Manage datasets](https://docs.langchain.com/langsmith/manage-datasets)
