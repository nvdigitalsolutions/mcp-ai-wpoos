"""The Flow-facing verifier: pass, skip and fail against the facade stub."""

from __future__ import annotations

import json

from scripts.verify_facade import main

from .conftest import base_url

KEY = "cred_test.secret"


def test_verifier_passes_for_a_conforming_estate(facade, capsys):
    code = main(["--base-url", base_url(facade), "--api-key", KEY])
    output = capsys.readouterr().out

    assert code == 0
    assert "[PASS] models:" in output
    assert "[PASS] unknown model: 404 model_not_found" in output
    assert "[PASS] completion:" in output
    assert "[PASS] stream:" in output
    assert "0 failed" in output


def test_verifier_skips_a_completion_without_a_provider_key(facade, capsys):
    facade.mode = "unconfigured"

    code = main(["--base-url", base_url(facade), "--api-key", KEY])
    output = capsys.readouterr().out

    assert code == 0
    assert "[PASS] unknown model:" in output
    assert "[SKIP] completion: missing_api_key" in output
    assert "[SKIP] stream: missing_api_key" in output


def test_verifier_fails_for_a_rejected_credential(facade, capsys):
    facade.mode = "unauthorized"

    code = main(["--base-url", base_url(facade), "--api-key", KEY])
    output = capsys.readouterr().out

    assert code == 1
    assert "[FAIL] models: HTTP 401" in output


def test_verifier_emits_a_json_report(facade, capsys):
    code = main(["--base-url", base_url(facade), "--api-key", KEY, "--json"])
    report = json.loads(capsys.readouterr().out)

    assert code == 0
    assert report["credential"] == "present"
    assert report["summary"]["failed"] == 0
    assert {check["name"] for check in report["checks"]} == {
        "models",
        "unknown model",
        "completion",
        "stream",
    }


def test_verifier_reads_the_key_from_a_file(facade, tmp_path, capsys):
    key_file = tmp_path / "token"
    key_file.write_text(KEY + "\n", encoding="utf-8")

    code = main(["--base-url", base_url(facade), "--api-key-file", str(key_file)])
    output = capsys.readouterr().out

    assert code == 0
    assert "Credential: present" in output
