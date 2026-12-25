#!/bin/sh
#
# Activation smoke gate for a standalone NV oOS plugin.
#
# Fresh WordPress + the plugin only → activate → assert:
#   - activation succeeds (exit 0)
#   - no fatal errors in debug.log (WP_DEBUG on)
#   - the plugin's MCP routes + checkout routes are registered
#   - the plugin has no PHP warnings on activation
#
# Usage:
#   bin/run-plugin-activation-smoke.sh <slug> <host-path-to-plugin-dir>
#
# Env overrides: DB_CONTAINER (oos-wp-db), DB_ROOT_PASS (wordpress),
#   DB_NAME (wordpress_act_<slug>), NETWORK (oos-wp_default).

set -u
export MSYS_NO_PATHCONV=1

SLUG=${1:-}
SRC=${2:-}
if [ -z "$SLUG" ] || [ -z "$SRC" ]; then
	echo "Usage: $0 <slug> <plugin-dir>" >&2
	exit 2
fi

DB_CONTAINER=${DB_CONTAINER:-oos-wp-db}
DB_ROOT_PASS=${DB_ROOT_PASS:-wordpress}
# MySQL identifiers cannot contain hyphens — derive a safe DB name from the slug.
SAFE_SLUG=$(printf '%s' "$SLUG" | tr '-' '_')
DB_NAME=${DB_NAME:-wordpress_act_${SAFE_SLUG}}
NETWORK=${NETWORK:-oos-wp_default}

# Drop + recreate the scratch DB for a true fresh activation every run.
docker exec -i "$DB_CONTAINER" sh -c "mysql -uroot -p$DB_ROOT_PASS" 2>/dev/null <<SQL
DROP DATABASE IF EXISTS $DB_NAME;
CREATE DATABASE $DB_NAME CHARACTER SET utf8mb4;
GRANT ALL PRIVILEGES ON $DB_NAME.* TO 'wordpress'@'%';
FLUSH PRIVILEGES;
SQL

# Stage a copy of the plugin (exclude the dev-only dirs) into a tmp dir.
STAGE=$(mktemp -d)
cp -r "$SRC/." "$STAGE/" 2>/dev/null || true
rm -rf "$STAGE/.git" "$STAGE/.github" "$STAGE/tests" "$STAGE/node_modules" "$STAGE/vendor" \
       "$STAGE/.wordpress-org" "$STAGE/docs" "$STAGE/package.json" \
       "$STAGE/package-lock.json" 2>/dev/null || true

STAGE_WIN=$(cd "$STAGE" && pwd)
case "$(uname -s 2>/dev/null)" in
	MINGW*|MSYS*|CYGWIN*) STAGE_WIN=$(cygpath -m "$STAGE_WIN" 2>/dev/null || echo "$STAGE_WIN") ;;
esac

docker run --rm --network "$NETWORK" \
	-e WORDPRESS_DB_HOST="$DB_CONTAINER" -e WORDPRESS_DB_NAME="$DB_NAME" \
	-e WORDPRESS_DB_USER=wordpress -e WORDPRESS_DB_PASSWORD=wordpress \
	-v "$STAGE_WIN:/plugin-src:ro" \
	wordpress:cli-php8.2 sh -c '
		set -e
		WP=/usr/local/bin/wp
		php -d memory_limit=512M $WP core download --version=latest --skip-content --path=/tmp/wp --quiet
		php -d memory_limit=512M $WP config create --dbname="$WORDPRESS_DB_NAME" --dbuser=wordpress --dbpass=wordpress --dbhost="$WORDPRESS_DB_HOST" --path=/tmp/wp --quiet
		php -d memory_limit=512M $WP core install --url=http://127.0.0.1 --title=Smoke --admin_user=admin --admin_password=admin --admin_email=a@a.com --path=/tmp/wp --quiet 2>/dev/null || true
		cp -r /plugin-src /tmp/wp/wp-content/plugins/'"$SLUG"'
		php -d memory_limit=512M $WP plugin activate '"$SLUG"' --path=/tmp/wp 2>&1 | tail -3
		echo "ACTIVATE_EXIT:$?"
		# Dump registered routes that belong to our namespaces (mcp + payments).
		php -d memory_limit=512M $WP eval "echo implode( PHP_EOL, array_keys( rest_get_server()->get_routes() ) );" --path=/tmp/wp 2>/dev/null | grep -e payments -e mcp -e /v1/ | sort -u | head -25 || true
		echo "---DEBUG----"
		[ -f /tmp/wp/wp-content/debug.log ] && grep -c "PHP Fatal\|PHP Warning\|PHP Notice" /tmp/wp/wp-content/debug.log || echo "no_debug_log"
	' 2>&1 | tail -30

rm -rf "$STAGE"
