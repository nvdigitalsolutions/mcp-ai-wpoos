#!/usr/bin/env bash
#
# docker-pull-retry.sh — pull one or more Docker images with bounded retries.
#
# Docker Hub's anonymous token endpoint occasionally returns 504 Gateway
# Timeout. A single `docker pull` then fails the whole CI job even though an
# immediate retry succeeds. This wrapper retries each image a bounded number
# of times with a linear backoff, and fails only after the final attempt.
#
# Usage:
#   bash bin/docker-pull-retry.sh IMAGE [IMAGE...]
#
# Environment overrides:
#   DOCKER_PULL_ATTEMPTS  Total attempts per image (default 3).
#   DOCKER_PULL_DELAY     Base backoff in seconds (default 10); after attempt N
#                         fails, the wrapper waits N * delay seconds.
#
# Exit codes:
#   0  every image pulled successfully
#   1  an image failed after the configured attempts
#   2  no image was supplied, or an override was not a valid integer
#
# Examples:
#   bash bin/docker-pull-retry.sh wordpress:6.9-php8.2-apache mysql:8.0
#   DOCKER_PULL_ATTEMPTS=5 DOCKER_PULL_DELAY=5 \
#     bash bin/docker-pull-retry.sh wordpress:cli-php8.2

set -u

attempts="${DOCKER_PULL_ATTEMPTS:-3}"
delay="${DOCKER_PULL_DELAY:-10}"

if [ "$#" -eq 0 ]; then
	echo "usage: $0 IMAGE [IMAGE...]" >&2
	exit 2
fi

case "$attempts" in
	''|*[!0-9]*)
		echo "DOCKER_PULL_ATTEMPTS must be a positive integer" >&2
		exit 2
		;;
esac

case "$delay" in
	''|*[!0-9]*)
		echo "DOCKER_PULL_DELAY must be a non-negative integer" >&2
		exit 2
		;;
esac

if [ "$attempts" -lt 1 ]; then
	echo "DOCKER_PULL_ATTEMPTS must be at least 1" >&2
	exit 2
fi

# Normalise leading zeros so the backoff arithmetic stays decimal.
delay=$(( 10#$delay ))

if ! command -v docker >/dev/null 2>&1; then
	echo "docker is not available on PATH" >&2
	exit 1
fi

for image in "$@"; do
	attempt=1
	pulled=0

	while [ "$attempt" -le "$attempts" ]; do
		if docker pull "$image"; then
			pulled=1
			break
		fi

		if [ "$attempt" -ge "$attempts" ]; then
			break
		fi

		wait_seconds=$(( delay * attempt ))
		echo "docker pull $image failed (attempt $attempt/$attempts); retrying in ${wait_seconds}s" >&2
		sleep "$wait_seconds"
		attempt=$(( attempt + 1 ))
	done

	if [ "$pulled" -ne 1 ]; then
		echo "docker pull $image failed after $attempts attempt(s)" >&2
		exit 1
	fi
done

exit 0
