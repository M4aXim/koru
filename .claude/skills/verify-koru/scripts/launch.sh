#!/usr/bin/env bash
# Builds a throwaway Bonfire site that loads this checkout of Koru, seeds it and
# serves it from its own Docker container on a free port.
#
#   scripts/launch.sh [run-id]
#
# Prints the run ID and URL at the end. Ready means /forum answers 200 with
# Koru's shell and the seeded forums are in the database.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

RUN_ID="${1:-$(date +%Y%m%d-%H%M%S)}"
RUN_DIR="$(run_dir "$RUN_ID")"
SITE="$RUN_DIR/site"
CONTAINER="$(container "$RUN_ID")"
FRAMEWORK="$REPO/vendor/codeigniter4/framework"

[ -e "$RUN_DIR" ] && die "run '$RUN_ID' exists already ($RUN_DIR). Pick another ID or clean it up."
docker info >/dev/null 2>&1 || die "Docker is not running"

echo "== image"
docker build -q -t "$IMAGE" "$REPO" >/dev/null

if [ ! -f "$REPO/vendor/autoload.php" ]; then
    echo "== composer install (vendor/ is missing)"
    docker run --rm -v "$REPO:/app" -w /app --entrypoint composer "$IMAGE" install --no-interaction --prefer-dist
fi

echo "== site skeleton in $SITE"
mkdir -p "$SITE" "$(evidence_dir "$RUN_ID")"
cp -R "$FRAMEWORK/app" "$FRAMEWORK/public" "$FRAMEWORK/writable" "$FRAMEWORK/spark" "$FRAMEWORK/env" "$SITE/"
# As the installation docs say to. The server would send it instead of Koru's.
rm "$SITE/public/robots.txt"
cp "$SKILL_DIR/templates/Paths.php" "$SITE/app/Config/Paths.php"
mkdir -p "$SITE/app/Database/Seeds"
cp "$SKILL_DIR/templates/VerifySeeder.php" "$SITE/app/Database/Seeds/VerifySeeder.php"
# A relative link, so it resolves both on the host and inside the container.
ln -s ../../../../vendor "$SITE/vendor"

PORT="$(free_port)"
BASE_URL="http://localhost:$PORT"
ADMIN_EMAIL="admin@koru.test"
ADMIN_PASSWORD="verify-Koru-2026"

cat > "$RUN_DIR/run.env" <<EOF
RUN_ID=$RUN_ID
PORT=$PORT
BASE_URL=$BASE_URL
CONTAINER=$CONTAINER
SITE=$SITE
EVIDENCE=$(evidence_dir "$RUN_ID")
ADMIN_EMAIL=$ADMIN_EMAIL
ADMIN_PASSWORD=$ADMIN_PASSWORD
EOF

echo "== container $CONTAINER on 127.0.0.1:$PORT"
docker run -d --name "$CONTAINER" --label koru-verify="$RUN_ID" \
    -p "127.0.0.1:$PORT:8080" -v "$REPO:/app" \
    --entrypoint sleep "$IMAGE" infinity >/dev/null

LOG="$RUN_DIR/install.log"
echo "== bf:install (log: $LOG)"
# Answers, in order: URL, drop index.php, driver 3 = SQLite3, database name, table prefix.
printf '%s\ny\n3\nkoru.db\n\n' "$BASE_URL" | in_site "$RUN_ID" -i php spark bf:install >>"$LOG" 2>&1 \
    || { tail -30 "$LOG"; die "bf:install failed"; }
# Migrates every namespace (Koru's too), applies permissions, then asks for the
# superadmin: email, username, first name, last name, password.
printf '%s\nadmin\nAda\nAdmin\n%s\n' "$ADMIN_EMAIL" "$ADMIN_PASSWORD" \
    | in_site "$RUN_ID" -i php spark bf:install --continue >>"$LOG" 2>&1 \
    || { tail -30 "$LOG"; die "bf:install --continue failed"; }

echo "== seed"
in_site "$RUN_ID" php spark db:seed 'App\Database\Seeds\VerifySeeder' >>"$LOG" 2>&1 \
    || { tail -30 "$LOG"; die "seeding failed"; }

echo "== serve"
docker exec -d -w "/app/build/verify/$RUN_ID/site" "$CONTAINER" \
    sh -c 'php spark serve --host 0.0.0.0 --port 8080 > /tmp/serve.log 2>&1'

for _ in $(seq 1 40); do
    if curl -fsS "$BASE_URL/forum" 2>/dev/null | grep -q 'class="koru"'; then
        echo "ready: run $RUN_ID at $BASE_URL/forum (admin: $BASE_URL/admin, $ADMIN_EMAIL / $ADMIN_PASSWORD)"
        exit 0
    fi
    sleep 0.5
done

docker exec "$CONTAINER" cat /tmp/serve.log | tail -20
die "server did not serve /forum. Run scripts/cleanup.sh $RUN_ID"
