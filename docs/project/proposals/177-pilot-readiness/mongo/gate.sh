#!/usr/bin/env bash
#
# Gate runner for the synthetic MongoDB fixture (Proposal 177, PD-11 / M5).
#
# Proves what can be proven without partner access:
#   - the tenant view isolates by tenant (M5-2);
#   - a per-tenant user can read the view but not the source collection (M5-2);
#   - the view rejects writes (M5-4);
#   - the tenant query uses the index (M5-2 / indexCheck);
#   - the official server starts read-only, with server-side JS, export,
#     connect, telemetry, and disk logging off (M5-1).
#
# What it cannot prove: the partner's real view/role names, the MCP App
# bridge with PD-2 claims, or the three demo questions.
#
# Usage:
#   ./gate.sh                     # fixture + official server dry-run
#   ./gate.sh --route=native      # fixture + native Mongo tests (when built)
#   ./gate.sh --route=both
#   ./gate.sh --strict            # skips count as failures
#   ./gate.sh --down              # stop the fixture and delete its volume
#
set -u

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR" || exit 2

CONTAINER="nvoos-mongo-fixture"
DB="pilot"
ROUTE="official"
STRICT=0
DOWN=0

usage() {
	cat <<'EOF'
Usage: ./gate.sh [--route=official|native|both] [--strict] [--down]

  --route=official  Run the official MongoDB MCP server dry-run (default).
  --route=native    Run the native mongo_* tests when they exist.
  --route=both      Run both routes.
  --strict          Treat skipped gates as failures.
  --down            Stop the fixture and delete its data volume.
EOF
}

for arg in "$@"; do
	case "$arg" in
		--route=official) ROUTE="official" ;;
		--route=native) ROUTE="native" ;;
		--route=both) ROUTE="both" ;;
		--strict) STRICT=1 ;;
		--down) DOWN=1 ;;
		-h|--help) usage; exit 0 ;;
		*)
			echo "Unknown argument: $arg" >&2
			usage >&2
			exit 2
			;;
	esac
done

PASS=0
FAIL=0
SKIP=0

ok() { printf 'PASS  %s\n' "$1"; PASS=$((PASS + 1)); }
bad() { printf 'FAIL  %s\n' "$1"; FAIL=$((FAIL + 1)); }
skp() { printf 'SKIP  %s\n' "$1"; SKIP=$((SKIP + 1)); }

compose() {
	if docker compose version >/dev/null 2>&1; then
		docker compose "$@"
	else
		docker-compose "$@"
	fi
}

if [ "$DOWN" = "1" ]; then
	compose down -v
	exit 0
fi

if ! command -v docker >/dev/null 2>&1; then
	echo "docker is required for the fixture gates." >&2
	exit 2
fi

echo "== MongoDB fixture gate (PD-11 / M5) =="
echo "route: $ROUTE"
echo

if ! compose up -d --wait >/dev/null 2>&1; then
	echo "The fixture failed to start. Recent logs:" >&2
	compose logs --tail=80 mongo >&2 || true
	exit 2
fi

root_eval() {
	docker exec "$CONTAINER" mongosh --quiet \
		"mongodb://root:fixture-root-only@localhost:27017/admin" --eval "$1" 2>/dev/null
}

user_eval() {
	docker exec "$CONTAINER" mongosh --quiet \
		"mongodb://$1:$2@localhost:27017/$DB" --eval "$3" 2>/dev/null
}

expect_eq() {
	if [ "$2" = "$3" ]; then ok "$1"; else bad "$1 (expected '$2', got '$3')"; fi
}

expect_contains() {
	case "$3" in
		*"$2"*) ok "$1" ;;
		*) bad "$1 (missing '$2' in '$3')" ;;
	esac
}

expect_denied() {
	case "$2" in
		DENIED*) ok "$1 ($2)" ;;
		*) bad "$1 (expected a denial, got '$2')" ;;
	esac
}

