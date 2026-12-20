#!/bin/sh
#
# Run WordPress Plugin Check (PCP) against an ALREADY-EXTRACTED plugin tree
# (e.g. the contents of a built release ZIP). Unlike run-wporg-plugin-check.sh
# this does no staging/exclusion — it checks exactly what is on disk, which is
# the correct gate for verifying the real shipping artifact.
#
# Usage:
#   bin/run-pcp-extracted.sh <slug> <host-path-to-extracted-plugin-dir> [--severity=1]
#
#   <host-path-to-extracted-plugin-dir> must be a DIRECTORY whose basename is
#   <slug> and which contains <slug>.php + readme.txt at its root.
#
# Exit: 0 when PCP exits 0 AND there are 0 ERROR findings.

set -u

SLUG=${1:-}
SRC=${2:-}
SEVERITY=${3:-}
if [ -z "$SLUG" ] || [ -z "$SRC" ]; then
	echo "Usage: $0 <slug> <extracted-plugin-dir> [--severity=1]" >&2
	exit 2
fi

export MSYS_NO_PATHCONV=1

DB_CONTAINER=${DB_CONTAINER:-oos-wp-db}
DB_ROOT_PASS=${DB_ROOT_PASS:-wordpress}
DB_NAME=${DB_NAME:-wordpress_pluginchk}
NETWORK=${NETWORK:-oos-wp_default}
STAGE_DIR=${STAGE_DIR:-/f/GITHUB/tmp-pcp-${SLUG}-zip}

if [ ! -f "$SRC/$SLUG.php" ] || [ ! -f "$SRC/readme.txt" ]; then
	echo "ERROR: $SRC does not look like an extracted $SLUG tree" >&2
	exit 2
fi

# Copy to a mount dir named <slug> so the container sees /plugin-src/<slug>/.
rm -rf "$STAGE_DIR"
mkdir -p "$STAGE_DIR"
cp -r "$SRC" "$STAGE_DIR/$SLUG"

case "$(uname -s 2>/dev/null)" in
	MINGW*|MSYS*|CYGWIN*) WIN_STAGE=$(cygpath -m "$STAGE_DIR" 2>/dev/null || echo "$STAGE_DIR") ;;
	*) WIN_STAGE="$STAGE_DIR" ;;
esac

docker exec -i "$DB_CONTAINER" sh -c "mysql -uroot -p$DB_ROOT_PASS" 2>/dev/null <<SQL
CREATE DATABASE IF NOT EXISTS $DB_NAME CHARACTER SET utf8mb4;
GRANT ALL PRIVILEGES ON $DB_NAME.* TO 'wordpress'@'%';
FLUSH PRIVILEGES;
SQL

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
php -r '$j=file_get_contents("/tmp/pcp-report.json"); preg_match_all("/\\{[^{}]*\"type\":\"(ERROR|WARNING)\"[^{}]*\\}/",$j,$m); $e=0; foreach($m[0] as $r){$d=json_decode($r,true); if(($d["type"]??"")==="ERROR"){$e++;}} echo "BLOCKING_ERRORS:$e\n";'
echo "--- FINDING CODES ---"
grep -o '"code":"[^"]*"' /tmp/pcp-report.json | sort | uniq -c
echo "--- STDERR TAIL ---"
tail -5 /tmp/pcp-stderr.log
cp /tmp/pcp-report.json /plugin-src/pcp-report.json
echo "REPORT_SAVED"
RUNNER

OUTPUT=$(docker run --rm --network "$NETWORK" \
	-v "$WIN_STAGE":/plugin-src \
	-e WORDPRESS_DB_HOST="$DB_CONTAINER" -e WORDPRESS_DB_NAME="$DB_NAME" \
	-e WORDPRESS_DB_USER=wordpress -e WORDPRESS_DB_PASSWORD=wordpress \
	-e PCP_DB_NAME="$DB_NAME" -e PCP_DB_CONTAINER="$DB_CONTAINER" \
	-e PCP_SLUG="$SLUG" -e PCP_SEVERITY="$SEVERITY" \
	wordpress:cli-php8.2 sh -c 'cp /plugin-src/run-pcp.sh /tmp/run-pcp.sh && sh /tmp/run-pcp.sh')
RC=$?
echo "$OUTPUT"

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
	echo "FAIL: $BLOCKING blocking ERROR finding(s)" >&2
	exit 1
fi
echo "PASS: 0 blocking errors."
exit 0
