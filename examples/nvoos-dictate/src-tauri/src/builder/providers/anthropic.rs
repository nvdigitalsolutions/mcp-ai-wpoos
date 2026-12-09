// SPDX-License-Identifier: LicenseRef-Proprietary
//! Anthropic Messages request/response shaping.
//!
//! Anthropic is **not** OpenAI-compatible: it uses `x-api-key`, a required
//! `anthropic-version`, a required `max_tokens`, and `output_config.format`
//! for structured output. It therefore gets its own adapter.

use super::StructuredMode;
use crate::builder::error::BuilderError;
use serde_json::{json, Value};

/// Anthropic API version header. Pinned so a header change is deliberate.
pub const ANTHROPIC_VERSION: &str = "2026-10-21";

/// `{base}/messages`, with the trailing slash normalised.
pub fn messages_url(base: &str) -> String {
    format!("{}/messages", base.trim_end_matches('/'))
}

/// Build a non-streaming Messages body.
pub fn body(model: &str, system: &str, user: &str, schema: &Value, mode: StructuredMode) -> Value {
    let mut body = json!({
        "model": model,
        "max_tokens": 900,
        "system": system,
        "messages": [{"role": "user", "content": user}]
    });
    if mode == StructuredMode::JsonSchema {
        body["output_config"] = json!({
            "format": {"type": "json_schema", "schema": schema}
        });
    }
    body
}

/// Concatenate `text` blocks and reject refusal, truncation, and emptiness.
pub fn parse_response(body: &Value) -> Result<String, BuilderError> {
    if let Some(error) = body.get("error") {
        let message = error
            .get("message")
            .and_then(Value::as_str)
            .unwrap_or("provider error");
        return Err(BuilderError::ProviderRejected(message.to_string()));
    }

    match body.get("stop_reason").and_then(Value::as_str) {
        Some("max_tokens") => {
            return Err(BuilderError::ProviderRejected(
                "response was truncated (stop_reason = max_tokens)".into(),
            ))
        }
        Some("refusal") => return Err(BuilderError::ProviderRejected("model refused".into())),
        _ => {}
    }

    let blocks = body
        .get("content")
        .and_then(Value::as_array)
        .ok_or_else(|| BuilderError::ProviderRejected("response has no content".into()))?;

    let text: String = blocks
        .iter()
        .filter_map(|block| {
            if block.get("type").and_then(Value::as_str) == Some("text") {
                block.get("text").and_then(Value::as_str)
            } else {
                None
            }
        })
        .collect::<Vec<_>>()
        .join("");

    if text.trim().is_empty() {
        return Err(BuilderError::ProviderRejected(
            "response contains no text blocks".into(),
        ));
    }
    Ok(text)
}

#[cfg(test)]
mod tests {
    use super::*;

    fn schema() -> Value {
        json!({"type": "object"})
    }

    #[test]
    fn body_carries_the_required_fields() {
        let body = body(
            "claude-sonnet-4-6",
            "sys",
            "user",
            &schema(),
            StructuredMode::JsonSchema,
        );
        assert_eq!(body["max_tokens"], 900);
        assert_eq!(body["system"], "sys");
        assert_eq!(body["messages"][0]["role"], "user");
        assert_eq!(body["output_config"]["format"]["type"], "json_schema");
    }

    #[test]
    fn prompt_only_omits_output_config() {
        let body = body(
            "claude-sonnet-4-6",
            "s",
            "u",
            &schema(),
            StructuredMode::PromptOnly,
        );
        assert!(body.get("output_config").is_none());
    }

    #[test]
    fn concatenates_text_blocks() {
        let body = json!({"content":[{"type":"text","text":"a"},{"type":"thinking","thinking":"x"},{"type":"text","text":"b"}],"stop_reason":"end_turn"});
        assert_eq!(parse_response(&body).unwrap(), "ab");
    }

    #[test]
    fn truncation_and_empty_are_errors() {
        let truncated = json!({"content":[{"type":"text","text":"a"}],"stop_reason":"max_tokens"});
        assert!(parse_response(&truncated).is_err());

        let refusal = json!({"content":[],"stop_reason":"refusal"});
        assert!(parse_response(&refusal).is_err());

        let empty =
            json!({"content":[{"type":"thinking","thinking":"x"}],"stop_reason":"end_turn"});
        assert!(parse_response(&empty).is_err());
    }

    #[test]
    fn url_is_normalised() {
        assert_eq!(
            messages_url("https://api.anthropic.com/v1/"),
            "https://api.anthropic.com/v1/messages"
        );
    }
}
