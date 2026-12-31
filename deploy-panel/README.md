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
| `/srv/deploy-panel/config/environments.yml` | fallback URLs/domains and defaults per environment (outside git); real domains are read from Apache vhosts at runtime |
| `/srv/deploy-panel/config/active-<env>.json` | active colour (blue/green), the deployment that switched to it and `rolled_back_from` after a rollback |
| `/srv/deploy-panel/runs/<id>/deploy.log` | `after-deploy.sh` output for that pipeline |
| `/srv/deploy-panel/.rollback-<env>.lock` | lock held while a one-click rollback switches Apache |
| `/srv/deploy-panel/PASSWORD` | HTTP Basic password for the bridge |
| `/srv/deploy-panel/e2e/<id>/` | browser test runs: `meta.json`, `status`, `finished`, `run.log`, `shas.json`, `summary.json`, `artifacts/` (Playwright report, `playwright.log`, `test-results/`, `compose.log.gz`); the newest 20 are kept |
| `/srv/deploy-panel/.e2e.lock` | held by `run-e2e.sh` for the whole run: one browser test run at a time |
| `/srv/deploy-panel/auth.php` | `password_hash` for the password above |

## Endpoints

| Endpoint | Purpose |
|---|---|
| `GET ?api=apps` | environments and their app UUIDs/URLs |
| `GET ?api=branches` | branches of `Dentelo`, `dentelo-web`, `parser` (by last commit, newest first) |
| `GET ?api=overview` | current deploy per environment, deploy history, test history, public URLs |
| `POST ?api=deploy` | start the pipeline (tests → deploy); returns `pipeline`, `test_run`, `tag`; optional `"supersede": true` cancels running pipelines of the env and their Coolify deployments first |
| `GET ?api=deploy_status&id=...` | pipeline status, test status, log tail |
| `POST ?api=deploy_start` | internal: called by `deploy-pipeline.sh` after tests pass |
| `POST ?api=deploy_failed` | internal: called by `deploy-pipeline.sh` when tests fail |
| `POST ?api=deploy_result` | internal: called by `after-deploy.sh` after the new colour is healthy (or failed) |
| `POST ?api=rollback` | one-click rollback of a blue-green env: health-check the previous colour, flip Apache, update `active-<env>.json` |
| `GET ?api=deployment&id=...` | deployment status and log tail |
| `POST ?api=test` | manual test run for the selected refs (diagnostics) |
| `GET ?api=test_status&id=...` | test status and log tail |
| `GET ?api=e2e_support&backend=...&frontend=...` | do the branches carry the browser tests (`E2eSeeder.php`, `e2e/package-lock.json`), read from the branch mirrors |
| `POST ?api=e2e_run` | start the browser tests: `{"backend","frontend"}` or `{"pipeline"}` (refs of that deploy); 409 while another run is going on |
| `GET ?api=e2e_runs` | the last 30 runs with status, counts, duration |
| `GET ?api=e2e_status&id=...` | one run: counts, step, failed tests, attachments, log tail |
| `POST ?api=e2e_cancel` | stop a run `{"id"}`: kills the runner, removes the `dentelo-e2e` stack and its images |
| `GET ?api=e2e_log&id=...` | full run log |
| `GET ?api=e2e_file&id=...&path=...` | a file of `artifacts/` (report, screenshots, videos, traces) |

## Blue-green (zero downtime)

An environment with two Coolify applications (colours) deploys with no traffic gap:

1. `perform_deploy` reads the active colour from `config/active-<env>.json` and targets the other
   one: it writes `RELEASE_TAG`, the refs, the public URLs and that colour's `WEB_PORT` / `FRONT_PORT`.
2. Coolify builds and starts that colour. The active colour keeps serving; Apache does not move.
3. `after-deploy.sh` polls the Coolify deployment, then health-checks the new colour on its own
   ports (`/login` and `/` must answer 200).
4. Only then it rewrites `/etc/apache2/snippets/dentelo-<env>-{api,front}.conf` to the new ports,
   runs `apachectl configtest`, `apachectl graceful`, and stores the new active colour.
5. `?api=deploy_result` marks the pipeline `finished`. A failed deployment or health check leaves
   Apache untouched (`deploy_failed`): the previous colour keeps serving, no rollback needed.

Rollback (`POST ?api=rollback {"env":"beta2"}`, button on every stack card with colours) goes the
other way in one step: `rollback.sh` health-checks the previous colour on its own ports, atomically
rewrites both snippets, runs `apachectl configtest && apachectl graceful` (restoring the previous
snippets on failure) and writes `active-<env>.json` with `rolled_back_from`. It refuses while a
deploy pipeline of that env is running. Stack cards show the active colour and the release of that
colour; single-app envs (production) have no button.

### Superseding a running deploy (`"supersede": true`)

