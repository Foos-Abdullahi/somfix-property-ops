#!/bin/bash
# Pull-based auto deploy, run by a cPanel cron job every minute.
# If origin/sandbox has a new commit, fast-forward the cPanel repo to it and run the same
# deploy script that .cpanel.yml uses. Does nothing when there is nothing new.
set -u

REPO=/home/somfix/repositories/somfix-property-ops
BRANCH=sandbox
LOG=/home/somfix/cron-deploy.log
LOCK=/home/somfix/cron-deploy.lock
GIT=/usr/bin/git

log() { printf '%s %s\n' "$(/bin/date -u +%Y-%m-%dT%H:%M:%SZ)" "$*" >> "$LOG"; }

exec 9>"$LOCK"
/usr/bin/flock -n 9 || exit 0

cd "$REPO" || { log "repo missing: $REPO"; exit 1; }

"$GIT" fetch --quiet origin "$BRANCH" 2>>"$LOG" || { log "fetch failed"; exit 1; }

local_sha=$("$GIT" rev-parse HEAD)
remote_sha=$("$GIT" rev-parse "origin/$BRANCH")
[ "$local_sha" = "$remote_sha" ] && exit 0

log "new commit ${remote_sha:0:7} (was ${local_sha:0:7}); deploying"

"$GIT" checkout --quiet "$BRANCH" 2>>"$LOG" || { log "checkout failed"; exit 1; }
"$GIT" merge --quiet --ff-only "origin/$BRANCH" 2>>"$LOG" || { log "fast-forward failed"; exit 1; }

# Refuse to publish a build whose manifest points at files that are missing.
if ! /bin/bash -c '
  for f in $(/bin/grep -o "\"file\": *\"[^\"]*\"" public/build/manifest.json | /bin/sed "s/.*: *\"//;s/\"$//"); do
    [ -f "public/build/$f" ] || { echo "missing public/build/$f"; exit 1; }
  done' >>"$LOG" 2>&1; then
  log "aborted: build manifest references missing files"
  exit 1
fi

if /bin/bash scripts/deploy-cpanel-git.sh >>"$LOG" 2>&1; then
  log "deployed ${remote_sha:0:7}"
else
  log "DEPLOY FAILED for ${remote_sha:0:7}; see /home/somfix/somfix-deploy-status.txt"
  exit 1
fi
