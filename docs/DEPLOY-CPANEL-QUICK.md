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

## Auto-deploy on merge to sandbox

`.github/workflows/deploy-sandbox-cpanel.yml` deploys the live site when a PR is merged into `sandbox`.
Setup once: cPanel > Manage API Tokens > create token; GitHub > Settings > Secrets and variables > Actions:
secret `CPANEL_API_TOKEN`; variables `CPANEL_USER` and `CPANEL_REPO_ROOT` (path of the repo in cPanel).
The cPanel repository must have the `sandbox` branch checked out.
