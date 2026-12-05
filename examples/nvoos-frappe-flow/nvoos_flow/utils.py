"""Settings and selector helpers shared by the provider and the commands."""

from __future__ import annotations

import os
from dataclasses import dataclass

PROVIDER = "nvoos"


@dataclass(frozen=True)
class Settings:
    """The two values every call needs, resolved once per request."""

    base_url: str
    credential: str

    @property
    def chat_url(self) -> str:
        return self.base_url.rstrip("/") + "/chat/completions"

    @property
    def models_url(self) -> str:
        return self.base_url.rstrip("/") + "/models"


def resolve_settings(
    api_base: str | None = None,
    api_key: str | None = None,
) -> Settings:
    """Resolve the facade base URL and credential.

    Precedence: the explicit LiteLLM arguments, ``NVOOS_BASE_URL`` /
    ``NVOOS_ASSISTANT_TOKEN``, then the site config when this runs inside a
    bench. Reading ``frappe.conf`` is optional so the provider imports and tests
    outside a Frappe process.
    """

    base_url = (api_base or "").strip()
    credential = (api_key or "").strip()

    if not base_url:
        base_url = os.environ.get("NVOOS_BASE_URL", "").strip()

    if not credential:
        credential = os.environ.get("NVOOS_ASSISTANT_TOKEN", "").strip()

    try:
        import frappe  # type: ignore[import-not-found]

        conf = getattr(frappe, "conf", None) or {}
        base_url = base_url or str(conf.get("nvoos_base_url", "")).strip()
        credential = credential or str(conf.get("nvoos_assistant_token", "")).strip()
    except Exception:
        pass

    return Settings(base_url=_normalise_base_url(base_url), credential=credential)


def _normalise_base_url(value: str) -> str:
    """Accept either the site root or the full facade prefix."""

    base = value.rstrip("/")

    if not base:
        return ""

    if base.endswith("/openai/v1"):
        return base

    return base + "/openai/v1"


def selector(model: str) -> str:
    """Return the ``nvoos/...`` selector the facade expects.

    LiteLLM strips its own provider prefix before calling the handler, and Flow
    prefixes ``model_id`` with the provider name, so both ``openai/gpt-4.1`` and
    ``nvoos/openai/gpt-4.1`` can arrive here.
    """

    value = (model or "").strip()

    if value.startswith(PROVIDER + "/"):
        return value

    return f"{PROVIDER}/{value}"


def strip_selector(model: str) -> str:
    """Return the selector without the leading ``nvoos/``."""

    value = (model or "").strip()

    if value.startswith(PROVIDER + "/"):
        return value[len(PROVIDER) + 1 :]

    return value
