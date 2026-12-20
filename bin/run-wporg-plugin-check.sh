#!/bin/sh
#
# Generic WordPress Plugin Check (PCP) runner for the standalone wp.org plugins
# whose ZIP-shape is defined by their .distignore: nvoos-content-graph,
# nvoos-forge-bridge. Mirrors bin/run-docs-hub-plugin-check.sh.
#
# Usage:
#   bin/run-wporg-plugin-check.sh <slug> [--severity=5]
#
#   <slug> is the plugin directory basename under plugins/ (e.g.
#   nvoos-content-graph or nvoos-forge-bridge).
#
# Env overrides:
#   DB_CONTAINER  MySQL container (default: oos-wp-db)
#   DB_ROOT_PASS  MySQL root password (default: wordpress)
#   DB_NAME       scratch DB (default: wordpress_pluginchk)
#   NETWORK       docker network (default: oos-wp_default)
#   STAGE_DIR     host staging dir (default: /f/GITHUB/tmp-pcp-<slug>)
#
# Exit: 0 when PCP exits 0 AND there are no blocking ERROR findings (the
#       OffloadedContent allowlist applies only to docs-hub and is NOT
#       subtracted here).

set -u

export MSYS_NO_PATHCONV=1

SLUG=${1:-}
if [ -z "$SLUG" ]; then
	echo "Usage: $0 <slug> [--severity=5]" >&2
	exit 2
fi
SEVERITY=${2:-}
SCRIPT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
ROOT_DIR=$(CDPATH= cd -- "$SCRIPT_DIR/.." && pwd)
DB_CONTAINER=${DB_CONTAINER:-oos-wp-db}
DB_ROOT_PASS=${DB_ROOT_PASS:-wordpress}
DB_NAME=${DB_NAME:-wordpress_pluginchk}
NETWORK=${NETWORK:-oos-wp_default}
STAGE_DIR=${STAGE_DIR:-/f/GITHUB/tmp-pcp-${SLUG}}
PLUGIN_SRC="$ROOT_DIR/plugins/$SLUG"

stage_win_path() {
	case "$(uname -s 2>/dev/null)" in
		MINGW*|MSYS*|CYGWIN*)
			if command -v cygpath >/dev/null 2>&1; then
				cygpath -m "$STAGE_DIR"
			else
				echo "$STAGE_DIR" | sed 's|^/\([a-zA-Z]\)/|\1:/|'
			fi
			;;
		*)
			echo "$STAGE_DIR"
			;;
	esac
}

if [ ! -d "$PLUGIN_SRC" ]; then
	echo "ERROR: plugin source not found at $PLUGIN_SRC" >&2
	exit 2
fi

command -v docker >/dev/null 2>&1 || { echo "ERROR: docker not found in PATH" >&2; exit 2; }
docker info >/dev/null 2>&1 || { echo "ERROR: docker daemon not running" >&2; exit 2; }
docker exec "$DB_CONTAINER" true >/dev/null 2>&1 || {
	echo "ERROR: DB container '$DB_CONTAINER' not reachable (override with DB_CONTAINER=...)" >&2
	exit 2
}

echo "[1/4] Provisioning scratch DB '$DB_NAME'..."
docker exec -i "$DB_CONTAINER" sh -c "mysql -uroot -p$DB_ROOT_PASS" 2>/dev/null <<SQL
CREATE DATABASE IF NOT EXISTS $DB_NAME CHARACTER SET utf8mb4;
GRANT ALL PRIVILEGES ON $DB_NAME.* TO 'wordpress'@'%';
FLUSH PRIVILEGES;
SQL

echo "[2/4] Staging ZIP-shaped tree from $PLUGIN_SRC..."
rm -rf "$STAGE_DIR/$SLUG"
mkdir -p "$STAGE_DIR/$SLUG"
# Exclusion list mirrors each plugin's .distignore (production PHP + assets +
# the two docs referenced from readme.txt only where present).
tar -C "$PLUGIN_SRC" -cf - \
	--exclude='./.git' --exclude='./.gitignore' --exclude='./.github' \
	--exclude='./node_modules' --exclude='./.distignore' \
	--exclude='./composer.json' --exclude='./composer.lock' \
	--exclude='./phpcs.xml.dist' --exclude='./phpunit.xml.dist' \
	--exclude='./.phpunit.cache' --exclude='./.phpunit.result.cache' \
	--exclude='./tests' \
	--exclude='./scripts' \
	--exclude='./vendor.bak-phpunit-conflict' \
	--exclude='./bin' --exclude='./build' --exclude='./dist' --exclude='./coverage' \
	--exclude='./.idea' --exclude='./.vscode' --exclude='*.sublime-*' \
	--exclude='./docs/wporg-page-preview.html' \
	--exclude='./docs/checkout-enhancement-plan.md' \
	--exclude='./README.md' \
	--exclude='./WPORG-REVIEW-*.md' \
	--exclude='./CHANGELOG.md' --exclude='./CONTRIBUTING.md' \
	--exclude='./blueprints' \
	--exclude='./.wordpress-org' \
	--exclude='./vendor' \
	--exclude='*.log' --exclude='./.DS_Store' . | tar -C "$STAGE_DIR/$SLUG" -xf -

