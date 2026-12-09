# Verification module skeleton

Importable, **no** `@frappe.whitelist`, run with
`bench --site <site> execute <app>.verify.v1_matrix`. Every check prints one
prefixed JSON line so a shell can grep the evidence.

```python
# <app>/verify.py
from __future__ import annotations

import hashlib
import json
import re

import frappe

SETTINGS = "<App> Settings"
MANAGER, USER, NOBODY = (
    "v1-manager@example.test",
    "v1-user@example.test",
    "v1-nobody@example.test",
)
DOCTYPES = (SETTINGS, "<App> Audit", "<App> Health")
MASK = re.compile(r"^\**$")


def _emit(prefix: str, payload) -> None:
    print(prefix, json.dumps(payload, sort_keys=True, default=str))


def _ensure_user(email: str, roles: list[str]) -> None:
    if frappe.db.exists("User", email):
        doc = frappe.get_doc("User", email)
    else:
        doc = frappe.get_doc(
            {
                "doctype": "User",
                "email": email,
                "first_name": email.split("@")[0],
                "send_welcome_email": 0,
                "user_type": "System User",
                "enabled": 1,
            }
        )
        doc.insert()
        # Saving the in-memory doc right after its own insert trips
        # check_if_latest; commit and re-read.
        frappe.db.commit()
        doc = frappe.get_doc("User", email)

    # add_roles/remove_roles save on every call and the next save raises
    # TimestampMismatchError; replace the child table in one save.
    doc.set("roles", [{"role": role} for role in sorted(set(roles))])
    doc.enabled = 1
    doc.save()
```

## Permission matrix

```python
def _permission_matrix() -> dict:
    from <app> import api

    def chat() -> bool:
        try:
            api._require_user()
            return True
        except frappe.PermissionError:
            return False

    expected = {
        "manager": {"settings_read": True, "settings_write": True, "health_read": True,
                    "audit_read": True, "chat": True},
        "user": {"settings_read": False, "settings_write": False, "health_read": False,
                 "audit_read": False, "chat": True},
        "nobody": {"settings_read": False, "settings_write": False, "health_read": False,
                   "audit_read": False, "chat": False},
    }
    observed = {}
    try:
        for key, email in {"manager": MANAGER, "user": USER, "nobody": NOBODY}.items():
            frappe.set_user(email)
            observed[key] = {
                "settings_read": bool(frappe.has_permission(SETTINGS, "read")),
                "settings_write": bool(frappe.has_permission(SETTINGS, "write")),
                "health_read": bool(frappe.has_permission("<App> Health", "read")),
                "audit_read": bool(frappe.has_permission("<App> Audit", "read")),
                "chat": chat(),
            }
    finally:
        frappe.set_user("Administrator")
    return {"observed": observed, "expected": expected, "as_expected": observed == expected}
```

## Settings validation matrix

Include a **valid control** that must be accepted; otherwise a matrix that
rejects everything looks like a pass.

```python
def _validation_matrix() -> dict:
    original_dev = bool(frappe.conf.get("developer_mode"))

    def attempt(label: str, expect_reject: bool = True, **changes) -> dict:
        doc = frappe.get_single(SETTINGS)
        for field, value in changes.items():
            setattr(doc, field, value)
        try:
            doc.save()
            message = "ACCEPTED"
        except Exception as error:            # noqa: BLE001 - message is the evidence
            message = str(error).splitlines()[0][:140]
        frappe.db.rollback()
        frappe.clear_document_cache(SETTINGS, SETTINGS)
        return {"case": label, "message": message, "saved": message == "ACCEPTED",
                "ok": (message == "ACCEPTED") != expect_reject}

    cases = []
    try:
        frappe.conf.developer_mode = 0
        cases.append(attempt("http_outside_developer_mode", base_url="http://x.example"))
    finally:
        frappe.conf.developer_mode = original_dev
    cases += [
        attempt("missing_base_url", base_url=""),
        attempt("userinfo_in_url", base_url="https://u:p@x.example"),
        attempt("fragment_in_url", base_url="https://x.example/a#f"),
        attempt("non_numeric_assistant", assistant_id="abc"),
        attempt("invalid_backend", backend="bogus"),
        attempt("valid_control", expect_reject=False, base_url="https://x.example",
                assistant_id="1", backend="wordpress"),
    ]
    return {"cases": cases, "all_ok": all(case["ok"] for case in cases)}
```

## Credential at rest

The invariant is **plaintext identity**, not hash identity: Fernet uses a random
IV, so a real save rotates the ciphertext. Frappe treats any all-asterisk value
as a dummy and never encrypts it.

