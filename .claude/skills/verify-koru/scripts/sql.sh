#!/usr/bin/env bash
# Runs one SQL statement against run <run-id>'s SQLite database and prints rows as JSON.
# Use it to check side effects (rows written by a form) and to set preconditions.
#
#   scripts/sql.sh <run-id> "SELECT id, title, slug FROM koru_forums"
set -euo pipefail
source "$(dirname "$0")/lib.sh"

load_run "${1:-}"
SQL="${2:-}"
[ -n "$SQL" ] || die "give a SQL statement"

in_site "$RUN_ID" php -r '
$db = new PDO("sqlite:writable/koru.db");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$st = $db->query($argv[1]);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);
echo $rows === [] ? "(no rows; " . $st->rowCount() . " changed)\n" : json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
' "$SQL"
