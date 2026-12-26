#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# Dual Web + Queue Worker + Scheduler Cluster via Docker Run
# Architecture:
#   - payment-web-1     (127.0.0.1:2001 -> 8000, migrations & seeders)
#   - payment-web-2     (127.0.0.1:2002 -> 8000, secondary replica)
#   - payment-worker    (Dedicated queue:work processor)
#   - payment-scheduler (Single schedule:work runner)
#
# Flags:
#   --build     Force local Docker BuildKit build before starting
#   --no-build  Never build locally; fail fast if image is missing (for CI)
# ==============================================================================

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$PROJECT_DIR"

BUILD_MODE="auto"
for arg in "$@"; do
    case "$arg" in
        --build)
            if [ "$BUILD_MODE" = "no-build" ]; then
                echo "ERROR: Cannot combine --build and --no-build." >&2
                exit 1
            fi
            BUILD_MODE="build"
            ;;
        --no-build)
            if [ "$BUILD_MODE" = "build" ]; then
                echo "ERROR: Cannot combine --build and --no-build." >&2
                exit 1
            fi
            BUILD_MODE="no-build"
            ;;
        *)
            echo "ERROR: Unknown argument '$arg'. Usage: $0 [--build|--no-build]" >&2
            exit 1
            ;;
    esac
done

# Preserve caller-supplied APP_DOCKER_IMAGE (e.g. immutable SHA tag from GitLab CI)
# so sourcing .env below cannot silently overwrite it with a moving tag.
PASSED_IMAGE_TAG="${APP_DOCKER_IMAGE:-}"

if [ -f .env ]; then
    set -a
    . ./.env
    set +a
elif [ -f .env.docker ]; then
    cp .env.docker .env
    set -a
    . ./.env
    set +a
else
    echo "ERROR: .env not found in $PROJECT_DIR (and no .env.docker fallback)." >&2
    exit 1
fi

IMAGE_TAG="${PASSED_IMAGE_TAG:-${APP_DOCKER_IMAGE:-${APP_NAME:-middleware-payment}:${APP_ENV:-prod}}}"
CLUSTER_NET="${CLUSTER_NETWORK:-middleware-cluster-net}"
WEB1_PORT="${WEB1_PORT:-2001}"
WEB2_PORT="${WEB2_PORT:-2002}"
CLUSTER_MEMORY="${CLUSTER_MEMORY:-2g}"
CLUSTER_CPUS="${CLUSTER_CPUS:-2.0}"
CLUSTER_AUTO_MIGRATE="${CLUSTER_AUTO_MIGRATE:-true}"
CLUSTER_AUTO_SEED="${CLUSTER_AUTO_SEED:-true}"
HEALTH_TIMEOUT="${CLUSTER_HEALTH_TIMEOUT:-90}"

echo "========================================================"
echo " Starting Backend 4-Container Cluster"
echo " Image:        $IMAGE_TAG"
echo " Build Mode:   $BUILD_MODE"
echo " Network:      $CLUSTER_NET"
echo " Limits:       ${CLUSTER_MEMORY} RAM / ${CLUSTER_CPUS} CPU per container"
echo " Web 1 Port:   127.0.0.1:$WEB1_PORT"
echo " Web 2 Port:   127.0.0.1:$WEB2_PORT"
echo " Worker:       payment-worker (Internal queue:work)"
echo " Scheduler:    payment-scheduler (Internal schedule:work)"
echo "========================================================"

# 1. Ensure Docker Network exists
if ! docker network inspect "$CLUSTER_NET" >/dev/null 2>&1; then
    echo "Creating Docker network: $CLUSTER_NET..."
    docker network create "$CLUSTER_NET" >/dev/null
fi

# 2. Ensure host directories exist
mkdir -p storage/logs storage/app/public/payment-methods public/build bootstrap/cache
chmod -R 777 storage bootstrap/cache 2>/dev/null || true

# 3. Resolve image according to build mode
if [ "$BUILD_MODE" = "build" ]; then
    echo "Building Docker image: $IMAGE_TAG..."
    # The Dockerfile uses heredocs and BuildKit syntax, so the legacy builder
    # silently skips those steps (no vendor/, no PHP extensions installed).
    DOCKER_BUILDKIT=1 docker build -t "$IMAGE_TAG" .
