#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary
#
# Start or stop the contract fixture *inside* the bench container.
#
# The bench image has no fuser/lsof; netstat is used to find a stale listener so
# a run never silently reuses a fixture started with an older token (which would
# turn a credential mismatch into a confusing 401).
#
#   NVOOS_SEED_CREDENTIAL=... bash scripts/bench-fixture.sh start
#   bash scripts/bench-fixture.sh stop
set -euo pipefail

PORT="${NVOOS_FIXTURE_PORT:-4319}"
TOKEN="${NVOOS_SEED_CREDENTIAL:-}"
PID_FILE="/tmp/nvoos-fixture.pid"
SERVER="/workspace/examples/nvoos-frappe-bridge/fixtures/nvoos-fixture/server.mjs"

stop_fixture() {
	if [ -f "$PID_FILE" ]; then
		local pid
		pid="$(cat "$PID_FILE" 2>/dev/null || true)"
		if [ -n "${pid:-}" ]; then
			kill "$pid" 2>/dev/null || true
		fi
		# A PID file written by another user (the compose service runs as root,
		# an interactive drill may not) is not removable; the port check below
		# is the real stop condition.
		rm -f "$PID_FILE" 2>/dev/null || true
	fi
	local pid
	pid="$(netstat -tlnp 2>/dev/null | awk -v p=":${PORT}\$" '$4 ~ p {split($7, a, "/"); print a[1]; exit}')"
	if [ -n "${pid:-}" ]; then
		kill "$pid" 2>/dev/null || true
	fi
	for _ in $(seq 1 10); do
		if ! curl -fsS "http://127.0.0.1:${PORT}/health" >/dev/null 2>&1; then
			break
		fi
		sleep 0.5
	done
}

case "${1:-start}" in
	stop)
		stop_fixture
		echo "fixture stopped"
		;;
	start)
		if [ -z "$TOKEN" ]; then
			echo "NVOOS_SEED_CREDENTIAL is required" >&2
			exit 2
		fi
		stop_fixture
		nohup node "$SERVER" --port "$PORT" --host 127.0.0.1 --token "$TOKEN" \
			>/tmp/nvoos-fixture.log 2>&1 &
		echo $! > "$PID_FILE"
		for _ in $(seq 1 20); do
			if curl -fsS "http://127.0.0.1:${PORT}/health" >/dev/null 2>&1; then
				# /health is unauthenticated: a stale instance started with an older
				# token would pass it. /__stats proves the token this run was given
				# is the token the listener accepts.
				if curl -fsS -H "Authorization: Bearer ${TOKEN}" \
					"http://127.0.0.1:${PORT}/__stats" >/dev/null 2>&1; then
					echo "fixture ready on 127.0.0.1:${PORT}"
					exit 0
				fi
				echo "fixture is serving a different token; an older instance still holds port ${PORT}" >&2
				cat /tmp/nvoos-fixture.log >&2 || true
				exit 1
			fi
			sleep 0.5
		done
		echo "fixture failed to start:" >&2
		cat /tmp/nvoos-fixture.log >&2 || true
		exit 1
		;;
	*)
		echo "usage: bench-fixture.sh [start|stop]" >&2
		exit 2
		;;
esac
