#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary
#
# First-boot bootstrap for the local bridge bench. Idempotent: every step is
# skipped when the bench, the site or the app install already exist, so a
# restart is cheap and a failed step can be retried by restarting the service.
set -euo pipefail

BENCH="${BENCH:-/home/frappe/frappe-bench}"
REPO="${REPO:-/workspace}"
SITE="${SITE:-localhost}"
APP_SRC="$REPO/examples/nvoos-frappe-bridge"
DB_HOST="${DB_HOST:-mariadb}"
DB_ROOT_PASSWORD="${DB_ROOT_PASSWORD:-admin}"
ADMIN_PASSWORD="${ADMIN_PASSWORD:-admin}"

log() { printf '\n[bridge-bench] %s\n' "$*"; }

# The bench volume is created empty and root-owned by Docker, so the first
# boot starts as root. `bench` refuses to set up a bench as root, so fix the
# ownership and re-run this script as the image's `frappe` user.
if [ "$(id -u)" -eq 0 ]; then
	mkdir -p "$BENCH"
	chown -R frappe:frappe "$BENCH"
	log "re-running as frappe"
	exec su -m frappe -s /bin/bash -c "bash $0"
fi

if [ ! -d "$BENCH/apps/frappe" ]; then
	log "creating the bench (frappe v15)"
	# The mount point already exists (and is empty) on a fresh volume;
	# --ignore-exist lets bench accept it instead of refusing.
	bench init --frappe-branch version-15 --skip-redis-config-generation --no-procfile --ignore-exist "$BENCH"
fi

cd "$BENCH"

# bench init only creates apps/frappe. The app itself is the bind-mounted
# repository, so link it in; on a fresh volume there is no apps/nvoos_bridge and
# the pip install / install-app steps below would fail.
if [ ! -e apps/nvoos_bridge ]; then
	log "linking the app into the bench"
	ln -sfn "$APP_SRC" apps/nvoos_bridge
fi

log "site config"
bench set-config -g db_host "$DB_HOST"
bench set-config -g db_port 3306
bench set-config -g db_root_password "$DB_ROOT_PASSWORD"
bench set-config -g redis_cache redis://redis-cache:6379
bench set-config -g redis_queue redis://redis-queue:6379
bench set-config -g redis_socketio redis://redis-queue:6379
bench set-config -g developer_mode 1

# apps.txt is the bench's app registry — install-app/build refuse an app that
# is not listed there, even when the package imports fine. Regenerate it from
# the directories so a half-written previous run cannot leave it corrupted
# (a missing trailing newline once produced "frappenvoos_bridge").
log "registering apps"
ls -1 apps | grep -vE '^\.' > sites/apps.txt
cat sites/apps.txt

# A symlinked app is not on the bench env's path automatically; `bench get-app`
# would do this for a cloned app. Without it, install-app fails with
# "No module named 'nvoos_bridge'" even though the directory is present.
log "installing the app into the bench env"
"$BENCH/env/bin/pip" install -e apps/nvoos_bridge --quiet

if [ ! -d "sites/$SITE" ]; then
	log "creating site $SITE"
	bench new-site "$SITE" \
		--db-root-password "$DB_ROOT_PASSWORD" \
		--admin-password "$ADMIN_PASSWORD" \
		--no-mariadb-socket
fi

bench --site "$SITE" set-config host_name "http://localhost:8090" >/dev/null

log "installing nvoos_bridge"
# install-app is not idempotent across a partially failed run; the app's own
# before_install/after_install are, so retry once and then migrate.
bench --site "$SITE" install-app nvoos_bridge || bench --site "$SITE" install-app nvoos_bridge
bench --site "$SITE" migrate

log "building the frontend bundle"
MANIFEST="$APP_SRC/nvoos_bridge/public/nvoos_bridge/.vite/manifest.json"
if [ -f "$MANIFEST" ]; then
	log "bundle already present — skipping"
else
	# The `frontend/node_modules` on the bind mount were installed on the host;
	# their .bin shims are host-platform (a Windows `tsc` shim cannot run in
	# Linux). Build from a container-local copy instead of touching them.
	FE=/tmp/nvoos-frontend
	rm -rf "$FE" /tmp/nvoos_bridge
	mkdir -p "$FE"
	tar -C "$APP_SRC/frontend" --exclude node_modules --exclude dist -cf - . \
		| tar -C "$FE" -xf -
	( cd "$FE" && npm ci && npm run build )
	mkdir -p "$APP_SRC/nvoos_bridge/public"
	rm -rf "$APP_SRC/nvoos_bridge/public/nvoos_bridge"
	cp -a /tmp/nvoos_bridge/public/nvoos_bridge "$APP_SRC/nvoos_bridge/public/"
fi
bench build --app nvoos_bridge || true

log "ready — http://localhost:8090/nvoos (Administrator / $ADMIN_PASSWORD)"
# `bench init --no-procfile` leaves the bench without the file `bench start`
# reads; generate it on demand so a restart after a failed boot still works.
if [ ! -f Procfile ]; then
	log "generating Procfile"
	bench setup procfile
fi
# `bench setup procfile` adds redis_cache/redis_queue entries that start a
# local redis-server; this image has none, and honcho terminates the whole
# group when one process exits 127. Redis is a compose service here.
sed -i '/^redis_/d' Procfile
exec bench start