elif [ "$BUILD_MODE" = "no-build" ]; then
    if ! docker image inspect "$IMAGE_TAG" >/dev/null 2>&1; then
        echo "ERROR: Docker image '$IMAGE_TAG' not found locally (--no-build set)." >&2
        exit 1
    fi
elif ! docker image inspect "$IMAGE_TAG" >/dev/null 2>&1; then
    echo "Image not found locally. Building Docker image: $IMAGE_TAG..."
    DOCKER_BUILDKIT=1 docker build -t "$IMAGE_TAG" .
fi

# 4. Sync built assets from image to host (for optional host Nginx /build/ serving).
# Web containers serve /app/public/build directly from the immutable image to avoid
# bind-mount races during rolling updates; copy without deleting old hashed chunks
# so in-flight browser requests continue to succeed.
echo "Syncing frontend assets to host public/build..."
TEMP_CID=$(docker create "$IMAGE_TAG" 2>/dev/null || true)
if [ -n "$TEMP_CID" ]; then
    rm -rf ./public/build.next
    mkdir -p ./public/build.next
    if docker cp "$TEMP_CID:/app/public/build/." ./public/build.next/ 2>/dev/null; then
        chmod -R 755 ./public/build.next 2>/dev/null || true
        cp -a ./public/build.next/. ./public/build/
    fi
    rm -rf ./public/build.next
    docker rm "$TEMP_CID" >/dev/null 2>&1 || true
fi

COMMON_FLAGS=(
    --restart unless-stopped
    --stop-timeout 15
    --memory "$CLUSTER_MEMORY"
    --cpus "$CLUSTER_CPUS"
    --log-driver json-file
    --log-opt max-size=20m
    --log-opt max-file=3
    --network "$CLUSTER_NET"
    --add-host=host.docker.internal:host-gateway
)

COMMON_MOUNTS=(
    -v "$PROJECT_DIR/.env:/app/.env"
    -v "$PROJECT_DIR/storage/logs:/app/storage/logs"
    -v "$PROJECT_DIR/storage/app/public:/app/storage/app/public"
)

COMMON_ENVS=(
    -e "APP_ENV=${APP_ENV:-prod}"
    -e "TZ=${TZ:-UTC}"
    -e "APP_TIMEZONE=${APP_TIMEZONE:-UTC}"
    -e "DB_HOST=${DOCKER_DB_HOST:-${DB_HOST:-127.0.0.1}}"
    -e "REDIS_HOST=${DOCKER_REDIS_HOST:-${REDIS_HOST:-127.0.0.1}}"
    -e "SYNC_PUBLIC_BUILD=false"
)

connect_network_if_needed() {
    local container="$1"
    local network="$2"

    [ -n "$network" ] || return 0
    [ "$network" != "$CLUSTER_NET" ] || return 0

    if ! docker network inspect "$network" >/dev/null 2>&1; then
        echo "ERROR: External Docker network '$network' does not exist." >&2
        exit 1
    fi

    if ! docker network inspect "$network" --format '{{range .Containers}}{{.Name}} {{end}}' \
        | tr ' ' '\n' | grep -qx "$container"; then
        echo "  Connecting $container to external network $network..."
        docker network connect "$network" "$container"
    fi
}

connect_external_networks() {
    local container="$1"
    local db_net="${DB_NETWORK:-}"
    local redis_net="${REDIS_NETWORK:-}"

    connect_network_if_needed "$container" "$db_net"
    if [ -n "$redis_net" ] && [ "$redis_net" != "$db_net" ]; then
        connect_network_if_needed "$container" "$redis_net"
    fi
}

replace_container() {
    local name="$1"
    shift

    if docker ps -a --format '{{.Names}}' | grep -qx "$name"; then
        echo "  Stopping existing $name..."
        docker stop -t 15 "$name" >/dev/null 2>&1 || true
        docker rm -f "$name" >/dev/null 2>&1 || true
    fi

    # Create first and attach external DB/Redis networks BEFORE starting so
    # entrypoint migrations/seeders can immediately resolve sibling containers.
    docker create --name "$name" "${COMMON_FLAGS[@]}" "${COMMON_MOUNTS[@]}" "${COMMON_ENVS[@]}" "$@" >/dev/null
    connect_external_networks "$name"
    docker start "$name" >/dev/null
}

