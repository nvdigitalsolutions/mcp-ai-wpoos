# NV oOS provider for Frappe Flow

Flow routes every model call through LiteLLM. This package registers `nvoos` as
a LiteLLM custom provider so a Flow model can select an NV oOS estate:

```
nvoos/<provider>/<model>     e.g. nvoos/openai/gpt-4.1
```

The handler forwards the OpenAI-shaped request to the estate's facade —
`/wp-json/mcp-ai/v1/openai/v1` on WordPress, `/api/v1/openai/v1` on Laravel —
so **Flow keeps the tool loop**: `tools` and `tool_choice` are forwarded, and
the provider's `tool_calls` come back unchanged. Streaming is forwarded frame
by frame, including the tool-call delta and `[DONE]`.

## Configuration

Two values, both resolvable per deployment:

| Setting | Env | Bench config key |
|---|---|---|
| Facade base URL (site root or the full `.../openai/v1`) | `NVOOS_BASE_URL` | `nvoos_base_url` |
| Assistant credential (`cred_…`) | `NVOOS_ASSISTANT_TOKEN` | `nvoos_assistant_token` |

Explicit arguments passed by LiteLLM win over both. The credential is sent as
`Authorization: Bearer …`; it must belong to an assistant on the target site.
Guest tokens are refused by the facade, and the model must exist in the
estate's catalogue (`nvoos/nope/x` → 404).

## Flow 0.1.28+ — native Custom provider (recommended)

Flow 0.1.28 registers its own endpoints; it does **not** read
`litellm.custom_provider_map`. Use the UI instead of this package:

1. Open `http://<bench>:8080/flow/` → **Connect a provider** →
   **Custom provider**.
2. **Base URL** — a URL the Flow server can reach (not your laptop's
   `localhost`):

   | Target | Base URL |
   |---|---|
   | WordPress | `https://<site>/wp-json/mcp-ai/v1/openai/v1` |
   | Laravel | `https://<site>/api/v1/openai/v1` |
   | Local WordPress from Docker | `http://host.docker.internal:8000/wp-json/mcp-ai/v1/openai/v1` |
   | Local Laravel from Docker | `http://host.docker.internal:8001/api/v1/openai/v1` |

3. **API key** — an assistant credential (`cred_<id>.<secret>`), or a Laravel
   personal access token. Flow probes `GET {base_url}/models` with
   `Authorization: Bearer …` (10 s); a 401 reads as a rejected key.
4. **Settings → Models → Add**: provider `custom_openai`, model id
   `nvoos/openai/gpt-4.1`. Flow stores
   `custom_openai/nvoos/openai/gpt-4.1`; LiteLLM strips the prefix, so the
   facade receives `{"model":"nvoos/openai/gpt-4.1"}`.
5. **Test connection** runs a 1-token completion with a 15 s timeout.

Prove the estate before Flow is pointed at it (no Flow, no dependencies):

```bash
python3 scripts/verify_facade.py --base-url https://site.example \
  --api-key-file /tmp/nvoos.token --json
```

The report covers `/models`, an unknown provider (`404 model_not_found`), a
completion, and a streamed turn ending in `[DONE]`. An estate with no provider
key is reported as **skip** with the facade's `missing_api_key`, not a failure.

## Use as a LiteLLM custom provider (older Flow builds)

```python
from nvoos_flow.compat import register_provider

register_provider()  # idempotent; call once per process

import litellm

answer = litellm.completion(
    model="nvoos/openai/gpt-4.1",
    messages=[{"role": "user", "content": "Weather in Kingston?"}],
    tools=[{
        "type": "function",
        "function": {
            "name": "get_weather",
            "parameters": {"type": "object", "properties": {"city": {"type": "string"}}},
        },
    }],
    api_base="https://site.example",
    api_key="cred_<id>.<secret>",
    custom_llm_provider="nvoos",
)
```

## Develop and test

```bash
python -m venv .venv
. .venv/bin/activate
pip install -e .
pytest                       # 11 tests, real LiteLLM + a local facade stub
```

The suite pins text/usage mapping, tool forwarding, tool-call mapping, the
streamed content + tool-call frames, the error mapping (`APIError` with the
facade's status), idempotent registration, LiteLLM's own routing to the
handler, and the verifier's pass/skip/fail/JSON/key-file behaviour.

## Older Flow builds (LiteLLM provider map)

Flow builds that resolve providers through `litellm.custom_provider_map`
(the path this package implements) need the app linked into the bench.

1. Link the package into the bench and install it:

   ```bash
   ln -s /path/to/mcp-ai-wpoos/examples/nvoos-frappe-flow apps/nvoos_flow
   ./env/bin/pip install -e apps/nvoos_flow
   ```

2. Configure the site (or set the env vars):

   ```bash
   bench --site site.example set-config nvoos_base_url https://site.example
   bench --site site.example set-config nvoos_assistant_token cred_<id>.<secret>
   ```

3. Register the provider from the app's `before_request` hook (F2b adds the
   `hooks.py` shell and the `bench nvoos-flow seed|status|verify` commands):

   ```python
   def before_request():
       from nvoos_flow.compat import register_provider
       register_provider()
   ```

4. Seed a Flow Provider (`nvoos`) and Flow Model rows whose `model_id` matches
   the selector (F2b). `bench nvoos-flow verify` will call `/models` and one
   completion as the acceptance check.

## Scope

- **Raw mode only.** The facade's assistant mode (`nvoos/assistant/<id>`) is
  F3; selecting it currently answers `assistant_mode_unavailable`.
- **Text, tools, usage, streaming.** Vision parts are rejected by the facade.
- **No secrets in code.** Both settings live in the site config or the
  environment, never in the app.
