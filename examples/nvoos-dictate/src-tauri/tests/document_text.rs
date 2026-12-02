// SPDX-License-Identifier: LicenseRef-Proprietary
//! Document pipeline integration tests (Proposal 109) — PDF open/extract
//! against the committed fixtures. Feature-gated on `document` (package
//! features flow to integration targets, so `cargo test --features document`
//! enables this file).
//!
//! Runtime requirement: `pdfium.dll` beside the test executable
//! (`target/debug/deps/`) — the binding searches the exe directory first.

#![cfg(feature = "document")]

use nvoos_dictate_lib::document::{hybrid, pdf};

fn fixture(name: &str) -> std::path::PathBuf {
    std::path::Path::new(env!("CARGO_MANIFEST_DIR"))
        .join("tests")
        .join("fixtures")
        .join(name)
}

#[test]
fn born_digital_pdf_extracts_text_layer() {
    let pdfium =
        pdf::bind_from_manifest_resources().expect("pdfium library in src-tauri/resources");
    let doc = pdf::open(&pdfium, &fixture("text-2page.pdf")).expect("open fixture");
    assert_eq!(doc.pages().len(), 2);
    for (i, page) in doc.pages().iter().enumerate() {
        let chars = pdf::extract_chars(&page).expect("extract chars");
        assert!(!chars.is_empty(), "page {i} extracted no chars");
        assert_eq!(
            hybrid::classify(&chars),
            hybrid::PageClass::Text,
            "page {i} should classify as text-layer"
        );
        let text = hybrid::chars_to_text(&chars, page.width().value);
        let expect = if i == 0 {
            "quick brown fox"
        } else {
            "Second page"
        };
        assert!(
            text.contains(expect),
            "page {i} text should reconstruct words, got: {text}"
        );
    }
}

#[test]
fn malformed_pdf_errors_cleanly_no_panic() {
    let pdfium =
        pdf::bind_from_manifest_resources().expect("pdfium library in src-tauri/resources");
    let err = pdf::open(&pdfium, &fixture("malformed.pdf")).unwrap_err();
    assert!(
        err.to_string().contains("could not open document"),
        "expected a clean open error, got: {err}"
    );
}

#[test]
fn encrypted_pdf_without_password_errors_cleanly() {
    let pdfium =
        pdf::bind_from_manifest_resources().expect("pdfium library in src-tauri/resources");
    let err = pdf::open(&pdfium, &fixture("encrypted.pdf")).unwrap_err();
    assert!(
        err.to_string().contains("password"),
        "expected a password error, got: {err}"
    );
}

#[test]
fn encrypted_pdf_opens_with_the_right_password() {
    // Validates the fixture generator's security-handler handshake (U/O
    // entries): the document must open with the right password. Note: the
    // generator's per-object stream encryption is known-good for the
    // error path but its stream *decryption* round-trip is not yet
    // verified — so this test asserts the open + page count only.
    let pdfium =
        pdf::bind_from_manifest_resources().expect("pdfium library in src-tauri/resources");
    let doc = pdfium
        .load_pdf_from_file(&fixture("encrypted.pdf"), Some("test"))
        .expect("password 'test' should decrypt the fixture");
    assert_eq!(doc.pages().len(), 2);
}

#[test]
fn missing_library_is_a_clean_error() {
    // A directory that cannot contain pdfium must map to the documented
    // error string, never a panic. The bindings are process-global, so if
    // another test already initialized them the documented behaviour is to
    // reuse them — accept that path too.
    let probe = std::env::temp_dir().join("nvoos-no-pdfium-here");
    std::fs::create_dir_all(&probe).ok();
    match pdf::bind_from_dirs(&[probe]) {
        Ok(_) => { /* process-global bindings reused (documented) */ }
        Err(e) => assert!(
            e.to_string().contains("pdfium library not found"),
            "unexpected error mapping: {e}"
        ),
    }
}
