#!/usr/bin/env bash
# Tears down one run: its browser, its container and its site folder.
# Keeps the evidence in build/verify-evidence/<run-id>/.
#
#   scripts/cleanup.sh <run-id>
set -uo pipefail
source "$(dirname "$0")/lib.sh"

RUN_ID="${1:-}"
[ -n "$RUN_ID" ] || die "give the run ID"
RUN_DIR="$(run_dir "$RUN_ID")"

# The browser daemon this run started, by the PID it recorded.
if [ -f "$RUN_DIR/browser.pid" ]; then
    BPID="$(cat "$RUN_DIR/browser.pid")"
    kill "$BPID" 2>/dev/null
    for _ in $(seq 1 20); do kill -0 "$BPID" 2>/dev/null || break; sleep 0.25; done
    # Still there after 5 seconds: force it, still by the recorded PID only.
    kill -0 "$BPID" 2>/dev/null && kill -9 "$BPID" 2>/dev/null
    kill -0 "$BPID" 2>/dev/null && echo "browser $BPID would not stop" || echo "stopped browser $BPID"
fi

# Only the container launch.sh made for this run, by name and label.
if docker ps -a --filter "label=koru-verify=$RUN_ID" --format '{{.Names}}' | grep -qx "$(container "$RUN_ID")"; then
    docker rm -f "$(container "$RUN_ID")" >/dev/null && echo "removed container $(container "$RUN_ID")"
fi

# The site folder holds root-owned files written in the container, so remove it from there.
if [ -d "$RUN_DIR" ]; then
    docker run --rm -v "$REPO/build/verify:/v" --entrypoint rm "$IMAGE" -rf "/v/$RUN_ID" 2>/dev/null || rm -rf "$RUN_DIR"
    echo "removed $RUN_DIR"
fi

EVIDENCE="$(evidence_dir "$RUN_ID")"
[ -d "$EVIDENCE" ] && echo "evidence kept: $EVIDENCE"
exit 0
