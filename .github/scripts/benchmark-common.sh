#!/usr/bin/env bash
set -euo pipefail

BENCHMARK_ROOT=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)
BENCHMARK_ENGINE=${BENCHMARK_ENGINE:-docker}
BENCHMARK_RUN_ID=${BENCHMARK_RUN_ID:-local}
if [[ ! $BENCHMARK_RUN_ID =~ ^[a-z0-9][a-z0-9-]{0,30}$ ]]; then
    echo 'BENCHMARK_RUN_ID must contain 1-31 lowercase letters, digits, or hyphens.' >&2
    exit 1
fi
if [[ $BENCHMARK_ENGINE != docker && $BENCHMARK_ENGINE != podman ]]; then
    echo 'BENCHMARK_ENGINE must be docker or podman.' >&2
    exit 1
fi
BENCHMARK_PREFIX="livestreamdb-benchmark-$BENCHMARK_RUN_ID"
export BENCHMARK_LABEL="io.livestreamdb.benchmark=$BENCHMARK_RUN_ID"
export BENCHMARK_APP_IMAGE="$BENCHMARK_PREFIX-app"
export BENCHMARK_RESULTS="$BENCHMARK_ROOT/sandbox/Benchmark/results/$BENCHMARK_RUN_ID"

benchmark_assert_owned() {
    local kind=$1 name=$2 label
    if [[ $kind == container ]]; then
        label=$($BENCHMARK_ENGINE container inspect --format '{{index .Config.Labels "io.livestreamdb.benchmark"}}' "$name")
    else
        label=$($BENCHMARK_ENGINE network inspect --format '{{index .Labels "io.livestreamdb.benchmark"}}' "$name")
    fi
    if [[ $label != "$BENCHMARK_RUN_ID" ]]; then
        echo "Refusing to modify an unowned benchmark resource: $name" >&2
        return 1
    fi
}

benchmark_cleanup() {
    local role name failed=0
    for role in client nginx php mysql; do
        name="$BENCHMARK_PREFIX-$role"
        if $BENCHMARK_ENGINE container inspect "$name" >/dev/null 2>&1; then
            if benchmark_assert_owned container "$name"; then
                $BENCHMARK_ENGINE rm --force "$name" >/dev/null || failed=1
            else
                failed=1
            fi
        fi
    done
    if $BENCHMARK_ENGINE network inspect "$BENCHMARK_PREFIX" >/dev/null 2>&1; then
        if benchmark_assert_owned network "$BENCHMARK_PREFIX"; then
            $BENCHMARK_ENGINE network rm "$BENCHMARK_PREFIX" >/dev/null || failed=1
        else
            failed=1
        fi
    fi
    return "$failed"
}
