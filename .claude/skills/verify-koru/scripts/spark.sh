#!/usr/bin/env bash
# Runs `php spark ...` in run <run-id>'s site, as a site owner would on their server.
# Prints the command's output and exits with its exit code.
#
#   scripts/spark.sh <run-id> koru:recount
set -uo pipefail
source "$(dirname "$0")/lib.sh"

load_run "${1:-}"
shift
in_site "$RUN_ID" php spark "$@"
