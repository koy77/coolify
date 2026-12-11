# Dentelo deploy panel

A Coolify page at `/deploy-panel` that turns a Dentelo stack release into three branch selects
(backend, frontend, parser), an environment select (beta, beta1, ...), a deploy button and a test run.

The page lives in this fork only:

- `app/Livewire/DeployPanel.php`
- `resources/views/livewire/deploy-panel.blade.php`
- `routes/web.php` (`GET /deploy-panel`, inside the `auth` group)
- `deploy-panel/` — the host-side bridge (`lib.php`, `public/index.php`, `run-tests.sh`, `refresh-branches.sh`)

The page shows, above the form, what each environment currently has: the last deploy made through
the panel (backend/frontend/parser refs, release tag, time, status) plus the current `*_REF` values
from the Coolify API. Tabs switch between the deploy form, the deploy history and test runs.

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
| `GET ?api=overview` | current deploy per environment, deploy history, test history |
| `POST ?api=deploy` | set `BACKEND_REF`/`FRONTEND_REF`/`PARSER_REF` and a unique `RELEASE_TAG`, queue the deploy, record it |
| `GET ?api=deployment&id=...` | deployment status and log tail (status changes are appended to the history) |
| `POST ?api=test` | run PHPUnit + frontend checks for the selected refs in the background |
| `GET ?api=test_status&id=...` | test status and log tail |

Deploy history is stored in `/srv/deploy-panel/deploys.jsonl` (one JSON line per deploy and per
status change, merged by deployment UUID). Test runs write `meta.json` with the refs next to the
run log, which is what the history table reads.

The Livewire component reads the bridge password from `storage/app/deploy-panel-password`
(mode 600, owner uid 9999) and authenticates with HTTP Basic.

## Bridge setup on the host

```bash
# code: this repo's deploy-panel/, symlinked into /srv/deploy-panel
sudo ln -sfn /data/coolify/app/deploy-panel/lib.php             /srv/deploy-panel/lib.php
sudo ln -sfn /data/coolify/app/deploy-panel/public/index.php    /srv/deploy-panel/public/index.php
sudo ln -sfn /data/coolify/app/deploy-panel/run-tests.sh        /srv/deploy-panel/run-tests.sh
sudo ln -sfn /data/coolify/app/deploy-panel/refresh-branches.sh /srv/deploy-panel/refresh-branches.sh

# data: /srv/deploy-panel/{runs,cache,deploys.jsonl,PASSWORD,auth.php}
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
