#!/usr/bin/env bash
# NV oOS Python worker sidecar — start/stop/status for the Hermes host.
#
# No Docker and no systemd user bus on this host, so the service runs as a
# nohup background process (the same pattern the Hermes WebUI extensions use
# for their sidecars). The token lives in ~/.hermes/.env as
# MEDIA_WORKER_PY_TOKEN (0600) — never in this script.
#
# Usage:  ./ctl.sh start|stop|status
set -euo pipefail

DIR="$(cd "$(dirname "$0")" && pwd)"
PORT="${PORT:-3200}"
BIND="${BIND:-127.0.0.1}"
PIDFILE="$DIR/.worker.pid"
LOG="${LOG:-$HOME/logs/media-worker-py.log}"

# Read ONLY our line from .env. Do NOT `source` the whole file — it contains
# unquoted URLs that the shell would try to execute.
token() {
  grep -m1 '^MEDIA_WORKER_PY_TOKEN=' "$HOME/.hermes/.env" 2>/dev/null | cut -d= -f2-
}

case "${1:-status}" in
  start)
    if [ -f "$PIDFILE" ] && kill -0 "$(cat "$PIDFILE")" 2>/dev/null; then
      echo "already running pid $(cat "$PIDFILE")"; exit 0
    fi
    T="$(token)"
    if [ -z "$T" ]; then echo "MEDIA_WORKER_PY_TOKEN missing in ~/.hermes/.env" >&2; exit 1; fi
    cd "$DIR"
    WORKER_API_TOKEN="$T" PORT="$PORT" AUTH_MODE=strict \
      nohup .venv/bin/uvicorn src.main:app --host "$BIND" --port "$PORT" >>"$LOG" 2>&1 &
    echo $! > "$PIDFILE"
    sleep 2
    curl -fsS -m 3 "http://$BIND:$PORT/api/health" >/dev/null && echo "started pid $(cat "$PIDFILE")"
    ;;
  stop)
    [ -f "$PIDFILE" ] && kill "$(cat "$PIDFILE")" 2>/dev/null || true
    rm -f "$PIDFILE"; echo stopped
    ;;
  status)
    [ -f "$PIDFILE" ] && kill -0 "$(cat "$PIDFILE")" 2>/dev/null && echo "running pid $(cat "$PIDFILE")" || echo stopped
    curl -fsS -m 3 "http://$BIND:$PORT/api/health" && echo || true
    ;;
  *)
    echo "usage: $0 start|stop|status" >&2; exit 2
    ;;
esac
