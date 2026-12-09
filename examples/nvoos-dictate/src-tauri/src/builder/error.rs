// SPDX-License-Identifier: LicenseRef-Proprietary
//! Typed errors and their process exit codes.
//!
//! Exit codes are part of the CLI contract:
//! `0` success · `2` no data · `3` unsupported schema · `4` partial (skips)
//! · `5` provider unavailable/rejected · `6` remote not allowed · `1` other.

use crate::builder::model::Source;

#[derive(Debug, thiserror::Error)]
pub enum BuilderError {
    #[error("no {kind} store found")]
    NoStore { kind: Source },

    #[error("unsupported {kind} schema: {detail}")]
    UnsupportedSchema { kind: Source, detail: String },

    #[error("io error: {0}")]
    Io(#[from] std::io::Error),

    #[error("sqlite error: {0}")]
    Sqlite(#[from] rusqlite::Error),

    #[error("json error: {0}")]
    Json(#[from] serde_json::Error),

    #[error("zstd error: {0}")]
    Zstd(String),

    #[error("provider unavailable: {0}")]
    ProviderUnavailable(String),

    #[error("provider rejected the request: {0}")]
    ProviderRejected(String),

    #[error("remote providers require --allow-remote")]
    RemoteNotAllowed,

    /// The caller asked the run to stop before it finished. Produced by the
    /// GUI's cancel action, never by the CLI (a SIGINT kills the process).
    /// Nothing has been written when this is returned: the check happens
    /// before `write_artifacts`.
    #[error("cancelled")]
    Cancelled,

    #[error("invalid option: {0}")]
    InvalidOption(String),

    #[error("report output: {0}")]
    Output(String),
}

impl BuilderError {
    /// Stable exit code for scripting. `4` is a successful partial run and is
    /// produced by the CLI, not by this type.
    pub fn exit_code(&self) -> i32 {
        match self {
            BuilderError::NoStore { .. } => 2,
            BuilderError::UnsupportedSchema { .. } => 3,
            BuilderError::ProviderUnavailable(_) | BuilderError::ProviderRejected(_) => 5,
            BuilderError::RemoteNotAllowed => 6,
            _ => 1,
        }
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn exit_codes_are_stable() {
        assert_eq!(BuilderError::NoStore { kind: Source::Zed }.exit_code(), 2);
        assert_eq!(
            BuilderError::UnsupportedSchema {
                kind: Source::Zed,
                detail: "x".into(),
            }
            .exit_code(),
            3
        );
        assert_eq!(BuilderError::RemoteNotAllowed.exit_code(), 6);
        assert_eq!(
            BuilderError::ProviderUnavailable("down".into()).exit_code(),
            5
        );
        assert_eq!(BuilderError::Cancelled.exit_code(), 1);
    }
}
