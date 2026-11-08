#!/usr/bin/env bash
set -euo pipefail
# shellcheck source=.github/scripts/benchmark-common.sh
source "$(dirname -- "${BASH_SOURCE[0]}")/benchmark-common.sh"

benchmark_cleanup
echo "Benchmark server stopped: $BENCHMARK_RUN_ID"
