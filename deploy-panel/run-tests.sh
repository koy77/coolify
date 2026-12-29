#!/usr/bin/env bash
# Runs the Dentelo test suites in the images the deploy will run, without deploying.
#
# The backend tests run in the `test` stage of docker/php/api.Dockerfile: the same PHP base, extensions
# and ini as the production image, plus the dev dependencies and tests/ (the production stages strip
# both). The frontend checks run in the `build` stage of docker/front/Dockerfile, the stage that
# produces the deployed front. The database is the throwaway MariaDB of docker-compose.ci.yml: an
# environment database is never touched.
#
# Usage: run-tests.sh <run_id> <backend_ref> <frontend_ref> <parser_ref>
set -uo pipefail

RUN_ID=${1:?run id}
BACKEND_REF=${2:?backend ref}
FRONTEND_REF=${3:?frontend ref}
PARSER_REF=${4:?parser ref}

BASE=/srv/deploy-panel
DIR="$BASE/runs/$RUN_ID"
LOG="$DIR/test.log"
KEY=/home/vlad/.ssh/dentelo_deploy
TAG="paneltest-$RUN_ID"
mkdir -p "$DIR"
echo running > "$DIR/status"
exec > >(tee -a "$LOG") 2>&1

export GIT_SSH_COMMAND="ssh -i $KEY -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new -o ConnectTimeout=30"
export GIT_BASE=git@github.com:dentelo-fr
export COMPOSE_PROJECT_NAME="paneltest-$RUN_ID"
# Only db and redis are published; the ports keep the run away from the live stacks.
export BIND_ADDRESS=127.0.0.1
export WEB_PORT=18086 FRONT_PORT=13001 PARSER_PORT=13002 REDIS_PORT=16380 ADMINER_PORT=18087
# The deploy images are built with this tag. docker-compose.coolify.yml requires these at parse time.
export RELEASE_TAG="$TAG"
export APP_KEY="base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA="
export JWT_SECRET="panel-tests-jwt-secret-0123456789abcdef0123456789abcdef"
export DB_PASSWORD="ci-only-dummy-password"
export DB_DATABASE=dentelo_test
export DB_USERNAME=root
export NEXT_PUBLIC_API_URL="http://127.0.0.1:${WEB_PORT}"
export NEXT_PUBLIC_API_KEY="panel-tests-api-key"
# next.config.mjs puts this hostname into images.remotePatterns; empty breaks `next build`.
export NEXT_PUBLIC_IMAGE_HOSTNAME="localhost"

# Environment of the backend test container. phpunit.xml forces APP_ENV and the database name; the
# rest (app key, JWT secret, Redis) has no .env inside the image and comes from here.
BACKEND_ENV=(
  -e APP_ENV=testing
  -e DB_HOST=db -e DB_PORT=3306 -e DB_SOCKET=
  -e DB_DATABASE=dentelo_test -e DB_USERNAME=root -e DB_PASSWORD="$DB_PASSWORD"
  -e REDIS_HOST=redis -e REDIS_PORT=6379
  -e APP_KEY="$APP_KEY"
  -e JWT_SECRET="$JWT_SECRET"
)

cleanup() {
  code=$?
  cd "$DIR/repo" 2>/dev/null && docker compose down -v --remove-orphans >>"$LOG" 2>&1 || true
  docker image rm "dentelo-api:${TAG}-test" "dentelo-front:${TAG}-test" \
    "dentelo-api:$TAG" "dentelo-web:$TAG" "dentelo-front:$TAG" "dentelo-parser:$TAG" >>"$LOG" 2>&1 || true
  if [ "$code" -eq 0 ]; then
    echo passed > "$DIR/status"
  else
    echo failed > "$DIR/status"
  fi
  echo "EXIT=$code" >>"$LOG"
}
trap cleanup EXIT
trap 'exit 143' TERM INT

exec 9>"$BASE/.test.lock"
if ! flock -n 9; then
  echo "Another test run is already in progress." >&2
  echo failed > "$DIR/status"
  exit 1
fi

set -e
cd "$DIR"
rm -rf repo
echo "== clone dentelo-infra =="
git clone --depth 1 --branch master git@github.com:dentelo-fr/dentelo-infra.git repo
cd repo

echo "== fetch sources: backend=$BACKEND_REF frontend=$FRONTEND_REF parser=$PARSER_REF =="
BACKEND_REF="$BACKEND_REF" FRONTEND_REF="$FRONTEND_REF" PARSER_REF="$PARSER_REF" ./scripts/fetch-sources.sh

echo "== build the deploy images (docker-compose.coolify.yml: api, web, front, parser) =="
docker compose -f docker-compose.coolify.yml build

echo "== build the test images (api test stage, front build stage) =="
docker build --target test -f docker/php/api.Dockerfile -t "dentelo-api:${TAG}-test" Dentelo
docker build --target build -f docker/front/Dockerfile \
  --build-arg NEXT_PUBLIC_API_URL="$NEXT_PUBLIC_API_URL" \
  --build-arg NEXT_PUBLIC_API_KEY="$NEXT_PUBLIC_API_KEY" \
  --build-arg NEXT_PUBLIC_IMAGE_HOSTNAME="$NEXT_PUBLIC_IMAGE_HOSTNAME" \
  -t "dentelo-front:${TAG}-test" dentelo-web

echo "== throwaway database and redis (docker-compose.ci.yml) =="
docker compose -f docker-compose.coolify.yml -f docker-compose.ci.yml up -d --wait db redis

echo "== migrate dentelo_test =="
docker run --rm --network "${COMPOSE_PROJECT_NAME}_default" "${BACKEND_ENV[@]}" \
  "dentelo-api:${TAG}-test" php artisan migrate --force

echo "== backend phpunit, inside the test image =="
docker run --rm --network "${COMPOSE_PROJECT_NAME}_default" "${BACKEND_ENV[@]}" \
  "dentelo-api:${TAG}-test"

echo "== frontend checks, inside the build stage of the front image =="
docker run --rm "dentelo-front:${TAG}-test" sh -lc '
  npx tsc --noEmit -p tsconfig.json \
  && npm run lint \
  && if node -e "process.exit(require(\"./package.json\").scripts.test ? 0 : 1)"; then npm test; else echo "no frontend test script"; fi'

echo "== done =="
