"""NV oOS provider for Frappe Flow.

Flow routes every model call through LiteLLM. This package registers the
``nvoos`` provider, maps Flow's model selector onto the NV oOS OpenAI facade
(``/wp-json/mcp-ai/v1/openai/v1`` on WordPress, ``/api/v1/openai/v1`` on
Laravel), and converts the facade's OpenAI-shaped answers into LiteLLM response
objects.
"""

__version__ = "0.1.0"