if [ ! -f "$STAGE_DIR/$SLUG/readme.txt" ] || [ ! -f "$STAGE_DIR/$SLUG/$SLUG.php" ]; then
	echo "ERROR: staging failed — readme.txt or main file missing" >&2
	exit 2
fi
echo "      staged $(find "$STAGE_DIR/$SLUG" -type f | wc -l | tr -d ' ') files"

cat > "$STAGE_DIR/run-pcp.sh" <<'RUNNER'
#!/bin/sh
WP=/usr/local/bin/wp
php -d memory_limit=512M $WP core download --version=latest --skip-content --path=/tmp/wp --quiet
php -d memory_limit=512M $WP config create --dbname="$PCP_DB_NAME" --dbuser=wordpress --dbpass=wordpress --dbhost="$PCP_DB_CONTAINER" --path=/tmp/wp --quiet
php -d memory_limit=512M $WP core install --url=http://127.0.0.1 --title=PCP --admin_user=admin --admin_password=admin --admin_email=a@a.com --path=/tmp/wp --quiet 2>/dev/null || true
php -d memory_limit=512M $WP plugin install plugin-check --activate --path=/tmp/wp --quiet
cp -r "/plugin-src/$PCP_SLUG" "/tmp/wp/wp-content/plugins/$PCP_SLUG"
if [ -n "$PCP_SEVERITY" ]; then
  php -d memory_limit=1G $WP plugin check "$PCP_SLUG" --path=/tmp/wp --format=json "$PCP_SEVERITY" > /tmp/pcp-report.json 2>/tmp/pcp-stderr.log
else
  php -d memory_limit=1G $WP plugin check "$PCP_SLUG" --path=/tmp/wp --format=json > /tmp/pcp-report.json 2>/tmp/pcp-stderr.log
fi
echo "PCP_EXIT:$?"
# Field order is not stable; parse each record independently and count ERRORs.
php -r '$j=file_get_contents("/tmp/pcp-report.json"); preg_match_all("/\\{[^{}]*\"type\":\"(ERROR|WARNING)\"[^{}]*\\}/",$j,$m); $e=0; foreach($m[0] as $r){$d=json_decode($r,true); if(($d["type"]??"")==="ERROR"){$e++;}} echo "BLOCKING_ERRORS:$e\n";'
echo "--- FINDING CODES ---"
grep -o '"code":"[^"]*"' /tmp/pcp-report.json | sort | uniq -c
echo "--- STDERR TAIL ---"
tail -5 /tmp/pcp-stderr.log
cp /tmp/pcp-report.json /plugin-src/pcp-report.json
echo "REPORT_SAVED"
RUNNER

echo "[3/4] Running wp plugin check in a one-off container (downloads WP + plugin-check, takes minutes)..."
OUTPUT=$(docker run --rm --network "$NETWORK" \
	-v "$(stage_win_path)":/plugin-src \
	-e WORDPRESS_DB_HOST="$DB_CONTAINER" -e WORDPRESS_DB_NAME="$DB_NAME" \
	-e WORDPRESS_DB_USER=wordpress -e WORDPRESS_DB_PASSWORD=wordpress \
	-e PCP_DB_NAME="$DB_NAME" -e PCP_DB_CONTAINER="$DB_CONTAINER" \
	-e PCP_SLUG="$SLUG" -e PCP_SEVERITY="$SEVERITY" \
	wordpress:cli-php8.2 sh -c 'cp /plugin-src/run-pcp.sh /tmp/run-pcp.sh && sh /tmp/run-pcp.sh')
RC=$?
echo "$OUTPUT"

echo "[4/4] Gate..."
PCP_EXIT=$(echo "$OUTPUT" | sed -n 's/^PCP_EXIT://p')
BLOCKING=$(echo "$OUTPUT" | sed -n 's/^BLOCKING_ERRORS://p')
echo "      report: $STAGE_DIR/pcp-report.json"

if [ "$RC" -ne 0 ]; then
	echo "FAIL: container run exited $RC" >&2
	exit 1
fi
if [ "$PCP_EXIT" != "0" ]; then
	echo "FAIL: wp plugin check exited $PCP_EXIT" >&2
	exit 1
fi
if [ -z "$BLOCKING" ] || [ "$BLOCKING" != "0" ]; then
	echo "FAIL: $BLOCKING blocking ERROR finding(s) — see the codes list above" >&2
	exit 1
fi
echo "PASS: 0 blocking errors."
exit 0
