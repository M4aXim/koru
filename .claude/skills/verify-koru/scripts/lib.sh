# Shared helpers for the verify-koru scripts. Source it; don't run it.
# Every script takes the run ID as its first argument, because shell state
# does not carry between an agent's Bash calls.

SKILL_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
REPO="$(cd "$SKILL_DIR/../../.." && pwd)"
IMAGE="koru-verify:php8.4"

run_dir()      { echo "$REPO/build/verify/$1"; }
evidence_dir() { echo "$REPO/build/verify-evidence/$1"; }
container()    { echo "koru-verify-$1"; }

die() { echo "error: $*" >&2; exit 1; }

# Loads run.env for run $1, or fails with a hint.
load_run() {
    [ -n "${1:-}" ] || die "give the run ID as the first argument"
    local env_file
    env_file="$(run_dir "$1")/run.env"
    [ -f "$env_file" ] || die "no run '$1' (missing $env_file). Start one with scripts/launch.sh"
    # shellcheck disable=SC1090
    source "$env_file"
}

# Runs a command inside run $1's container, in the site folder. Pass -i first to forward stdin.
in_site() {
    local id="$1"; shift
    local flags=()
    if [ "${1:-}" = "-i" ]; then flags=(-i); shift; fi
    docker exec "${flags[@]}" -w "/app/build/verify/$id/site" "$(container "$id")" "$@"
}

# A TCP port nobody on this machine is listening on.
free_port() {
    node -e 'const s=require("net").createServer();s.listen(0,"127.0.0.1",()=>{console.log(s.address().port);s.close()})'
}
