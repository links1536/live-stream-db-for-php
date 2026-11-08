#!/usr/bin/env bash
set -euo pipefail
# shellcheck source=.github/scripts/benchmark-common.sh
source "$(dirname -- "${BASH_SOURCE[0]}")/benchmark-common.sh"

rows=${BENCHMARK_ROWS:-250}
shared_ids=${BENCHMARK_SHARED_USER_IDS:-0}
if [[ $shared_ids != 0 && $shared_ids != 1 ]]; then
    echo 'BENCHMARK_SHARED_USER_IDS must be 0 or 1.' >&2
    exit 1
fi
if [[ ! $rows =~ ^[1-9][0-9]{0,4}$ ]] || (( rows > 25000 )); then
    echo 'BENCHMARK_ROWS must be between 1 and 25000.' >&2
    exit 1
fi
for role in client nginx php mysql; do
    if $BENCHMARK_ENGINE container inspect "$BENCHMARK_PREFIX-$role" >/dev/null 2>&1; then
        echo 'Benchmark resources already exist. Stop this run first.' >&2
        exit 1
    fi
done
if $BENCHMARK_ENGINE network inspect "$BENCHMARK_PREFIX" >/dev/null 2>&1; then
    echo 'Benchmark network already exists. Stop this run first.' >&2
    exit 1
fi
context=$(mktemp)
network_created=0
cleanup_on_exit() {
    local status=$1
    rm -f -- "$context"
    if (( status != 0 && network_created == 1 )); then benchmark_cleanup || true; fi
    return "$status"
}
trap 'cleanup_on_exit "$?"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

# ネットワーク名の確保を、同じ実行 ID の多重起動に対する排他とする。
$BENCHMARK_ENGINE network create --label "$BENCHMARK_LABEL" "$BENCHMARK_PREFIX" >/dev/null
network_created=1

# ビルド対象を列挙し、.env、鍵、キャッシュ、実データを送信しない。
tar -C "$BENCHMARK_ROOT" -cf "$context" \
    src bootstrap config public composer.json composer.lock \
    docker/php docker/nginx database/migrations \
    sandbox/Benchmark/Dockerfile sandbox/Benchmark/nginx.conf \
    sandbox/Benchmark/Configuration.php sandbox/Benchmark/Statistics.php \
    sandbox/Benchmark/ScheduleResponse.php sandbox/Benchmark/run.php sandbox/Benchmark/seed.php \
    sandbox/Benchmark/probe.php
runtime_image=${BENCHMARK_RUNTIME_IMAGE:-$BENCHMARK_PREFIX-runtime}
commit=${BENCHMARK_COMMIT:-$(git -C "$BENCHMARK_ROOT" rev-parse HEAD 2>/dev/null || echo unknown)}
build_flags=()
if [[ $BENCHMARK_ENGINE == podman ]]; then build_flags=(--layers=false); fi
if [[ -z ${BENCHMARK_RUNTIME_IMAGE:-} ]]; then
    $BENCHMARK_ENGINE build "${build_flags[@]}" --tag "$runtime_image" --file docker/php/Dockerfile - < "$context"
fi
for target in app web database; do
    $BENCHMARK_ENGINE build "${build_flags[@]}" --tag "$BENCHMARK_PREFIX-$target" \
        --label "io.livestreamdb.source-revision=$commit" \
        --build-arg "RUNTIME_IMAGE=$runtime_image" --target "$target" \
        --file sandbox/Benchmark/Dockerfile - < "$context"
done
$BENCHMARK_ENGINE run --detach --name "$BENCHMARK_PREFIX-mysql" \
    --label "$BENCHMARK_LABEL" --network "$BENCHMARK_PREFIX" --network-alias mysql \
    --tmpfs /var/lib/mysql:rw \
    --env MARIADB_DATABASE=livestreamdb_benchmark_test --env MARIADB_USER=benchmark \
    --env MARIADB_PASSWORD=benchmark-only-password --env MARIADB_ROOT_PASSWORD=benchmark-only-root \
    "$BENCHMARK_PREFIX-database" >/dev/null
$BENCHMARK_ENGINE run --detach --name "$BENCHMARK_PREFIX-php" \
    --label "$BENCHMARK_LABEL" --network "$BENCHMARK_PREFIX" --network-alias php \
    --env DB_HOST=mysql --env DB_PORT=3306 --env DB_NAME=livestreamdb_benchmark_test \
    --env DB_USER=benchmark --env DB_PASSWORD=benchmark-only-password \
    --env API_ACCESS_KEY=benchmark-only-key --env LOG_LEVEL=error --env "BENCHMARK_ROWS=$rows" \
    --env "BENCHMARK_SHARED_USER_IDS=$shared_ids" \
    "$BENCHMARK_APP_IMAGE" >/dev/null
ready=0
for (( attempt=0; attempt<60; attempt++ )); do
    if $BENCHMARK_ENGINE exec "$BENCHMARK_PREFIX-php" php sandbox/Benchmark/seed.php --check >/dev/null 2>&1; then
        ready=1
        break
    fi
    sleep 2
done
if (( ready == 0 )); then echo 'Benchmark database startup timed out.' >&2; exit 1; fi
$BENCHMARK_ENGINE exec "$BENCHMARK_PREFIX-php" php sandbox/Benchmark/seed.php
$BENCHMARK_ENGINE run --detach --name "$BENCHMARK_PREFIX-nginx" \
    --label "$BENCHMARK_LABEL" --network "$BENCHMARK_PREFIX" --network-alias nginx \
    "$BENCHMARK_PREFIX-web" >/dev/null
for (( attempt=0; attempt<30; attempt++ )); do
    if $BENCHMARK_ENGINE exec "$BENCHMARK_PREFIX-php" php sandbox/Benchmark/probe.php >/dev/null 2>&1; then
        if ! BENCHMARK_PROBE=1 BENCHMARK_ITERATIONS=1 BENCHMARK_WARMUP=0 \
            bash "$BENCHMARK_ROOT/.github/scripts/benchmark-client-run.sh" >/dev/null 2>&1; then
            echo 'Benchmark startup response validation failed.' >&2
            BENCHMARK_ITERATIONS=1 BENCHMARK_WARMUP=0 \
                bash "$BENCHMARK_ROOT/.github/scripts/benchmark-client-run.sh" || true
            exit 1
        fi
        echo "Benchmark server ready: $BENCHMARK_RUN_ID"
        trap - EXIT
        cleanup_on_exit 0
        exit 0
    fi
    sleep 1
done
echo 'Benchmark HTTP startup timed out.' >&2
exit 1
