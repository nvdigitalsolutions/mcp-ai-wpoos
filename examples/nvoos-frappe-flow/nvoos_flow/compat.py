"""Register the ``nvoos`` provider with LiteLLM.

Flow resolves providers through ``litellm.provider_list`` and instantiates
custom handlers from ``litellm.custom_provider_map``. Both are module-level
lists, so registration is guarded and idempotent: calling it on every migrate or
bench start must not add a second handler.
"""

from __future__ import annotations

import litellm

from .provider import NvoosLLM
from .utils import PROVIDER


def register_provider() -> NvoosLLM:
    """Append (or refresh) the NV oOS provider and return its handler."""

    handler = NvoosLLM()

    if PROVIDER not in litellm.provider_list:
        litellm.provider_list.append(PROVIDER)

    for entry in litellm.custom_provider_map:
        if entry.get("provider") == PROVIDER:
            entry["custom_handler"] = handler

            return handler

    litellm.custom_provider_map.append(
        {"provider": PROVIDER, "custom_handler": handler}
    )

    return handler
