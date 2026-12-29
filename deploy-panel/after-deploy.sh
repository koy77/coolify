#!/usr/bin/env bash
# Watches a blue-green deploy of one environment, flips Apache only when the new colour is healthy.
#
# Started in the background by the host bridge (?api=deploy_start -> perform_deploy) when the
# environment has colours in config/environments.yml. The active colour keeps serving traffic while
# this runs; the switch is a rewrite of two include files plus `${APACHECTL} graceful`.
#
# Usage: after-deploy.sh <env> <pipeline> <deployment> <color> <api_port> <front_port>
# Result: POST ?api=deploy_result with finished|deploy_failed, the active colour and switched flag.
set -uo pipefail

ENV=${1:?env}
PIPELINE=${2:?pipeline}
DEPLOYMENT=${3:?deployment}
COLOR=${4:?color}
API_PORT=${5:?api port}
FRONT_PORT=${6:?front port}

BASE=/srv/deploy-panel
PASSWORD_FILE="$BASE/PASSWORD"
TOKEN_FILE=/data/coolify/app/storage/app/coolify-api-token
COOLIFY_API=http://10.66.66.1:8090/api/v1
SNIPPETS=/etc/apache2/snippets
APACHECTL=$(command -v apachectl || echo /usr/sbin/apachectl)
API_SNIPPET="$SNIPPETS/dentelo-$ENV-api.conf"
FRONT_SNIPPET="$SNIPPETS/dentelo-$ENV-front.conf"

log() { echo "$(date -u +%Y-%m-%dT%H:%M:%SZ) $*"; }

post_result() {
  local payload=$1
  local pass
  pass=$(cat "$PASSWORD_FILE" 2>/dev/null || true)
  curl -sS --max-time 60 -u "vlad:$pass" -X POST \
    "http://172.17.0.1:8092/?api=deploy_result" \
    -H 'Content-Type: application/json' \
    -d "$payload" >/dev/null 2>&1 || true
}

fail() {
  local message=$1
  log "FAILED: $message"
  post_result "{\"pipeline\":\"$PIPELINE\",\"deployment\":\"$DEPLOYMENT\",\"status\":\"deploy_failed\",\"color\":\"$COLOR\",\"switched\":false,\"error\":\"$message\"}"
  exit 1
}

healthy() {
  local code
  code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 "http://127.0.0.1:$API_PORT/login" 2>/dev/null || true)
  [ "$code" = "200" ] || return 1
  code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 "http://127.0.0.1:$FRONT_PORT/" 2>/dev/null || true)
  [ "$code" = "200" ] || return 1
  return 0
}

log "watching deployment $DEPLOYMENT ($ENV/$COLOR, ports $API_PORT/$FRONT_PORT)"

# 1. Wait for Coolify. A failed deployment leaves the current colour untouched.
TOKEN=$(cat "$TOKEN_FILE" 2>/dev/null || true)
[ -n "$TOKEN" ] || fail "Coolify API token is missing"
STATUS=""
for _ in $(seq 1 60); do
  STATUS=$(curl -s --max-time 15 -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
    "$COOLIFY_API/deployments/$DEPLOYMENT" 2>/dev/null \
    | python3 -c 'import json,sys; print(json.load(sys.stdin).get("status",""))' 2>/dev/null || true)
  case "$STATUS" in
    finished) break ;;
    failed|cancelled|cancelled-by-user|skipped) fail "deployment $STATUS" ;;
  esac
  sleep 20
done
[ "$STATUS" = "finished" ] || fail "deployment timeout (last status: ${STATUS:-unknown})"
log "deployment finished"

# 2. Health of the new colour on its own ports, before any traffic moves.
for _ in $(seq 1 40); do
  if healthy; then
    log "colour $COLOR is healthy"
    break
  fi
  sleep 3
done
if ! healthy; then
  fail "health check failed on ports $API_PORT/$FRONT_PORT"
fi

# 3. Flip Apache. Keep the previous snippets; restore them if configtest fails.
mkdir -p "$SNIPPETS"
[ -f "$API_SNIPPET" ] && cp -a "$API_SNIPPET" "$API_SNIPPET.prev"
[ -f "$FRONT_SNIPPET" ] && cp -a "$FRONT_SNIPPET" "$FRONT_SNIPPET.prev"

cat > "$API_SNIPPET" <<CONF
# Blue-green switch: active colour of the $ENV API (backend/admin).
# Rewrite this file and run "${APACHECTL} configtest && ${APACHECTL} graceful" to flip.
ProxyPass / http://127.0.0.1:$API_PORT/
ProxyPassReverse / http://127.0.0.1:$API_PORT/
CONF
cat > "$FRONT_SNIPPET" <<CONF
# Blue-green switch: active colour of the $ENV frontend.
# Rewrite this file and run "${APACHECTL} configtest && ${APACHECTL} graceful" to flip.
ProxyPass / http://127.0.0.1:$FRONT_PORT/
ProxyPassReverse / http://127.0.0.1:$FRONT_PORT/
CONF

if ! ${APACHECTL} configtest >/dev/null 2>&1; then
  [ -f "$API_SNIPPET.prev" ] && mv -f "$API_SNIPPET.prev" "$API_SNIPPET" || rm -f "$API_SNIPPET"
  [ -f "$FRONT_SNIPPET.prev" ] && mv -f "$FRONT_SNIPPET.prev" "$FRONT_SNIPPET" || rm -f "$FRONT_SNIPPET"
  fail "${APACHECTL} configtest failed after switching to $COLOR"
fi
if ! ${APACHECTL} graceful >/dev/null 2>&1; then
  fail "${APACHECTL} graceful failed after switching to $COLOR"
fi
rm -f "$API_SNIPPET.prev" "$FRONT_SNIPPET.prev"
log "apache switched to $COLOR ($API_PORT/$FRONT_PORT)"

# 4. Remember the active colour for the next deploy.
printf '{"color":"%s","deployment":"%s","at":"%s"}\n' "$COLOR" "$DEPLOYMENT" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" \
  > "$BASE/config/active-$ENV.json"

post_result "{\"pipeline\":\"$PIPELINE\",\"deployment\":\"$DEPLOYMENT\",\"status\":\"finished\",\"color\":\"$COLOR\",\"active_color\":\"$COLOR\",\"switched\":true}"
log "done: $ENV is serving $COLOR"
