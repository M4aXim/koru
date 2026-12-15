#!/usr/bin/env bash
# Read-only check: is run <run-id> worth driving? Prints one line per check and
# exits 1 if any fails. Changes nothing.
#
#   scripts/doctor.sh <run-id>
set -uo pipefail
source "$(dirname "$0")/lib.sh"

load_run "${1:-}"
FAILED=0
ok()  { echo "ok    $*"; }
bad() { echo "FAIL  $*"; FAILED=1; }

# 1. Our container, for this run, is up.
STATE="$(docker inspect -f '{{.State.Running}} {{index .Config.Labels "koru-verify"}}' "$CONTAINER" 2>/dev/null)"
[ "$STATE" = "true $RUN_ID" ] && ok "container $CONTAINER running" || bad "container $CONTAINER not running for this run (got: '${STATE:-missing}')"

# 2. The port is ours: Docker publishes this container on it.
PUBLISHED="$(docker port "$CONTAINER" 8080/tcp 2>/dev/null | head -1)"
[ "$PUBLISHED" = "127.0.0.1:$PORT" ] && ok "port $PORT belongs to $CONTAINER" || bad "port $PORT not published by $CONTAINER (got: '${PUBLISHED:-none}')"

# 3. The forum answers with Koru's shell and its stylesheet.
BODY="$(curl -fsS "$BASE_URL/forum" 2>/dev/null)"
grep -q 'class="koru"' <<<"$BODY" && ok "$BASE_URL/forum serves Koru" || bad "$BASE_URL/forum does not serve Koru's shell"
CSS="$(grep -o "$BASE_URL/assets/koru/css/[^']*" <<<"$BODY" | head -1)"
[ -n "$CSS" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' "$CSS")" = 200 ] && ok "koru.css loads" || bad "koru.css missing or not 200 ($CSS)"

# 4. The code served is this checkout (the site's vendor/ links to it).
LINK="$(readlink "$SITE/vendor")"
[ "$LINK" = "../../../../vendor" ] && ok "site uses $(git -C "$REPO" rev-parse --short HEAD) on $(git -C "$REPO" branch --show-current)$(git -C "$REPO" diff --quiet || echo ' (uncommitted changes included)')" \
    || bad "site vendor link is '$LINK', not this checkout"

# 5. Seed data and the admin account are in place.
COUNTS="$("$SKILL_DIR/scripts/sql.sh" "$RUN_ID" "SELECT (SELECT COUNT(*) FROM koru_forums WHERE title IN ('Feedback','Community','Announcements','Help','Project site','Off topic','Lounge')) AS forums, (SELECT COUNT(*) FROM koru_topics) AS topics, (SELECT COUNT(*) FROM auth_identities WHERE secret = '$ADMIN_EMAIL') AS admin" 2>&1)"
grep -q '"forums": 7' <<<"$COUNTS" && ok "seeded forums present" || bad "seeded forums missing: $COUNTS"
grep -q '"admin": 1' <<<"$COUNTS" && ok "admin $ADMIN_EMAIL exists" || bad "admin account missing"
echo "info  $(tr -d ' \n' <<<"$COUNTS")"

# 6. The browser daemon, if started, answers.
if [ -f "$(run_dir "$RUN_ID")/browser.port" ]; then
    WHERE="$("$SKILL_DIR/scripts/browser" "$RUN_ID" where 2>&1)" && ok "browser up; $(head -1 <<<"$WHERE")" || bad "browser not answering: $WHERE"
else
    echo "info  no browser started (scripts/browser $RUN_ID start)"
fi

exit $FAILED