READY=""
for _ in 1 2 3 4 5 6 7 8 9 10 11 12 13 14 15; do
	READY=$(root_eval 'db.getSiblingDB("pilot").getCollectionNames().includes("orders_acme")' || true)
	[ "$READY" = "true" ] && break
	sleep 2
done

if [ "$READY" != "true" ]; then
	bad "fixture: orders_acme view exists"
	compose logs --tail=80 mongo >&2 || true
else
	expect_eq "seed: 12 orders" "12" "$(root_eval 'db.getSiblingDB("pilot").orders.countDocuments({})')"
	expect_eq "seed: 6 acme orders" "6" "$(root_eval 'db.getSiblingDB("pilot").orders.countDocuments({tenant_id:"acme"})')"
	expect_eq "seed: 6 globex orders" "6" "$(root_eval 'db.getSiblingDB("pilot").orders.countDocuments({tenant_id:"globex"})')"

	expect_eq "M5-2: acme user reads 6 rows from its view" "6" "$(user_eval tenant_acme fixture-acme-only 'db.orders_acme.countDocuments({})')"
	expect_eq "M5-2: acme view contains no other tenant" "0" "$(user_eval tenant_acme fixture-acme-only 'db.orders_acme.countDocuments({tenant_id:{$ne:"acme"}})')"
	expect_eq "M5-2: cross-tenant filter on the acme view returns 0" "0" "$(user_eval tenant_acme fixture-acme-only 'db.orders_acme.countDocuments({tenant_id:"globex"})')"

	expect_denied "M5-2: acme user cannot read the source collection" "$(user_eval tenant_acme fixture-acme-only 'try { db.orders.findOne(); print("ALLOWED") } catch (e) { print("DENIED:" + e.code) }')"
	expect_denied "M5-2: acme user cannot read the globex view" "$(user_eval tenant_acme fixture-acme-only 'try { db.orders_globex.findOne(); print("ALLOWED") } catch (e) { print("DENIED:" + e.code) }')"

	expect_denied "M5-4: insert on the view is denied" "$(user_eval tenant_acme fixture-acme-only 'try { db.orders_acme.insertOne({tenant_id:"acme", order_id:"X"}); print("ALLOWED") } catch (e) { print("DENIED:" + e.code) }')"
	expect_denied "M5-4: update on the view is denied" "$(user_eval tenant_acme fixture-acme-only 'try { db.orders_acme.updateOne({}, {$set:{status:"x"}}); print("ALLOWED") } catch (e) { print("DENIED:" + e.code) }')"
	expect_denied "M5-4: delete on the view is denied" "$(user_eval tenant_acme fixture-acme-only 'try { db.orders_acme.deleteOne({}); print("ALLOWED") } catch (e) { print("DENIED:" + e.code) }')"

	PLAN=$(root_eval 'print(JSON.stringify(db.getSiblingDB("pilot").orders_acme.find({tenant_id:"acme", status:"open"}).explain("executionStats").queryPlanner.winningPlan))')
	expect_contains "M5-2: the tenant query uses an index" "IXSCAN" "$PLAN"
	expect_eq "M5-2: the tenant query examines at most 6 documents" "true" "$(root_eval 'db.getSiblingDB("pilot").orders_acme.find({tenant_id:"acme", status:"open"}).explain("executionStats").executionStats.totalDocsExamined <= 6')"
fi