wait_for_http_health() {
    local name="$1"
    local port="$2"
    local elapsed=0

    echo "  Waiting for $name health check (127.0.0.1:${port}/up, timeout ${HEALTH_TIMEOUT}s)..."
    while [ "$elapsed" -lt "$HEALTH_TIMEOUT" ]; do
        if [ "$(docker inspect -f '{{.State.Running}}' "$name" 2>/dev/null || echo false)" != "true" ]; then
            echo "ERROR: $name exited unexpectedly during startup." >&2
            docker logs --tail 80 "$name" >&2 || true
            exit 1
        fi

        if command -v curl >/dev/null 2>&1; then
            if curl -fsS --max-time 3 "http://127.0.0.1:${port}/up" >/dev/null 2>&1; then
                echo "  $name is healthy (${elapsed}s)."
                return 0
            fi
        elif docker exec "$name" curl -fsS --max-time 3 http://127.0.0.1:8000/up >/dev/null 2>&1; then
            echo "  $name is healthy (${elapsed}s)."
            return 0
        fi

        sleep 2
        elapsed=$((elapsed + 2))
    done

    echo "ERROR: $name did not become healthy within ${HEALTH_TIMEOUT}s." >&2
    docker logs --tail 80 "$name" >&2 || true
    exit 1
}

wait_for_running() {
    local name="$1"

    sleep 3
    if [ "$(docker inspect -f '{{.State.Running}}' "$name" 2>/dev/null || echo false)" != "true" ]; then
        echo "ERROR: $name is not running after startup." >&2
        docker logs --tail 80 "$name" >&2 || true
        exit 1
    fi
    echo "  $name is running."
}

# 5. Rolling update Container 1: Web 1 (runs migrations & seeders on boot)
# Web 2 continues serving requests until Web 1 passes /up.
echo "Launching payment-web-1 on 127.0.0.1:$WEB1_PORT..."
replace_container payment-web-1 \
    -p "127.0.0.1:${WEB1_PORT}:8000" \
    -e "AUTO_MIGRATE=${CLUSTER_AUTO_MIGRATE}" \
    -e "AUTO_SEED=${CLUSTER_AUTO_SEED}" \
    "$IMAGE_TAG" \
    php /app/artisan octane:frankenphp --caddyfile=/app/Caddyfile --port=8000 --max-requests=2000
wait_for_http_health payment-web-1 "$WEB1_PORT"

# 6. Rolling update Container 2: Web 2 (secondary replica - no duplicate migration)
echo "Launching payment-web-2 on 127.0.0.1:$WEB2_PORT..."
replace_container payment-web-2 \
    -p "127.0.0.1:${WEB2_PORT}:8000" \
    -e "AUTO_MIGRATE=false" \
    -e "AUTO_SEED=false" \
    "$IMAGE_TAG" \
    php /app/artisan octane:frankenphp --caddyfile=/app/Caddyfile --port=8000 --max-requests=2000
wait_for_http_health payment-web-2 "$WEB2_PORT"

# 7. Launch Container 3: Queue Worker (dedicated background processor)
echo "Launching payment-worker..."
replace_container payment-worker \
    -e "AUTO_MIGRATE=false" \
    -e "AUTO_SEED=false" \
    "$IMAGE_TAG" \
    php /app/artisan queue:work --queue=default --tries=5 --backoff=10 --sleep=1 --verbose
wait_for_running payment-worker

# 8. Launch Container 4: Scheduler (single instance for scheduled Artisan commands)
echo "Launching payment-scheduler..."
replace_container payment-scheduler \
    -e "AUTO_MIGRATE=false" \
    -e "AUTO_SEED=false" \
    "$IMAGE_TAG" \
    php /app/artisan schedule:work
wait_for_running payment-scheduler

echo ""
echo "=== Cluster Status ==="
docker ps --filter "name=payment-" --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}"
echo ""
echo "All 4 containers are healthy/running!"
echo "Configure your Nginx host / aaPanel upstream using 'nginx/cluster-upstream.conf'."
