# ── NV oOS Python worker sidecar — Design Stack ────────────────
# Proposal 221. Tier 1 (pure-Python core): no torch, no GPU, no weights.
#
# Base is python:3.13-slim (glibc) — NOT Alpine. torch/ONNX wheels target
# glibc/manylinux; Alpine breaks them when the optional tiers land.
#
# Build:  docker build -t media-worker-py .
#         or:  docker compose build media-worker-py

# ── Builder stage ────────────────────────────────────────────
FROM python:3.13-slim AS builder

# uv for locked, reproducible installs; never downloaded at runtime in the
# final stage, and never a surprising Python version.
ENV UV_PYTHON_DOWNLOADS=never
ENV UV_COMPILE_BYTECODE=1
ENV UV_LINK_MODE=copy

RUN pip install --no-cache-dir uv==0.5.11

WORKDIR /app

COPY pyproject.toml uv.lock ./
COPY README.md LICENSE ./

# Optional extra: `--build-arg UV_EXTRA=transcribe` installs the transcription
# tier (faster-whisper, ~+450 MB). Empty by default — the default image has no
# model/torch stack (Proposal 221 D-5).
ARG UV_EXTRA=

# Install runtime deps into /app/.venv (no dev deps, no editable install).
RUN uv sync --locked --no-dev --no-editable \
    ${UV_EXTRA:+--extra ${UV_EXTRA}}

COPY src/ ./src/

# ── Final stage ──────────────────────────────────────────────
FROM python:3.13-slim AS runtime

# Non-root user.
RUN useradd --create-home --uid 10001 worker

WORKDIR /app

# Copy only the resolved virtualenv + source from the builder.
COPY --from=builder /app/.venv /app/.venv
COPY --from=builder /app/src /app/src

ENV PATH="/app/.venv/bin:$PATH"
ENV PYTHONUNBUFFERED=1

# Scratch is ephemeral by design (Velocity deploy wipes non-repo files).
RUN mkdir -p /tmp/worker && chown worker:worker /tmp/worker

USER worker

EXPOSE 3200

HEALTHCHECK --interval=30s --timeout=3s --start-period=10s --retries=3 \
  CMD python -c "import urllib.request,sys; sys.exit(0 if urllib.request.urlopen('http://127.0.0.1:3200/api/health',timeout=2).status==200 else 1)"

# Bind 0.0.0.0 *inside* the container so sibling containers on the private
# network (the Node worker) can reach it. The container publishes NO public
# port (D-9): do not add `-p 3200:3200` on a public host; expose the service
# on the private compose network only. The Node worker is the only public edge.
CMD ["uvicorn", "src.main:app", "--host", "0.0.0.0", "--port", "3200"]
