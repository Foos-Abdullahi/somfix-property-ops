# Quick cPanel deploy (manual, no auto-deploy)

The repo is wired for cPanel Git Version Control (`.cpanel.yml` runs `scripts/deploy-cpanel-git.sh`).
Built frontend assets (`public/build`) are committed, so no build step is needed on the server.

1. Merge/push the changes to the branch the cPanel repository tracks.
2. Log in at https://somfix.so:2083/ > **Git Version Control** > **Manage** on the repo.
3. **Pull or Deploy** tab > **Update from Remote**, then **Deploy HEAD Commit**.
4. Check `/home/somfix/somfix-deploy-status.txt` (File Manager): it should start with `success:`.

The script runs migrations, copies code, republishes `public/build`, and rebuilds the config/route/view caches.

Never put the cPanel password in the repo, workflows, or chat history. Rotate it if it was shared.

## development -> sandbox

`.github/workflows/sandbox-pr.yml` opens a PR `development` -> `sandbox` on every push to `development`.
It never merges or deploys. Enable once: GitHub > Settings > Actions > General >
"Allow GitHub Actions to create and approve pull requests".

## Auto-deploy on merge to sandbox (cron)

The server cannot be reached from GitHub (no API token, no shell), so it pulls instead.
A cPanel cron job runs every minute:

    * * * * * /bin/bash /home/somfix/repositories/somfix-property-ops/scripts/cron-deploy.sh

`scripts/cron-deploy.sh` fetches `origin/sandbox`; when there is a new commit it fast-forwards the cPanel repo
and runs `scripts/deploy-cpanel-git.sh` (same as Deploy HEAD Commit). Log: `/home/somfix/cron-deploy.log`.
It refuses to deploy if `public/build/manifest.json` references files that are not committed.

Frontend changes: `.github/workflows/build-assets.yml` rebuilds `public/build` on GitHub and commits it to
`development` after any push that touches `resources/`, `routes/`, `app/Http/` or the JS/Composer config
(a bot commit "Publish frontend assets (automated build)"). The server builds nothing, so wait for that commit
before merging the `development` -> `sandbox` PR. Manual fallback: `npm run build` then `git add -f public/build`.
Stop auto-deploy: delete the cron job in cPanel > Cron Jobs.

Auto-deploy verified 2026-12-23.
