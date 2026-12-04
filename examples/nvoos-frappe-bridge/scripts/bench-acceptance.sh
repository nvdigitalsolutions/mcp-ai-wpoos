#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary
#
# L2 acceptance run for the local bridge bench (validation plan V0/V2).
#
#   1. brings the compose stack up if it is not running (waits for the site)
#   2. generates .bench-seed.env on first use and seeds the site
#   3. starts the contract fixture inside the bench container with the seeded
#      credential, so the run can prove the credential never leaks
#   4. runs scripts/bench_acceptance.py in the bench virtualenv
#
#   bash scripts/bench-acceptance.sh             # seed + run
#   bash scripts/bench-acceptance.sh --no-seed   # reuse the current settings
#
# Exit code is the suite's: 0 only when every check passes. The fixture is left
# running for interactive use.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
COMPOSE="docker/bench-compose.yml"
SITE="${SITE:-localhost}"
ENV_FILE="$ROOT/.bench-seed.env"
FIXTURE_PORT="${NVOOS_FIXTURE_PORT:-4319}"

export MSYS_NO_PATHCONV=1

SEED=1
for arg in "$@"; do
	case "$arg" in
		--no-seed) SEED=0 ;;
		*) echo "unknown argument: $arg" >&2; exit 2 ;;
	esac
done

gen_hex() {
	if command -v openssl >/dev/null 2>&1; then
		openssl rand -hex 16
	else
		od -An -N16 -tx1 /dev/urandom | tr -d ' \n'
	fi
}

if [ ! -f "$ENV_FILE" ]; then
	printf 'NVOOS_SEED_PASSWORD=%s\nNVOOS_SEED_CREDENTIAL=nvoos-cred-%s\n' \
		"$(gen_hex)" "$(gen_hex)" > "$ENV_FILE"
	echo "wrote $ENV_FILE (gitignored)"
fi
set -a
# shellcheck disable=SC1090
. "$ENV_FILE"
set +a

export NVOOS_SEED_BASE_URL="${NVOOS_SEED_BASE_URL:-http://127.0.0.1:${FIXTURE_PORT}}"
export NVOOS_SEED_BACKEND="${NVOOS_SEED_BACKEND:-wordpress}"
export NVOOS_SEED_ASSISTANT_ID="${NVOOS_SEED_ASSISTANT_ID:-1}"
export NVOOS_SEED_TENANT_ID="${NVOOS_SEED_TENANT_ID:-}"

echo "starting the stack (idempotent)"
docker compose -f "$COMPOSE" up -d

echo "waiting for the site..."
i=0
until curl -fsS http://localhost:8090/api/method/ping >/dev/null 2>&1; do
	i=$((i + 1))
	if [ "$i" -ge 900 ]; then
		echo "site did not become ready; check: docker compose -f $COMPOSE logs bench" >&2
		exit 1
	fi
	if [ $((i % 15)) -eq 0 ]; then
		echo "waiting for the bench... $((i * 2))s"
	fi
	sleep 2
done

if [ "$SEED" = "1" ]; then
	echo "seeding identities and settings"
	docker compose -f "$COMPOSE" exec -T \
		-e SITES_PATH=/home/frappe/frappe-bench/sites \
		-e SITE="$SITE" \
		-e NVOOS_SEED_PASSWORD \
		-e NVOOS_SEED_CREDENTIAL \
		-e NVOOS_SEED_BASE_URL \
		-e NVOOS_SEED_BACKEND \
		-e NVOOS_SEED_ASSISTANT_ID \
		-e NVOOS_SEED_TENANT_ID \
		bench bash -lc "cd /home/frappe/frappe-bench && env/bin/python /workspace/examples/nvoos-frappe-bridge/scripts/bench-seed.py" >/dev/null
fi

echo "starting the contract fixture on 127.0.0.1:${FIXTURE_PORT} (container-local)"
docker compose -f "$COMPOSE" exec -T \
	-e NVOOS_SEED_CREDENTIAL \
	-e NVOOS_FIXTURE_PORT="$FIXTURE_PORT" \
	bench bash /workspace/examples/nvoos-frappe-bridge/scripts/bench-fixture.sh start

echo "running the acceptance suite"
docker compose -f "$COMPOSE" exec -T \
	-e SITES_PATH=/home/frappe/frappe-bench/sites \
	-e SITE="$SITE" \
	-e NVOOS_SEED_PASSWORD \
	-e NVOOS_SEED_CREDENTIAL \
	-e NVOOS_ACCEPTANCE_BASE=http://localhost:8000 \
	bench bash -lc "cd /home/frappe/frappe-bench && env/bin/python /workspace/examples/nvoos-frappe-bridge/scripts/bench_acceptance.py"
