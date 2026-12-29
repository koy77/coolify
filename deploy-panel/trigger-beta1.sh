#!/usr/bin/env bash
# CI trigger for the beta1 deploy panel, installed as /usr/local/sbin/dentelo-beta1-deploy.
# Called over SSH by GitHub Actions on pushes to Dentelo beta and dentelo-web preprod.
# Sends the same request as the Deploy button plus "supersede": a running beta1 pipeline
# and its Coolify deployment are cancelled before the new deploy starts.
set -euo pipefail

pass=$(sudo -n cat /srv/deploy-panel/PASSWORD)

if [ "${1:-}" = "--check" ]; then
  curl -fsS --max-time 30 -u "vlad:$pass" "http://172.17.0.1:8092/?api=apps" >/dev/null
  echo "deploy panel reachable"
  exit 0
fi

curl -sS --fail-with-body --max-time 120 -u "vlad:$pass" \
  -X POST "http://172.17.0.1:8092/?api=deploy" \
  -H 'Content-Type: application/json' \
  -d '{"env":"beta1","backend":"beta","frontend":"preprod","parser":"master","supersede":true}'
echo
