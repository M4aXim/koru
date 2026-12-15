#!/usr/bin/env bash
# Sets one setting in run <run-id>'s site .env, the way a site owner configures Koru.
# Each request rereads .env, so no restart is needed.
#
#   scripts/site-env.sh <run-id> koru.home index        set it
#   scripts/site-env.sh <run-id> koru.home              remove it (back to the default)
set -euo pipefail
source "$(dirname "$0")/lib.sh"

load_run "${1:-}"
KEY="${2:-}"
[ -n "$KEY" ] || die "give a key, such as koru.home"

in_site "$RUN_ID" php -r '
[$_, $key] = $argv;
$value = $argv[2] ?? null;
$lines = array_filter(explode("\n", file_get_contents(".env")), fn ($l) => ! preg_match("/^\s*" . preg_quote($key, "/") . "\s*=/", $l));
if ($value !== null) { $lines[] = "$key = $value"; }
file_put_contents(".env", rtrim(implode("\n", $lines)) . "\n");
echo $value === null ? "removed $key\n" : "set $key = $value\n";
' "$KEY" ${3+"$3"}
