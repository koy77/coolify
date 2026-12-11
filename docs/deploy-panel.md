# Dentelo deploy panel

A Coolify page at `/deploy-panel` that turns a Dentelo stack release into three branch selects
(backend, frontend, parser), an environment select (beta, beta1, ...) and a single Deploy button.
Deploy first runs the selected refs' tests on the host and only then queues the Coolify deploy;
tests and their logs are part of the deploy history.

The page lives in this fork only:

- `app/Livewire/DeployPanel.php`
- `resources/views/livewire/deploy-panel.blade.php`
- `routes/web.php` (`GET /deploy-panel`, inside the `auth` group)
- `deploy-panel/` — the host-side bridge (`lib.php`, `public/index.php`, `run-tests.sh`, `refresh-branches.sh`)

The page shows, above the form, what each environment currently has: the last deploy made through
the panel (backend/frontend/parser refs, release tag, time, status) plus the current `*_REF` values
from the Coolify API. Everything is on one page: deploy form, current pipeline and deploy history
with the test status/log per row (no tabs).

Public URLs come from `/srv/deploy-panel/config/environments.yml` (outside git; the repo carries
`deploy-panel/config/environments.example.yml`). `api_url`/`front_url` are the Apache-facing URLs
(for example `https://preprod.dentelo.fr` and `https://dev.dentelo.fr`); the panel uses them in the
cards, form and history, and the deploy writes them to the app env (`APP_URL`, `FRONTEND_URL`,
`NEXT_PUBLIC_API_URL`, `NEXT_PUBLIC_IMAGE_HOSTNAME`).

## How it talks to the stack

The server keeps a small host-side bridge because the test runner needs the host Docker daemon and
host paths for compose bind mounts. The Coolify container reaches it at `172.17.0.1:8092`.

The bridge code is in this repository (`deploy-panel/`) and is served through symlinks from
`/srv/deploy-panel`, so a `git pull` updates it; only runtime data stays outside git
(`runs/`, `cache/`, `deploys.jsonl`, `PASSWORD`, `auth.php`).

The bridge exposes JSON endpoints:

| Endpoint | Purpose |
|---|---|
| `GET ?api=apps` | environments and their app UUIDs/URLs |
| `GET ?api=branches` | branches of `Dentelo`, `dentelo-web`, `parser` from the bare mirrors, newest commit first |
| `GET ?api=overview` | current deploy per environment, deploy history, test history, public URLs |
| `POST ?api=deploy` | start the pipeline: tests → deploy; returns `pipeline`, `test_run`, `tag` |
| `GET ?api=deploy_status&id=...` | pipeline status (testing/queued/finished/tests_failed/deploy_failed), test status, log tail |
| `POST ?api=deploy_start` | internal: called by `deploy-pipeline.sh` after tests pass; sets refs/tag/URLs and queues the deploy |
| `POST ?api=deploy_failed` | internal: called by `deploy-pipeline.sh` when tests fail; records `tests_failed` |
| `GET ?api=deployment&id=...` | deployment status and log tail (status changes are appended to the history) |
| `POST ?api=test` | manual test run for the selected refs (kept for diagnostics) |
| `GET ?api=test_status&id=...` | test status and log tail |

Deploy history is stored in `/srv/deploy-panel/deploys.jsonl` (one JSON line per pipeline/deploy and
per status change, merged by `pipeline` with a fallback to the deployment UUID). Test runs write
`meta.json` with the refs next to the run log; the history row carries `test_run`/`test_status`, and
the full log is served at `/deploy-panel/test-log/{run}`.

The Livewire component reads the bridge password from `storage/app/deploy-panel-password`
(mode 600, owner uid 9999) and authenticates with HTTP Basic.

## Bridge setup on the host

```bash
# code: this repo's deploy-panel/, symlinked into /srv/deploy-panel
sudo ln -sfn /data/coolify/app/deploy-panel/lib.php             /srv/deploy-panel/lib.php
sudo ln -sfn /data/coolify/app/deploy-panel/public/index.php    /srv/deploy-panel/public/index.php
sudo ln -sfn /data/coolify/app/deploy-panel/run-tests.sh        /srv/deploy-panel/run-tests.sh
sudo ln -sfn /data/coolify/app/deploy-panel/deploy-pipeline.sh /srv/deploy-panel/deploy-pipeline.sh
sudo ln -sfn /data/coolify/app/deploy-panel/refresh-branches.sh /srv/deploy-panel/refresh-branches.sh

# data: /srv/deploy-panel/{runs,cache,deploys.jsonl,PASSWORD,auth.php}
# config: /srv/deploy-panel/config/environments.yml (copy from deploy-panel/config/environments.example.yml)
# systemd: php -S 172.17.0.1:8092 -t /srv/deploy-panel/public
sudo install -m 600 -o 9999 -g 9999 /srv/deploy-panel/PASSWORD \
  /data/coolify/app/storage/app/deploy-panel-password
```

Bind the bridge to the Docker bridge address (`172.17.0.1`), not `0.0.0.0`, so it is reachable from
the Coolify container but not from the internet.

## Updating the server from this fork

```bash
sudo git -C /data/coolify/app pull fork dentelo
sudo docker exec -u 9999 coolify php artisan view:clear
```

PHP and Blade are bind-mounted with opcache off, so no image rebuild is needed for this page.
