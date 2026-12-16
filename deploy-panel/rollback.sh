#!/usr/bin/env bash
# Switches Apache back to the other colour of a blue-green environment after checking that
# colour still answers on its own ports. Used by the bridge ?api=rollback (panel one-click rollback).
#
# Usage: rollback.sh <env> <from_color> <to_color> <api_port> <front_port> [deployment]
# Output: one JSON line on stdout with ok/status/error/... and the action log.
set -uo pipefail

ENV=${1:?env}
FROM_COLOR=${2:?from color}
TO_COLOR=${3:?to color}
API_PORT=${4:?api port}
FRONT_PORT=${5:?front port}
DEPLOYMENT=${6:-}

BASE=/srv/deploy-panel
SNIPPETS=/etc/apache2/snippets
APACHECTL=$(command -v apachectl || echo /usr/sbin/apachectl)
API_SNIPPET="$SNIPPETS/dentelo-$ENV-api.conf"
FRONT_SNIPPET="$SNIPPETS/dentelo-$ENV-front.conf"
LOG=""

log() { LOG="${LOG}$(date -u +%Y-%m-%dT%H:%M:%SZ) $*"$'\n'; }

emit() {
  local status=$1
  local error=${2:-}
  python3 - "$status" "$error" "$ENV" "$FROM_COLOR" "$TO_COLOR" "$API_PORT" "$FRONT_PORT" "$DEPLOYMENT" "$LOG" <<'PY'
import json, sys
status, error, env, from_color, to_color, api_port, front_port, deployment, log = sys.argv[1:10]
print(json.dumps({
    "ok": status == "ok",
    "status": status,
    "error": error,
    "env": env,
    "from_color": from_color,
    "to_color": to_color,
    "api_port": int(api_port) if api_port.isdigit() else 0,
    "front_port": int(front_port) if front_port.isdigit() else 0,
    "deployment": deployment,
    "log": log,
}, ensure_ascii=False))
PY
}

fail() {
  local message=$1
  log "FAILED: $message"
  emit "failed" "$message"
  exit 1
}

[[ "$ENV" =~ ^[A-Za-z0-9_-]+$ ]] || fail "invalid env"
[[ "$FROM_COLOR" =~ ^[A-Za-z0-9_-]+$ ]] || fail "invalid from colour"
[[ "$TO_COLOR" =~ ^[A-Za-z0-9_-]+$ ]] || fail "invalid to colour"
[[ "$API_PORT" =~ ^[0-9]+$ && "$FRONT_PORT" =~ ^[0-9]+$ ]] || fail "invalid ports"
if [ -n "$DEPLOYMENT" ] && ! [[ "$DEPLOYMENT" =~ ^[a-z0-9]{10,40}$ ]]; then
  fail "invalid deployment id"
fi

healthy() {
  local code
  code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 "http://127.0.0.1:$API_PORT/login" 2>/dev/null || true)
  [ "$code" = "200" ] || return 1
  code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 "http://127.0.0.1:$FRONT_PORT/" 2>/dev/null || true)
  [ "$code" = "200" ] || return 1
  return 0
}

restore_prev() {
  if [ -f "$API_SNIPPET.prev" ]; then mv -f "$API_SNIPPET.prev" "$API_SNIPPET"; else rm -f "$API_SNIPPET"; fi
  if [ -f "$FRONT_SNIPPET.prev" ]; then mv -f "$FRONT_SNIPPET.prev" "$FRONT_SNIPPET"; else rm -f "$FRONT_SNIPPET"; fi
}

log "rollback $ENV: $FROM_COLOR -> $TO_COLOR (ports $API_PORT/$FRONT_PORT)"

# 1. The previous colour must still answer on its own ports before any traffic moves.
ok=0
for _ in 1 2 3 4 5; do
  if healthy; then ok=1; break; fi
  sleep 1
done
if [ "$ok" != "1" ]; then
  fail "previous colour $TO_COLOR is not healthy on ports $API_PORT/$FRONT_PORT"
fi
log "colour $TO_COLOR is healthy"

# 2. Flip Apache. Keep the previous snippets; restore them if configtest fails.
mkdir -p "$SNIPPETS"
API_TMP="$API_SNIPPET.tmp.$$"
FRONT_TMP="$FRONT_SNIPPET.tmp.$$"
cat > "$API_TMP" <<CONF
# Blue-green switch: active colour of the $ENV API (backend/admin).
# Rewrite this file and run "${APACHECTL} configtest && ${APACHECTL} graceful" to flip.
ProxyPass / http://127.0.0.1:$API_PORT/
ProxyPassReverse / http://127.0.0.1:$API_PORT/
CONF
cat > "$FRONT_TMP" <<CONF
# Blue-green switch: active colour of the $ENV frontend.
# Rewrite this file and run "${APACHECTL} configtest && ${APACHECTL} graceful" to flip.
ProxyPass / http://127.0.0.1:$FRONT_PORT/
ProxyPassReverse / http://127.0.0.1:$FRONT_PORT/
CONF

[ -f "$API_SNIPPET" ] && cp -a "$API_SNIPPET" "$API_SNIPPET.prev"
[ -f "$FRONT_SNIPPET" ] && cp -a "$FRONT_SNIPPET" "$FRONT_SNIPPET.prev"
if ! mv -f "$API_TMP" "$API_SNIPPET"; then
  rm -f "$API_TMP" "$FRONT_TMP"
  fail "cannot write $API_SNIPPET"
fi
if ! mv -f "$FRONT_TMP" "$FRONT_SNIPPET"; then
  rm -f "$FRONT_TMP"
  restore_prev
  fail "cannot write $FRONT_SNIPPET"
fi

if ! "$APACHECTL" configtest >/dev/null 2>&1; then
  restore_prev
  fail "apachectl configtest failed after switching to $TO_COLOR"
fi
if ! "$APACHECTL" graceful >/dev/null 2>&1; then
  restore_prev
  "$APACHECTL" graceful >/dev/null 2>&1 || true
  fail "apachectl graceful failed after switching to $TO_COLOR"
fi
log "apache switched to $TO_COLOR ($API_PORT/$FRONT_PORT)"

# 3. Remember the active colour (and where it came from) for the next deploy and the UI.
AT=$(date -u +%Y-%m-%dT%H:%M:%SZ)
ACTIVE_TMP="$BASE/config/active-$ENV.json.tmp.$$"
if ! python3 - "$TO_COLOR" "$DEPLOYMENT" "$AT" "$FROM_COLOR" > "$ACTIVE_TMP" <<'PY'
import json, sys
to_color, deployment, at, from_color = sys.argv[1:5]
print(json.dumps({"color": to_color, "deployment": deployment, "at": at, "rolled_back_from": from_color}))
PY
then
  rm -f "$ACTIVE_TMP"
  restore_prev
  "$APACHECTL" graceful >/dev/null 2>&1 || true
  fail "cannot write active-$ENV.json"
fi
if ! mv -f "$ACTIVE_TMP" "$BASE/config/active-$ENV.json"; then
  rm -f "$ACTIVE_TMP"
  restore_prev
  "$APACHECTL" graceful >/dev/null 2>&1 || true
  fail "cannot write active-$ENV.json"
fi
rm -f "$API_SNIPPET.prev" "$FRONT_SNIPPET.prev"

log "rollback done: $ENV now serving $TO_COLOR"
emit "ok"
