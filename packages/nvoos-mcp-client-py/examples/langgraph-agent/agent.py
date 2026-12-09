# SPDX-License-Identifier: MIT
"""A LangGraph agent that calls two MCP tools with one trace id.

The point of the example is not the graph — it is the join. Every call carries a
W3C ``traceparent`` built from one trace id, and the NV oOS audit recorder stores
that id on the event, so the row in the audit export and the line in this log can
be matched without guessing timestamps.

Run it against a real endpoint:

    pip install -r requirements.txt
    export MCP_ENDPOINT=https://client.example.test/wp-json/mcp-ai/v1/mcp
    export MCP_ISSUER=https://idp.example.test/
    export MCP_TOKEN_ENDPOINT=https://idp.example.test/oauth/token
    export MCP_CLIENT_ID=pilot-agent
    export MCP_CLIENT_SECRET=...
    python agent.py

Then verify the join:

    python agent.py --trace-only      # print the trace id and exit
    wp mcp-ai audit tail --trace-id <id>

The example calls ``tokens_get`` and ``attributes_list`` because both are safe
and read-only. Point it at ``db_select`` once the tenant column exists.
"""

from __future__ import annotations

import os
import sys
from dataclasses import dataclass, field
from typing import Any, TypedDict

from nvoos_mcp_client import (
    McpAuthError,
    TokenProvider,
    create_mcp_client,
    new_trace_id,
)

DEFAULT_TOOLS = ("tokens_get", "attributes_list")


class AgentState(TypedDict, total=False):
    """Graph state: the trace id and whatever the tools returned."""

    trace_id: str
    results: list[dict[str, Any]]
    errors: list[str]


@dataclass
class PilotAgent:
    """Holds the credential provider and the configured client."""

    tokens: TokenProvider
    endpoint: str
    tools: tuple[str, ...] = DEFAULT_TOOLS
    trace_id: str = field(default_factory=new_trace_id)

    def _client(self):
        """Build a client carrying this run's trace id."""
        return create_mcp_client(
            endpoint=self.endpoint,
            headers=self.tokens.headers(),
            trace_id=self.trace_id,
        )

    def call(self, tool: str, args: dict[str, Any] | None = None) -> Any:
        """Call one tool, refreshing the token once if the server says 401.

        A 401 is the one failure worth retrying here: the token may simply have
        been revoked, and the second attempt uses a fresh credential rather than
        the one that was refused.
        """
        try:
            return self._client().call_tool(tool, args or {})
        except McpAuthError:
            self.tokens.invalidate()

            return self._client().call_tool(tool, args or {})


def build_graph(agent: PilotAgent):
    """Compile a one-node graph.

    LangGraph is imported here rather than at module scope so this file, and the
    tests that import it, work without the optional dependency installed.
    """
    from langgraph.graph import END, StateGraph

    def call_tools(state: AgentState) -> AgentState:
        results: list[dict[str, Any]] = []
        errors: list[str] = []

        for tool in agent.tools:
            try:
                results.append({"tool": tool, "value": agent.call(tool)})
            except Exception as error:  # noqa: BLE001 - the example reports, it does not hide
                errors.append(f"{tool}: {type(error).__name__}: {error}")

        return {"trace_id": agent.trace_id, "results": results, "errors": errors}

    graph = StateGraph(AgentState)
    graph.add_node("call_tools", call_tools)
    graph.set_entry_point("call_tools")
    graph.add_edge("call_tools", END)

    return graph.compile()


def provider_from_env() -> TokenProvider:
    """Read the facts the token provider needs. Fail loudly if any is missing."""

    required = ("MCP_ISSUER", "MCP_TOKEN_ENDPOINT", "MCP_CLIENT_ID", "MCP_ENDPOINT")
    missing = [name for name in required if not os.environ.get(name)]

    if missing:
        raise SystemExit("set " + ", ".join(missing))

    return TokenProvider(
        issuer=os.environ["MCP_ISSUER"],
        token_endpoint=os.environ["MCP_TOKEN_ENDPOINT"],
        client_id=os.environ["MCP_CLIENT_ID"],
        client_secret=os.environ.get("MCP_CLIENT_SECRET"),
        resource=os.environ["MCP_ENDPOINT"],
        scope=os.environ.get("MCP_SCOPE"),
    )


def main(argv: list[str]) -> int:
    """Run the graph, or print the trace id and stop."""
    trace_id = new_trace_id()

    if "--trace-only" in argv:
        print(trace_id)

        return 0

    agent = PilotAgent(
        tokens=provider_from_env(),
        endpoint=os.environ["MCP_ENDPOINT"],
        trace_id=trace_id,
    )

    # Printed before the work, so a failed run still has a joinable id.
    print(f"trace_id={agent.trace_id}")

    final = build_graph(agent).invoke({})

    for entry in final.get("results", []):
        print(f"{entry['tool']}: ok")

    for error in final.get("errors", []):
        print(error, file=sys.stderr)

    return 1 if final.get("errors") else 0


if __name__ == "__main__":
    raise SystemExit(main(sys.argv[1:]))
