#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary
#
# One-command reset for the local bridge bench (validation plan V0):
# tear the stack down (volumes included), bring it back, wait for the site,
# then seed the three acceptance identities and the Settings row.
#
#   bash scripts/bench-reset.sh                 # full reset (drops the volumes)
#   bash scripts/bench-reset.sh --keep-volume   # restart only; keeps the bench
#   bash scripts/bench-reset.sh --rotate        # regenerate the seed secret
#
# A full reset re-runs `bench init` and the app install, so it is slow (minutes)
# on the first boot after the volumes are dropped. The frontend bundle lives on
# the bind mount and is reused.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
COMPOSE="docker/bench-compose.yml"
SITE="${SITE:-localhost}"
ENV_FILE="$ROOT/.bench-seed.env"
FIXTURE_PORT="${NVOOS_FIXTURE_PORT:-4319}"

# Docker Desktop + Git Bash: keep /home/... arguments intact for the container.
export MSYS_NO_PATHCONV=1

KEEP_VOLUME=0
ROTATE=0
for arg in "$@"; do
	case "$arg" in
		--keep-volume) KEEP_VOLUME=1 ;;
		--rotate) ROTATE=1 ;;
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

if [ ! -f "$ENV_FILE" ] || [ "$ROTATE" = "1" ]; then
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

wait_for_site() {
	local tries="${1:-600}"
	local i=0
	until curl -fsS http://localhost:8090/api/method/ping >/dev/null 2>&1; do
		i=$((i + 1))
		if [ "$i" -ge "$tries" ]; then
			echo "site did not become ready after $((tries * 2))s; check: docker compose -f $COMPOSE logs bench" >&2
			exit 1
		fi
		if [ $((i % 15)) -eq 0 ]; then
			echo "waiting for the bench... $((i * 2))s"
		fi
		sleep 2
	done
}

if [ "$KEEP_VOLUME" = "1" ]; then
	echo "restarting the stack (volumes kept)"
	docker compose -f "$COMPOSE" up -d
else
	echo "resetting the stack (volumes dropped)"
	docker compose -f "$COMPOSE" down -v
	docker compose -f "$COMPOSE" up -d
fi

echo "waiting for the site..."
wait_for_site 900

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
	bench bash -lc "cd /home/frappe/frappe-bench && env/bin/python /workspace/examples/nvoos-frappe-bridge/scripts/bench-seed.py"

cat <<EOF

Bench ready.
  Site:    http://localhost:8090/nvoos  (Administrator / admin)
  Manager: ${NVOOS_MANAGER_LABEL:-nvoos-manager@example.test}
  User:    ${NVOOS_USER_LABEL:-nvoos-user@example.test}
  Nobody:  ${NVOOS_NOBODY_LABEL:-nvoos-nobody@example.test}
  Secrets: $ENV_FILE (gitignored)
  Target:  $NVOOS_SEED_BASE_URL  (start scripts/bench-acceptance.sh to run the fixture)

Next: bash scripts/bench-acceptance.sh
EOF
