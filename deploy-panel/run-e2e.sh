#!/usr/bin/env bash
# Browser tests (Playwright, dentelo-web/e2e) for the selected refs, run the way `make e2e` runs them
# on a laptop: dentelo-infra master and its scripts/e2e.sh, the production images built from the
# selected refs, and a throwaway MariaDB, Redis and Mailpit (compose project dentelo-e2e). No
# environment database is reachable: docker-compose.e2e.yml pins the database and Redis hosts of
# every service to the stack itself.
#
# Started in the background by the host bridge (?api=e2e_run). One run at a time (.e2e.lock): the
# stack has fixed names, subnets and ports. Deploy test runs take another lock and are never blocked.
#
# Usage: run-e2e.sh <run_id> <backend_ref> <frontend_ref>
set -uo pipefail

RUN_ID=${1:?run id}
BACKEND_REF=${2:?backend ref}
FRONTEND_REF=${3:?frontend ref}

BASE=/srv/deploy-panel
DIR="$BASE/e2e/$RUN_ID"
LOG="$DIR/run.log"
KEY=/home/vlad/.ssh/dentelo_deploy
TAG="e2e-$RUN_ID"
# A stuck build or browser must not hold the lock forever.
MAX_DURATION=60m
LOCKED=0

mkdir -p "$DIR"
echo running > "$DIR/status"
# Before this line errors land in runner.out (the bridge redirects there); from here on, in run.log.
exec >>"$LOG" 2>&1

export GIT_SSH_COMMAND="ssh -i $KEY -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new -o ConnectTimeout=30"
export GIT_BASE=git@github.com:dentelo-fr
# Own image tags, removed after the run: the deploy images and Coolify's image retention never see them.
export RELEASE_TAG="$TAG"

finish() {
  code=$?
  trap - EXIT
  if [ "$LOCKED" = 1 ]; then
    if [ -d "$DIR/repo/e2e-artifacts" ]; then
      rm -rf "$DIR/artifacts"
      mv "$DIR/repo/e2e-artifacts" "$DIR/artifacts"
      if [ -f "$DIR/artifacts/compose.log" ]; then
        gzip -f "$DIR/artifacts/compose.log"
      fi
      # The spec sources tell a test.fail() (expected failure) from a real one in playwright.log.
      if [ -d "$DIR/repo/dentelo-web/e2e/tests" ]; then
        mkdir -p "$DIR/artifacts/e2e-specs" && cp -r "$DIR/repo/dentelo-web/e2e/tests" "$DIR/artifacts/e2e-specs/" || true
      fi
    fi
    # scripts/e2e.sh removes its stack itself; this covers a stop before it got that far.
    if [ -f "$DIR/repo/scripts/e2e.sh" ]; then
      (cd "$DIR/repo" && bash ./scripts/e2e.sh down) >/dev/null 2>&1 || true
    fi
    docker image rm "dentelo-api:$TAG" "dentelo-web:$TAG" "dentelo-front:$TAG" "dentelo-e2e:$TAG" >/dev/null 2>&1 || true
    rm -rf "$DIR/repo"
  fi
  if [ -f "$DIR/cancelled" ]; then
    echo cancelled > "$DIR/status"
  elif [ "$code" -eq 0 ]; then
    echo passed > "$DIR/status"
  else
    echo failed > "$DIR/status"
  fi
  date +%s > "$DIR/finished"
  echo "EXIT=$code"
}
trap finish EXIT
trap 'exit 143' TERM INT

exec 9>"$BASE/.e2e.lock"
if ! flock -n 9; then
  echo "Another e2e run is already in progress."
  exit 1
fi
LOCKED=1

set -e
cd "$DIR"
rm -rf repo
echo "== clone dentelo-infra (master) =="
git clone --depth 1 --branch master git@github.com:dentelo-fr/dentelo-infra.git repo
cd repo

echo "== fetch sources: backend=$BACKEND_REF frontend=$FRONTEND_REF =="
BACKEND_REF="$BACKEND_REF" FRONTEND_REF="$FRONTEND_REF" ./scripts/fetch-sources.sh --only backend,frontend
printf '{"infra":"%s","backend":"%s","frontend":"%s"}\n' \
  "$(git rev-parse HEAD)" "$(git -C Dentelo rev-parse HEAD)" "$(git -C dentelo-web rev-parse HEAD)" > "$DIR/shas.json"

echo "== e2e: scripts/e2e.sh, the same script as make e2e =="
E2E_BACKEND_CONTEXT=./Dentelo E2E_FRONTEND_CONTEXT=./dentelo-web \
  timeout --signal=TERM --kill-after=60s "$MAX_DURATION" bash ./scripts/e2e.sh
