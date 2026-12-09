# SPDX-License-Identifier: MIT
"""The LangGraph example stays importable without LangGraph installed.

If the example imported the framework at module scope, nobody could run its
``--trace-only`` helper, and the package's own test suite could not touch it. The
lazy import is a contract worth pinning, not a style preference.
"""

from __future__ import annotations

import importlib.util
import re
import sys
from pathlib import Path

import pytest

EXAMPLE = Path(__file__).resolve().parents[1] / "examples" / "langgraph-agent" / "agent.py"


def load_example():
    spec = importlib.util.spec_from_file_location("langgraph_agent_example", EXAMPLE)
    assert spec is not None and spec.loader is not None

    module = importlib.util.module_from_spec(spec)
    sys.modules.setdefault("langgraph_agent_example", module)
    spec.loader.exec_module(module)

    return module


def test_the_example_exists() -> None:
    assert EXAMPLE.is_file()


def test_it_imports_without_langgraph() -> None:
    module = load_example()

    assert callable(module.main)
    assert callable(module.build_graph)
    assert module.DEFAULT_TOOLS


def test_trace_only_prints_a_usable_trace_id(capsys: pytest.CaptureFixture[str]) -> None:
    module = load_example()

    exit_code = module.main(["--trace-only"])
    printed = capsys.readouterr().out.strip()

    assert exit_code == 0
    assert re.fullmatch(r"[0-9a-f]{32}", printed)
    assert printed != "0" * 32


def test_a_missing_endpoint_is_reported_rather_than_guessed(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    module = load_example()

    for name in ("MCP_ISSUER", "MCP_TOKEN_ENDPOINT", "MCP_CLIENT_ID", "MCP_ENDPOINT"):
        monkeypatch.delenv(name, raising=False)

    with pytest.raises(SystemExit) as caught:
        module.provider_from_env()

    assert "MCP_ISSUER" in str(caught.value)
