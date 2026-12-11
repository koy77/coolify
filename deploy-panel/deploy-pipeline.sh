#!/usr/bin/env bash
# Deploy pipeline: run the selected refs' tests, then deploy only when they pass.
# Started in the background by the host bridge (?api=deploy).
# Usage: deploy-pipeline.sh <pipeline> <test_run> <env> <backend> <frontend> <parser> <tag>
set -uo pipefail

PIPELINE=${1:?pipeline}
RUN=${2:?run}
ENV=${3:?env}
BACKEND=${4:?backend ref}
FRONTEND=${5:?frontend ref}
PARSER=${6:?parser ref}
TAG=${7:?tag}

BASE=/srv/deploy-panel
PASSWORD_FILE="$BASE/PASSWORD"

post() {
  local endpoint=$1 payload=$2
  local pass
  pass=$(cat "$PASSWORD_FILE" 2>/dev/null || true)
  curl -sS --max-time 180 -u "vlad:$pass" -X POST \
    "http://172.17.0.1:8092/?api=$endpoint" \
    -H 'Content-Type: application/json' \
    -d "$payload" >/dev/null 2>&1 || true
}

# run-tests.sh writes runs/<RUN>/status = passed|failed and keeps the full log there.
/usr/bin/env bash "$BASE/run-tests.sh" "$RUN" "$BACKEND" "$FRONTEND" "$PARSER" >/dev/null 2>&1
STATUS=$(cat "$BASE/runs/$RUN/status" 2>/dev/null || echo failed)

if [ "$STATUS" != "passed" ]; then
  post deploy_failed "{\"pipeline\":\"$PIPELINE\",\"test_run\":\"$RUN\"}"
  exit 0
fi

post deploy_start "{\"pipeline\":\"$PIPELINE\",\"test_run\":\"$RUN\",\"env\":\"$ENV\",\"backend\":\"$BACKEND\",\"frontend\":\"$FRONTEND\",\"parser\":\"$PARSER\",\"tag\":\"$TAG\"}"