```python
def _secret_matrix() -> dict:
    before = frappe.get_single(SETTINGS).get_password("credential", raise_exception=False)
    if not before:
        return {"error": "seed the site first"}

    doc = frappe.get_single(SETTINGS)
    doc.credential = None                 # the Desk sends empty when untouched
    doc.save()
    frappe.db.commit()
    after_blank = frappe.get_single(SETTINGS).get_password("credential",
                                                           raise_exception=False)

    doc = frappe.get_single(SETTINGS)
    doc.credential = "*" * len(before)    # the Desk re-submits the mask
    doc.save()
    frappe.db.commit()
    after_mask = frappe.get_single(SETTINGS).get_password("credential",
                                                          raise_exception=False)

    single = frappe.db.sql(
        "SELECT value FROM `tabSingles` WHERE doctype=%s AND field='credential'", (SETTINGS,)
    )
    value = str(single[0][0] or "") if single else ""
    auth = frappe.db.sql(
        "SELECT password FROM `__Auth` WHERE doctype=%s AND name=%s AND fieldname='credential'",
        (SETTINGS, SETTINGS),
    )
    row = str(auth[0][0] or "") if auth else ""
    return {
        "blank_preserves_plaintext": after_blank == before,
        "mask_preserves_plaintext": after_mask == before,
        "single_is_mask": bool(MASK.fullmatch(value)),
        "auth_is_plaintext": row == before,
        "auth_looks_encrypted": row.startswith("gAAAA"),
        "ok": after_blank == before and after_mask == before
              and bool(MASK.fullmatch(value)) and bool(row) and row != before,
    }
```

Then scan a real backup for the seeded credential:

```sh
bench --site <site> backup
f=$(ls -t sites/<site>/private/backups/*-database.sql.gz | head -1)
zcat "$f" | grep -c -F "$SEEDED_CREDENTIAL"   # must be 0
```

## Cache hit/miss

Needs the upstream fixture to expose an authenticated counter, e.g.
`GET /__stats` behind the same bearer token.

```python
def _cache_matrix() -> dict:
    import requests

    from <app>.<pkg> import cache
    from <app>.<pkg>.client import Client

    settings = frappe.get_single(SETTINGS)
    base = str(settings.base_url).rstrip("/")
    headers = {"Authorization": f"Bearer {settings.get_password('credential')}"}

    def stats() -> dict:
        response = requests.get(f"{base}/__stats", headers=headers, timeout=5)
        response.raise_for_status()
        return response.json()

    try:
        before = stats()
    except Exception as error:  # not the fixture target is a skip, not a failure
        return {"skipped": True, "reason": type(error).__name__}

    client = Client(settings=settings)
    cache.clear()
    client.features(use_cache=True)
    first = stats()
    client.features(use_cache=True)
    second = stats()
    cache.clear()
    client.features(use_cache=True)
    third = stats()

    miss = first["features"] - before["features"]
    hit = second["features"] - first["features"]
    again = third["features"] - second["features"]
    return {"miss": miss, "cached": hit, "miss_again": again,
            "ok": miss == 1 and hit == 0 and again == 1}
```

## Scheduler stability

```python
def _scheduler_matrix() -> dict:
    from <app>.<pkg> import tasks

    def snap() -> dict:
        doc = frappe.get_single("<App> Health")
        return {"status": doc.status, "endpoint_true": int(doc.endpoint_true or 0),
                "endpoint_false": int(doc.endpoint_false or 0), "gaps": doc.gaps or "",
                "assistants_count": int(doc.assistants_count or 0),
                "last_checked_at": str(doc.last_checked_at or ""),
                "audit_rows": frappe.db.count("<App> Audit")}

    def stable(a: dict, b: dict) -> bool:
        strip = lambda d: {k: v for k, v in d.items() if k != "last_checked_at"}  # noqa: E731
        return strip(a) == strip(b)

    tasks.refresh_features()
    r1 = snap()
    tasks.refresh_features()
    r2 = snap()
    tasks.check_health()
    h1 = snap()
    tasks.check_health()
    h2 = snap()
    return {"refresh_stable": stable(r1, r2), "health_stable": stable(h1, h2),
            "ok": stable(r1, r2) and stable(h1, h2), "health": h1}
```

## Audit + API-path chat (rotation drills)

```python
def v6_audit(limit: int = 5) -> None:
    rows = frappe.db.sql(
        """SELECT name, creation, action, outcome, user, http_status
           FROM `tab<App> Audit` ORDER BY creation DESC LIMIT %s""",
        (int(limit),), as_dict=True,
    )
    _emit("V6AUDIT", {"total": frappe.db.count("<App> Audit"), "rows": rows})


def v6_chat(message: str = "rotation probe") -> None:
    from <app> import api

    payload = api.chat(message=message)          # whitelisted path -> writes audit
    payload = payload if isinstance(payload, dict) else {}
    error = payload.get("error") if isinstance(payload.get("error"), dict) else {}
    data = payload.get("data") if isinstance(payload.get("data"), dict) else {}
    _emit("V6CHAT", {"success": bool(payload.get("success")),
                     "code": error.get("code"), "has_reply": bool(data.get("reply"))})
    v6_audit(limit=3)
```