if [ "$ROUTE" = "official" ] || [ "$ROUTE" = "both" ]; then
	if ! command -v npx >/dev/null 2>&1; then
		skp "M5-1: official server dry-run (npx not found)"
	else
		OUT=$(
			# Pin the server version: PD-11 evidence must be reproducible. Bump deliberately.
			MDB_MCP_READ_ONLY=true \
			MDB_MCP_INDEX_CHECK=true \
			MDB_MCP_DISABLE_SERVER_SIDE_JS=true \
			MDB_MCP_TELEMETRY=disabled \
			MDB_MCP_LOGGERS=stderr \
			MDB_MCP_DISABLED_TOOLS=create,update,delete,atlas,export,mongodb-logs,connect \
			MDB_MCP_TIMEOUT_MS=5000 \
			MDB_MCP_MAX_DOCUMENTS_PER_QUERY=100 \
			MDB_MCP_ALLOW_REQUEST_OVERRIDES=false \
			npx -y mongodb-mcp-server@3.4.0 --dryRun 2>&1
		) || true

		if printf '%s' "$OUT" | grep -Fq 'Configuration:'; then
			printf '%s' "$OUT" | grep -Fq '"readOnly": true' && ok "M5-1: readOnly is on" || bad "M5-1: readOnly is not on"
			printf '%s' "$OUT" | grep -Fq '"indexCheck": true' && ok "M5-1: indexCheck is on" || bad "M5-1: indexCheck is not on"
			printf '%s' "$OUT" | grep -Fq '"disableServerSideJs": true' && ok "M5-1: server-side JavaScript is disabled" || bad "M5-1: server-side JavaScript is not disabled"
			printf '%s' "$OUT" | grep -Fq '"telemetry": "disabled"' && ok "M5-1: telemetry is disabled" || bad "M5-1: telemetry is not disabled"
			printf '%s' "$OUT" | grep -Fq '"allowRequestOverrides": false' && ok "M5-1: request overrides are prohibited" || bad "M5-1: request overrides are allowed"
			printf '%s' "$OUT" | grep -Fq '"maxDocumentsPerQuery": 100' && ok "M5-1: document cap is 100" || bad "M5-1: document cap is not 100"
			printf '%s' "$OUT" | grep -Fq '"timeoutMs": 5000' && ok "M5-1: timeout is 5000 ms" || bad "M5-1: timeout is not 5000 ms"

			LOGGERS=$(printf '%s\n' "$OUT" | grep -A3 '"loggers": \[' | tr -d ' \n')
			case "$LOGGERS" in
				*'"stderr"'*) ok "M5-1: logs go to stderr" ;;
				*) bad "M5-1: logs do not go to stderr" ;;
			esac
			case "$LOGGERS" in
				*'"disk"'*) bad "M5-1: logs are written to disk" ;;
				*) ok "M5-1: no disk logger" ;;
			esac

			ENABLED=$(printf '%s\n' "$OUT" | sed -n '/^Enabled tools:/,$p')
			if [ -z "$ENABLED" ]; then
				skp "M5-1: enabled-tool list (dry-run output shape changed)"
			else
				for tool in insert-many update-many delete-many drop-collection create-collection export connect mongodb-logs; do
					if printf '%s' "$ENABLED" | grep -Fq "\"name\": \"$tool\""; then
						bad "M5-1: write/escape tool is enabled: $tool"
					else
						ok "M5-1: tool is not enabled: $tool"
					fi
				done
				for tool in find aggregate explain; do
					if printf '%s' "$ENABLED" | grep -Fq "\"name\": \"$tool\""; then
						ok "M5-1: read tool is enabled: $tool"
					else
						bad "M5-1: read tool is missing: $tool"
					fi
				done
			fi
		else
			skp "M5-1: official server dry-run (no configuration printed; check npx/network)"
		fi
	fi
fi

if [ "$ROUTE" = "native" ] || [ "$ROUTE" = "both" ]; then
	FOUND=0
	for test_file in tests/measurement/test-mongo-*.php; do
		[ -e "$test_file" ] || continue
		FOUND=1
		if php vendor/bin/phpunit "$test_file" --no-coverage; then
			ok "M5-6: $test_file"
		else
			bad "M5-6: $test_file"
		fi
	done
	if [ "$FOUND" = "0" ]; then
		skp "M5-6: native Mongo tests (not built yet)"
	fi
fi

echo
printf 'Summary: %d passed, %d failed, %d skipped\n' "$PASS" "$FAIL" "$SKIP"

if [ "$FAIL" -gt 0 ]; then
	exit 1
fi

if [ "$STRICT" = "1" ] && [ "$SKIP" -gt 0 ]; then
	echo "Strict mode: $SKIP skipped gate(s) count as failures." >&2
	exit 1
fi

exit 0
