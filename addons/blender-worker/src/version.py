# SPDX-License-Identifier: LicenseRef-Proprietary
"""Single source of truth for the Blender worker version.

Mirrors ``addons/media-worker-py/src/version.py``: every health payload reads
from here, and a CI gate greps ``pyproject.toml`` against it.
"""

WORKER_VERSION = "0.1.0"

SERVICE_NAME = "nvoos-blender-worker"