Used only by the GitHub Actions triggers (`trigger-beta1.sh`, installed as
`/usr/local/sbin/dentelo-beta1-deploy`); the panel button sends a plain request and keeps its
current behaviour (disabled while it polls).

With `"supersede": true` the bridge takes `.deploy-control.lock`, then for every active pipeline of
the environment:

1. If its Coolify deployment is `queued` or `in_progress`, calls
   `POST /api/v1/deployments/{uuid}/cancel` and waits for a final status.
2. Kills the panel scripts of that pipeline (`deploy-pipeline.sh`, `run-tests.sh`,
   `after-deploy.sh`) with their child processes and removes the throwaway test containers,
   volumes, networks and images.
3. Records the old pipeline as `cancelled` (`superseded by a newer deploy`).

Then it starts the new pipeline while still holding the lock. `deploy_start` re-checks the pipeline
status under the same lock, so a cancelled pipeline cannot reach Coolify, and `deploy_failed` /
`deploy_result` ignore already cancelled pipelines. Concurrent GitHub pushes from the two repos are
therefore serialized: the last trigger wins.

`config/environments.yml` gets a `colors` map per environment:

```yaml
    colors:
      blue:
        app_uuid: <uuid>
        api_port: 8281
        front_port: 8282
      green:
        app_uuid: <uuid>
        api_port: 8283
        front_port: 8284
```

The panel runs as root (systemd unit above), so `after-deploy.sh` can write the snippets and reload
Apache. The first switch after enabling colours logs users out only if the old colour used local
file sessions; with both colours on the same shared Redis (one `REDIS_DB` and prefix) later switches
keep sessions.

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

## Browser tests (`/deploy-panel/e2e`)

The Coolify page **E2E tests** (sidebar, under Deploy) runs the Playwright suite of
`dentelo-web/e2e` for two refs, the way `make e2e` runs it on a laptop. `run-e2e.sh` clones
`dentelo-infra` `master`, fetches the backend and frontend refs (no parser: the e2e stack has none)
and calls `scripts/e2e.sh`: production images of app/web/front built from those refs, a throwaway
MariaDB on tmpfs, Redis and Mailpit in the compose project `dentelo-e2e`, the seeded e2e world,
then Playwright. `docker-compose.e2e.yml` pins every database and Redis host to the stack itself,
so no environment database is reachable, and mail goes to Mailpit.

- One run at a time (`.e2e.lock`): the stack has fixed names, subnets (`10.231.77.0/24`,
  `10.231.78.0/24`) and ports (`127.0.0.1:18086`, `13001`, `18025`). Deploy test runs take
  `.test.lock` and are never blocked by a browser run.
- Images are tagged `e2e-<run>` and removed after the run; the report, `playwright.log`, the
  screenshots/videos/traces of failed tests and `compose.log.gz` stay in `e2e/<run>/artifacts/`.
- The deploy history shows the e2e result of a pipeline in the Tests column, or a `▶ e2e` button
  when both deployed branches carry the tests; the bridge reads the refs of the pipeline itself.
- A branch carries the tests when it has `database/seeders/E2eSeeder.php` (Dentelo) and
  `e2e/package-lock.json` (dentelo-web); the bridge refuses other refs before cloning anything.
- The Playwright trace viewer needs HTTPS or localhost (service worker): over the VPN address,
  download `trace.zip` and open it in trace.playwright.dev or `npx playwright show-trace`.

## Server setup (one time)

```bash
sudo mkdir -p /srv/deploy-panel/{runs,cache,config}
sudo ln -sfn /data/coolify/app/deploy-panel/lib.php              /srv/deploy-panel/lib.php
sudo ln -sfn /data/coolify/app/deploy-panel/public/index.php     /srv/deploy-panel/public/index.php
sudo ln -sfn /data/coolify/app/deploy-panel/run-tests.sh         /srv/deploy-panel/run-tests.sh
sudo ln -sfn /data/coolify/app/deploy-panel/deploy-pipeline.sh   /srv/deploy-panel/deploy-pipeline.sh
sudo ln -sfn /data/coolify/app/deploy-panel/after-deploy.sh     /srv/deploy-panel/after-deploy.sh
sudo ln -sfn /data/coolify/app/deploy-panel/rollback.sh        /srv/deploy-panel/rollback.sh
sudo ln -sfn /data/coolify/app/deploy-panel/refresh-branches.sh  /srv/deploy-panel/refresh-branches.sh
sudo ln -sfn /data/coolify/app/deploy-panel/run-e2e.sh          /srv/deploy-panel/run-e2e.sh
sudo mkdir -p -m 700 /srv/deploy-panel/e2e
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

New or changed routes in `routes/web.php` also need `sudo docker exec -u 9999 coolify php artisan route:cache`:
the container caches routes at start (`bootstrap/cache/routes-v7.php`).

PHP is read per request (no opcache), so no service restart is needed for PHP/Blade changes.
