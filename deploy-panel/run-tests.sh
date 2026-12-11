#!/usr/bin/env bash
# Runs the Dentelo test suites for the selected refs on this server, without deploying.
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
mkdir -p "$DIR"
echo running > "$DIR/status"
exec > >(tee -a "$LOG") 2>&1

export GIT_SSH_COMMAND="ssh -i $KEY -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new -o ConnectTimeout=30"
export GIT_BASE=git@github.com:dentelo-fr
export COMPOSE_PROJECT_NAME="paneltest-$RUN_ID"
export COMPOSE_FILE=docker-compose.yml:docker-compose.ci.yml
export BIND_ADDRESS=127.0.0.1
export WEB_PORT=18086 FRONT_PORT=13001 PARSER_PORT=13002 REDIS_PORT=16380 ADMINER_PORT=18087

cleanup() {
  code=$?
  cd "$DIR/repo" 2>/dev/null && docker compose down -v --remove-orphans >>"$LOG" 2>&1 || true
  docker volume rm "paneltest-nm-$RUN_ID" >>"$LOG" 2>&1 || true
  if [ "$code" -eq 0 ]; then
    echo passed > "$DIR/status"
  else
    echo failed > "$DIR/status"
  fi
  echo "EXIT=$code" >>"$LOG"
}
trap cleanup EXIT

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

echo "== env files =="
./scripts/env.sh

echo "== build app + parser =="
docker compose build app parser

echo "== start db, redis, app =="
docker compose up -d --wait db redis app

echo "== composer install =="
docker compose exec -T app composer install --no-interaction --prefer-dist --ignore-platform-req=php

echo "== migrate dentelo_test =="
docker compose exec -T -e DB_DATABASE=dentelo_test app php artisan migrate --force

echo "== backend phpunit =="
docker compose exec -T -e DB_DATABASE=dentelo_test app ./vendor/bin/phpunit --configuration phpunit.xml --colors=never

echo "== frontend checks =="
NODE_VER=$(cat dentelo-web/.nvmrc 2>/dev/null || echo 20)
NODE_VER=${NODE_VER#v}
docker run --rm \
  -v "$PWD/dentelo-web:/app" \
  -v "paneltest-nm-$RUN_ID:/app/node_modules" \
  -w /app \
  "node:${NODE_VER}-alpine" \
  sh -c 'npm ci --no-audit --no-fund \
    && npx tsc --noEmit -p tsconfig.json \
    && npm run lint \
    && if node -e "process.exit(require(\"./package.json\").scripts.test ? 0 : 1)"; then npm test; else echo "no frontend test script"; fi'

echo "== done =="
