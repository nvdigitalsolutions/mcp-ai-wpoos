// SPDX-License-Identifier: LicenseRef-Proprietary
//! OpenAI-compatible request/response shaping (Ollama, LM Studio, OpenAI).
//!
//! No network here: the caller owns transport, which keeps the request shape
//! and the parser unit-testable without a server.

use super::StructuredMode;
use crate::builder::error::BuilderError;
use serde_json::{json, Value};

/// `{base}/chat/completions`, with the trailing slash normalised.
pub fn chat_url(base: &str) -> String {
    format!("{}/chat/completions", base.trim_end_matches('/'))
}

/// Build a non-streaming chat-completions body.
pub fn body(
    model: &str,
    system: &str,
    user: &str,
    schema: &Value,
    mode: StructuredMode,
    token_field: &str,
) -> Value {
    let mut body = json!({
        "model": model,
        "messages": [
            {"role": "system", "content": system},
            {"role": "user", "content": user}
        ],
        token_field: 900,
        "stream": false
    });
    match mode {
        StructuredMode::JsonSchema => {
            body["response_format"] = json!({
                "type": "json_schema",
                "json_schema": {
                    "name": "builder_narrative",
                    "strict": true,
                    "schema": schema
                }
            });
        }
        StructuredMode::JsonObject => {
            body["response_format"] = json!({"type": "json_object"});
        }
        StructuredMode::PromptOnly => {}
    }
    body
}

/// Extract the assistant text, handling refusal, truncation, and empty content.
pub fn parse_response(body: &Value) -> Result<String, BuilderError> {
    if let Some(error) = body.get("error") {
        let message = error
            .get("message")
            .and_then(Value::as_str)
            .unwrap_or("provider error");
        return Err(BuilderError::ProviderRejected(message.to_string()));
    }

    let choice = body
        .get("choices")
        .and_then(Value::as_array)
        .and_then(|choices| choices.first())
        .ok_or_else(|| BuilderError::ProviderRejected("response has no choices".into()))?;

    if let Some(refusal) = choice
        .get("message")
        .and_then(|m| m.get("refusal"))
        .and_then(Value::as_str)
    {
        return Err(BuilderError::ProviderRejected(format!(
            "model refused: {refusal}"
        )));
    }

    if choice.get("finish_reason").and_then(Value::as_str) == Some("length") {
        return Err(BuilderError::ProviderRejected(
            "response was truncated (finish_reason = length)".into(),
        ));
    }

    let content = choice
        .get("message")
        .and_then(|m| m.get("content"))
        .and_then(Value::as_str)
        .ok_or_else(|| BuilderError::ProviderRejected("response content is not a string".into()))?;

    if content.trim().is_empty() {
        return Err(BuilderError::ProviderRejected(
            "response content is empty".into(),
        ));
    }
    Ok(content.to_string())
}

#[cfg(test)]
mod tests {
    use super::*;

    fn schema() -> Value {
        json!({"type": "object", "properties": {"summary": {"type": "string"}}})
    }

    #[test]
    fn schema_mode_uses_the_documented_envelope() {
        let body = body(
            "llama3.2",
            "sys",
            "user",
            &schema(),
            StructuredMode::JsonSchema,
            "max_tokens",
        );
        assert_eq!(body["response_format"]["type"], "json_schema");
        assert_eq!(
            body["response_format"]["json_schema"]["name"],
            "builder_narrative"
        );
        assert_eq!(body["response_format"]["json_schema"]["strict"], true);
        assert_eq!(body["max_tokens"], 900);
        assert_eq!(body["stream"], false);
        assert_eq!(body["messages"][0]["role"], "system");
    }

    #[test]
    fn json_object_and_prompt_only_modes_are_distinct() {
        let object = body(
            "m",
            "s",
            "u",
            &schema(),
            StructuredMode::JsonObject,
            "max_tokens",
        );
        assert_eq!(object["response_format"]["type"], "json_object");
        assert!(object["response_format"].get("json_schema").is_none());

        let prompt = body(
            "m",
            "s",
            "u",
            &schema(),
            StructuredMode::PromptOnly,
            "max_completion_tokens",
        );
        assert!(prompt.get("response_format").is_none());
        assert_eq!(prompt["max_completion_tokens"], 900);
    }

    #[test]
    fn parses_a_normal_response() {
        let body = json!({"choices":[{"message":{"content":"{\"summary\":\"ok\"}"},"finish_reason":"stop"}]});
        assert_eq!(parse_response(&body).unwrap(), "{\"summary\":\"ok\"}");
    }

    #[test]
    fn refusal_and_truncation_are_errors() {
        let refusal =
            json!({"choices":[{"message":{"content":null,"refusal":"no"},"finish_reason":"stop"}]});
        assert!(parse_response(&refusal).is_err());

        let truncated = json!({"choices":[{"message":{"content":"{"},"finish_reason":"length"}]});
        assert!(parse_response(&truncated).is_err());

        let empty = json!({"choices":[{"message":{"content":"  "},"finish_reason":"stop"}]});
        assert!(parse_response(&empty).is_err());

        let error = json!({"error":{"message":"bad model"}});
        assert!(parse_response(&error).is_err());
    }
}
