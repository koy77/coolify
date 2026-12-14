# Deploy panel bridge

Host-side JSON service behind the Coolify page `/deploy-panel`. The Coolify container reaches it at
`http://172.17.0.1:8092`; it never listens on the public interface.

The code lives in this repository (`deploy-panel/`) and is served through symlinks, so a
`git pull` on the server updates the bridge without touching `/srv/deploy-panel` files by hand.
Runtime data stays in `/srv/deploy-panel` (not in git):

| Path | Purpose |
|---|---|
| `/srv/deploy-panel/runs/<id>/` | test runs: `repo/`, `test.log`, `status`, `meta.json` |
| `/srv/deploy-panel/cache/git/*.git` | bare mirrors used for branch lists |
| `/srv/deploy-panel/cache/branches.json` | branch-list cache |
| `/srv/deploy-panel/deploys.jsonl` | deploy pipeline history written by the bridge |
| `/srv/deploy-panel/config/environments.yml` | public URLs/domains and defaults per environment (outside git) |
| `/srv/deploy-panel/PASSWORD` | HTTP Basic password for the bridge |
| `/srv/deploy-panel/auth.php` | `password_hash` for the password above |

## Endpoints

| Endpoint | Purpose |
|---|---|
| `GET ?api=apps` | environments and their app UUIDs/URLs |
| `GET ?api=branches` | branches of `Dentelo`, `dentelo-web`, `parser` (by last commit, newest first) |
| `GET ?api=overview` | current deploy per environment, deploy history, test history, public URLs |
| `POST ?api=deploy` | start the pipeline (tests → deploy); returns `pipeline`, `test_run`, `tag` |
| `GET ?api=deploy_status&id=...` | pipeline status, test status, log tail |
| `POST ?api=deploy_start` | internal: called by `deploy-pipeline.sh` after tests pass |
| `POST ?api=deploy_failed` | internal: called by `deploy-pipeline.sh` when tests fail |
| `GET ?api=deployment&id=...` | deployment status and log tail |
| `POST ?api=test` | manual test run for the selected refs (diagnostics) |
| `GET ?api=test_status&id=...` | test status and log tail |

## Test run (what `?api=deploy` runs first)

`run-tests.sh` clones `dentelo-infra` `master`, fetches the selected refs and builds **the images the
deploy will run** (`docker-compose.coolify.yml`: api, web, front, parser). The suites run in two test
images built from the same Dockerfiles:

- `docker/php/api.Dockerfile`, stage `test`: the same PHP base, extensions and ini as the production
  image, plus the dev dependencies and `tests/`. `phpunit` runs there against the throwaway MariaDB
  of `docker-compose.ci.yml` (`dentelo_test`), never against an environment database.
- `docker/front/Dockerfile`, stage `build`: the source tree with dev dependencies. `tsc --noEmit`,
  lint and `npm test` run there.

The production images are built `--no-dev` and without `tests/`: the test stages exist only for this
gate and are never deployed. The front build needs a non-empty `NEXT_PUBLIC_IMAGE_HOSTNAME`, because
`next.config.mjs` puts it into `images.remotePatterns`.

## Server setup (one time)

```bash
sudo mkdir -p /srv/deploy-panel/{runs,cache,config}
sudo ln -sfn /data/coolify/app/deploy-panel/lib.php              /srv/deploy-panel/lib.php
sudo ln -sfn /data/coolify/app/deploy-panel/public/index.php     /srv/deploy-panel/public/index.php
sudo ln -sfn /data/coolify/app/deploy-panel/run-tests.sh         /srv/deploy-panel/run-tests.sh
sudo ln -sfn /data/coolify/app/deploy-panel/deploy-pipeline.sh   /srv/deploy-panel/deploy-pipeline.sh
sudo ln -sfn /data/coolify/app/deploy-panel/refresh-branches.sh  /srv/deploy-panel/refresh-branches.sh
sudo cp /data/coolify/app/deploy-panel/config/environments.example.yml /srv/deploy-panel/config/environments.yml
```

systemd unit `deploy-panel.service`:

```
[Service]
User=root
Environment=PHP_CLI_SERVER_WORKERS=4
ExecStart=/usr/bin/php -S 172.17.0.1:8092 -t /srv/deploy-panel/public
```

cron `/etc/cron.d/deploy-panel-branches`:

```
*/5 * * * * root /srv/deploy-panel/refresh-branches.sh >/dev/null 2>&1
```

The Coolify page reads the bridge password from `storage/app/deploy-panel-password` (mode 600,
owner 9999); copy it from `/srv/deploy-panel/PASSWORD` when it changes.

## Development

Edit this directory in the local clone, commit, push, then on the server:

```bash
sudo git -C /data/coolify/app pull --ff-only fork dentelo
sudo docker exec -u 9999 coolify php artisan view:clear
```

PHP is read per request (no opcache), so no service restart is needed for PHP/Blade changes.
