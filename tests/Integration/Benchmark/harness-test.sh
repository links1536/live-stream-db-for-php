#!/usr/bin/env bash
set -euo pipefail
# shellcheck source=.github/scripts/benchmark-common.sh
source "$(dirname -- "${BASH_SOURCE[0]}")/../../../.github/scripts/benchmark-common.sh"

expect_failure() {
    if "$@" >/dev/null 2>&1; then
        echo 'Expected a failure, but the operation succeeded.' >&2
        exit 1
    fi
}

before=$($BENCHMARK_ENGINE container inspect --format '{{.Id}}' "$BENCHMARK_PREFIX-php")
expect_failure bash "$BENCHMARK_ROOT/.github/scripts/benchmark-server-run.sh"
after=$($BENCHMARK_ENGINE container inspect --format '{{.Id}}' "$BENCHMARK_PREFIX-php")
[[ $before == "$after" ]]
expect_failure "$BENCHMARK_ENGINE" exec --env DB_NAME=production "$BENCHMARK_PREFIX-php" php sandbox/Benchmark/seed.php
expect_failure "$BENCHMARK_ENGINE" exec "$BENCHMARK_PREFIX-php" php sandbox/Benchmark/seed.php

expect_failure env BENCHMARK_ITERATIONS=0 bash "$BENCHMARK_ROOT/.github/scripts/benchmark-client-run.sh"
python3 - "$BENCHMARK_RESULTS/result.json" <<'PY'
import json, sys
assert json.load(open(sys.argv[1]))['status'] == 'failed'
PY

# ソースが不足する起動を隔離ディレクトリで実行し、作成済みネットワークの回収を確認する。
temporary=$(mktemp -d "$BENCHMARK_RESULTS/startup.XXXXXX")
mkdir -p "$temporary/.github/scripts"
cp "$BENCHMARK_ROOT/.github/scripts/benchmark-common.sh" \
    "$BENCHMARK_ROOT/.github/scripts/benchmark-server-run.sh" "$temporary/.github/scripts/"
failure_id="failure-$$"
expect_failure env "BENCHMARK_RUN_ID=$failure_id" bash "$temporary/.github/scripts/benchmark-server-run.sh"
expect_failure "$BENCHMARK_ENGINE" network inspect "livestreamdb-benchmark-$failure_id"
rm -f -- "$temporary/.github/scripts/benchmark-common.sh" "$temporary/.github/scripts/benchmark-server-run.sh"
rmdir -- "$temporary/.github/scripts" "$temporary/.github" "$temporary"

foreign_id="guard-$$"
foreign_network="livestreamdb-benchmark-$foreign_id"
$BENCHMARK_ENGINE network create --label io.livestreamdb.benchmark=foreign "$foreign_network" >/dev/null
trap '$BENCHMARK_ENGINE network rm "$foreign_network" >/dev/null 2>&1 || true' EXIT
expect_failure env "BENCHMARK_RUN_ID=$foreign_id" bash "$BENCHMARK_ROOT/.github/scripts/benchmark-server-stop.sh"
$BENCHMARK_ENGINE network inspect "$foreign_network" >/dev/null
$BENCHMARK_ENGINE network rm "$foreign_network" >/dev/null
trap - EXIT

$BENCHMARK_ENGINE exec "$BENCHMARK_PREFIX-nginx" cp /etc/nginx/conf.d/default.conf /tmp/benchmark-default.conf
trap '
    $BENCHMARK_ENGINE exec "$BENCHMARK_PREFIX-nginx" cp /tmp/benchmark-default.conf /etc/nginx/conf.d/default.conf
    $BENCHMARK_ENGINE exec "$BENCHMARK_PREFIX-nginx" nginx -s reload
' EXIT
for response in 'return 503;' "default_type application/json; return 200 '{}';"; do
    printf 'server { listen 80; location / { %s } }\n' "$response" \
        | $BENCHMARK_ENGINE exec -i "$BENCHMARK_PREFIX-nginx" sh -c 'cat > /etc/nginx/conf.d/default.conf'
    $BENCHMARK_ENGINE exec "$BENCHMARK_PREFIX-nginx" nginx -s reload
    sleep 1
    expect_failure env BENCHMARK_ITERATIONS=2 BENCHMARK_WARMUP=0 \
        bash "$BENCHMARK_ROOT/.github/scripts/benchmark-client-run.sh"
    python3 - "$BENCHMARK_RESULTS/result.json" <<'PY'
import json, sys
result = json.load(open(sys.argv[1]))
assert result['status'] == 'failed'
assert len(result['scenarios']) == 2
assert all(item['successes'] == 0 and item['failures'] == 2 for item in result['scenarios'].values())
PY
done
echo 'Harness checks passed: duplicate start, DB guards, invalid configuration, startup cleanup, ownership, HTTP 503, invalid JSON.'
