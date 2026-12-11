#!/usr/bin/env bash
# Refresh the bare mirrors used by the deploy panel's branch lists.
# The panel itself only reads for-each-ref, so requests stay fast.
set -u

BASE=/srv/deploy-panel/cache/git
KEY=/home/vlad/.ssh/dentelo_deploy
export GIT_SSH_COMMAND="ssh -i $KEY -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new -o ConnectTimeout=20"
mkdir -p "$BASE"

for repo in Dentelo dentelo-web parser; do
  dir="$BASE/$repo.git"
  url="git@github.com:dentelo-fr/$repo.git"
  if [ ! -d "$dir/objects" ]; then
    timeout 300 git clone --bare --filter=blob:none "$url" "$dir" >/dev/null 2>&1 || rm -rf "$dir"
  else
    timeout 90 git -C "$dir" fetch --prune --force --filter=blob:none "$url" '+refs/heads/*:refs/heads/*' >/dev/null 2>&1
  fi
done
