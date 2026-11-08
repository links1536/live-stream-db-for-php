#!/usr/bin/env bash
set -euo pipefail
# shellcheck source=.github/scripts/benchmark-common.sh
source "$(dirname -- "${BASH_SOURCE[0]}")/benchmark-common.sh"

benchmark_assert_owned container "$BENCHMARK_PREFIX-php"
benchmark_assert_owned network "$BENCHMARK_PREFIX"
fixture=$($BENCHMARK_ENGINE exec "$BENCHMARK_PREFIX-php" cat /tmp/benchmark-fixture.json)
commit=$($BENCHMARK_ENGINE image inspect --format '{{index .Config.Labels "io.livestreamdb.source-revision"}}' "$BENCHMARK_APP_IMAGE")
temporary=/dev/null
if [[ ${BENCHMARK_PROBE:-0} != 1 ]]; then
    mkdir -p -- "$BENCHMARK_RESULTS"
    temporary=$(mktemp "$BENCHMARK_RESULTS/result.XXXXXX")
    trap 'rm -f -- "$temporary"' EXIT
fi
status=0
$BENCHMARK_ENGINE run --rm --name "$BENCHMARK_PREFIX-client" --label "$BENCHMARK_LABEL" \
    --network "$BENCHMARK_PREFIX" --env "BENCHMARK_FIXTURE=$fixture" \
    --env "BENCHMARK_COMMIT=$commit" \
    --env "BENCHMARK_ITERATIONS=${BENCHMARK_ITERATIONS:-200}" \
    --env "BENCHMARK_WARMUP=${BENCHMARK_WARMUP:-20}" \
    "$BENCHMARK_APP_IMAGE" php sandbox/Benchmark/run.php > "$temporary" || status=$?
if [[ $temporary != /dev/null ]]; then
    mv -f -- "$temporary" "$BENCHMARK_RESULTS/result.json"
    echo "Benchmark result: $BENCHMARK_RESULTS/result.json"
fi
exit "$status"
