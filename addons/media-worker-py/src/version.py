# SPDX-License-Identifier: LicenseRef-Proprietary
"""Single source of truth for the worker version.

The Node media worker carries its version in five places (package.json, the
lockfile, two /api/health payloads, WORKER_VERSION) after a partial bump missed
two of them (PRs #6881/#6895). This module is the Python equivalent: every
health payload and the package metadata read from here, and a CI gate greps
``pyproject.toml`` against it.

Keep this value in lockstep with ``pyproject.toml``'s ``project.version``.
"""

WORKER_VERSION = "0.1.0"

SERVICE_NAME = "nvoos-media-worker-py"
