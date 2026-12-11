<?php
declare(strict_types=1);
require dirname(__DIR__) . '/lib.php';
panel_auth();

$api = $_GET['api'] ?? null;
if ($api !== null) {
    global $CONFIG;

    if ($api === 'apps') {
        $apps = [];
        foreach ($CONFIG['apps'] as $name => $meta) {
            $apps[] = ['name' => $name, 'uuid' => $meta['uuid'], 'api' => $meta['api'], 'front' => $meta['front']];
        }
        json_out(['ok' => true, 'apps' => $apps]);
    }

    if ($api === 'branches') {
        json_out(['ok' => true, 'branches' => all_branches()]);
    }

    if ($api === 'overview') {
        json_out(['ok' => true] + overview());
    }

    if ($api === 'deploy') {
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($body)) {
            json_out(['ok' => false, 'error' => 'Invalid JSON'], 400);
        }
        $env = (string) ($body['env'] ?? '');
        $backend = (string) ($body['backend'] ?? '');
        $frontend = (string) ($body['frontend'] ?? '');
        $parser = (string) ($body['parser'] ?? '');

        if (!isset($CONFIG['apps'][$env])) {
            json_out(['ok' => false, 'error' => 'Unknown environment'], 400);
        }
        foreach (['backend' => $backend, 'frontend' => $frontend, 'parser' => $parser] as $name => $ref) {
            if (!valid_ref($ref)) {
                json_out(['ok' => false, 'error' => 'Invalid ' . $name . ' ref'], 400);
            }
        }

        $uuid = $CONFIG['apps'][$env]['uuid'];
        $tag = $env . '-' . date('YmdHis');
        $errors = [];
        foreach ([
            ['BACKEND_REF', $backend, true, false],
            ['FRONTEND_REF', $frontend, true, false],
            ['PARSER_REF', $parser, true, false],
            ['RELEASE_TAG', $tag, true, true],
        ] as [$key, $value, $bt, $rt]) {
            [$code, $data, $raw] = set_env($uuid, $key, $value, $bt, $rt);
            if ($code < 200 || $code >= 300) {
                $errors[] = $key . ': HTTP ' . $code . ' ' . ($data['message'] ?? mb_substr($raw, 0, 200));
            }
        }
        if ($errors) {
            json_out(['ok' => false, 'error' => implode('; ', $errors)], 500);
        }

        [$code, $data, $raw] = coolify('POST', '/deploy', ['uuid' => $uuid]);
        $deployment = $data['deployments'][0]['deployment_uuid'] ?? null;
        if ($code < 200 || $code >= 300 || !$deployment) {
            json_out(['ok' => false, 'error' => 'Deploy failed: HTTP ' . $code . ' ' . mb_substr($raw, 0, 300)], 500);
        }

        record_deploy($env, $uuid, ['backend' => $backend, 'frontend' => $frontend, 'parser' => $parser], $tag, $deployment);

        json_out([
            'ok' => true,
            'deployment' => $deployment,
            'tag' => $tag,
            'env' => $env,
            'refs' => ['backend' => $backend, 'frontend' => $frontend, 'parser' => $parser],
        ]);
    }

    if ($api === 'deployment') {
        $id = (string) ($_GET['id'] ?? '');
        if (!preg_match('/^[a-z0-9]{10,40}$/', $id)) {
            json_out(['ok' => false, 'error' => 'Invalid deployment id'], 400);
        }
        [$code, $data, $raw] = coolify('GET', '/deployments/' . rawurlencode($id));
        if ($code !== 200 || !is_array($data)) {
            json_out(['ok' => false, 'error' => 'Deployment not found (HTTP ' . $code . ')'], 404);
        }
        $status = (string) ($data['status'] ?? 'unknown');
        if (deploy_status($id) !== $status) {
            record_deploy_status($id, $status);
        }
        json_out([
            'ok' => true,
            'status' => $status,
            'commit' => $data['commit'] ?? '',
            'started' => $data['deploy_started_at'] ?? $data['created_at'] ?? '',
            'finished' => $data['deploy_finished_at'] ?? '',
            'log' => deployment_logs($id),
        ]);
    }

    if ($api === 'test') {
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($body)) {
            json_out(['ok' => false, 'error' => 'Invalid JSON'], 400);
        }
        $refs = [];
        foreach (['backend', 'frontend', 'parser'] as $name) {
            $ref = (string) ($body[$name] ?? '');
            if (!valid_ref($ref)) {
                json_out(['ok' => false, 'error' => 'Invalid ' . $name . ' ref'], 400);
            }
            $refs[$name] = $ref;
        }
        $id = bin2hex(random_bytes(6));
        $dir = RUNS_DIR . '/' . $id;
        if (!@mkdir($dir, 0700, true) && !is_dir($dir)) {
            json_out(['ok' => false, 'error' => 'Cannot create run directory'], 500);
        }
        file_put_contents($dir . '/meta.json', json_encode([
            'started' => date('c'),
            'backend' => $refs['backend'],
            'frontend' => $refs['frontend'],
            'parser' => $refs['parser'],
        ], JSON_UNESCAPED_SLASHES));
        file_put_contents($dir . '/status', 'running');
        $cmd = 'nohup /usr/bin/env bash ' . escapeshellarg(PANEL_ROOT . '/run-tests.sh')
            . ' ' . escapeshellarg($id)
            . ' ' . escapeshellarg($refs['backend'])
            . ' ' . escapeshellarg($refs['frontend'])
            . ' ' . escapeshellarg($refs['parser'])
            . ' > ' . escapeshellarg($dir . '/runner.out') . ' 2>&1 & echo $!';
        $pid = trim((string) shell_exec($cmd));
        json_out(['ok' => true, 'run' => $id, 'pid' => $pid, 'refs' => $refs]);
    }

    if ($api === 'test_status') {
        $id = (string) ($_GET['id'] ?? '');
        json_out(['ok' => true] + test_status($id));
    }

    if ($api === 'test_log') {
        $id = (string) ($_GET['id'] ?? '');
        if (! preg_match('/^[a-f0-9]{8,24}$/', $id)) {
            json_out(['ok' => false, 'error' => 'Invalid run id'], 400);
        }
        json_out(['ok' => true, 'run' => $id, 'log' => test_log($id)]);
    }

    json_out(['ok' => false, 'error' => 'Unknown API method'], 404);
}
?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dentelo deploy</title>
<style>
    :root {
        --bg: #0f1115; --card: #171a21; --card2: #1e222b; --border: #2a2f3a;
        --text: #e6e9ef; --muted: #8b93a7; --accent: #4f8cff; --ok: #2fbf71;
        --warn: #d99a2b; --err: #e5484d;
    }
    * { box-sizing: border-box; }
    body {
        margin: 0; background: var(--bg); color: var(--text);
        font: 14px/1.45 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    }
    header {
        display: flex; align-items: center; justify-content: space-between;
        padding: 18px 28px; border-bottom: 1px solid var(--border); background: #12151b;
    }
    header h1 { font-size: 17px; margin: 0; letter-spacing: .2px; }
    header h1 span { color: var(--muted); font-weight: 400; }
    header a { color: var(--muted); text-decoration: none; font-size: 13px; }
    header a:hover { color: var(--text); }
    main { max-width: 1100px; margin: 0 auto; padding: 24px 28px 60px; display: grid; gap: 18px; }
    .card { background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 18px 20px; }
    .card h2 { margin: 0 0 14px; font-size: 13px; text-transform: uppercase; letter-spacing: .8px; color: var(--muted); font-weight: 600; }
    .row { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
    .row.three { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    label { display: block; font-size: 12px; color: var(--muted); margin-bottom: 6px; }
    select, button {
        width: 100%; background: var(--card2); color: var(--text); border: 1px solid var(--border);
        border-radius: 8px; padding: 9px 11px; font: inherit; outline: none;
    }
    select:focus { border-color: var(--accent); }
    .actions { display: flex; gap: 12px; align-items: center; margin-top: 16px; flex-wrap: wrap; }
    button { width: auto; cursor: pointer; padding: 10px 18px; font-weight: 600; }
    button.primary { background: var(--accent); border-color: var(--accent); color: #fff; }
    button.secondary { background: transparent; }
    button:disabled { opacity: .45; cursor: default; }
    .check { display: flex; align-items: center; gap: 8px; color: var(--muted); font-size: 13px; }
    .check input { accent-color: var(--accent); }
    .links { display: flex; gap: 16px; flex-wrap: wrap; margin-top: 14px; font-size: 13px; }
    .links a { color: var(--accent); text-decoration: none; }
    .links a:hover { text-decoration: underline; }
    .statusbar { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
    .badge {
        display: inline-flex; align-items: center; gap: 7px; padding: 5px 11px; border-radius: 999px;
        font-size: 12px; font-weight: 600; background: var(--card2); border: 1px solid var(--border); color: var(--muted);
    }
    .badge .dot { width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
    .badge.running { color: var(--warn); }
    .badge.finished, .badge.passed { color: var(--ok); }
    .badge.failed, .badge.error { color: var(--err); }
    .meta { color: var(--muted); font-size: 12px; }
    pre {
        margin: 14px 0 0; padding: 14px; background: #0b0d11; border: 1px solid var(--border);
        border-radius: 8px; color: #c8ceda; font: 12px/1.5 ui-monospace, SFMono-Regular, Menlo, monospace;
        height: 380px; overflow: auto; white-space: pre-wrap; word-break: break-word;
    }
    .hint { color: var(--muted); font-size: 12px; margin-top: 10px; }
    @media (max-width: 760px) { .row, .row.three { grid-template-columns: 1fr 1fr; } }
</style>
</head>
<body>
<header>
    <h1>Dentelo <span>deploy</span></h1>
    <a href="http://116.202.179.95:8090" target="_blank" rel="noopener">Coolify →</a>
</header>
<main>
    <section class="card">
        <h2>Release</h2>
        <div class="row">
            <div>
                <label for="env">Environment</label>
                <select id="env"></select>
            </div>
            <div>
                <label for="backend">Backend (Dentelo)</label>
                <select id="backend"></select>
            </div>
            <div>
                <label for="frontend">Frontend (dentelo-web)</label>
                <select id="frontend"></select>
            </div>
            <div>
                <label for="parser">Parser</label>
                <select id="parser"></select>
            </div>
        </div>
        <div class="links" id="links"></div>
        <div class="actions">
            <label class="check"><input type="checkbox" id="withTests" checked> сначала прогнать тесты</label>
            <button class="primary" id="deployBtn">Deploy</button>
            <button class="secondary" id="testBtn">Только тесты</button>
        </div>
        <div class="hint">Deploy ставит refs в Coolify, запускает сборку и выкатку. Тесты — отдельный прогон на сервере (backend phpunit + frontend tsc/lint) без деплоя.</div>
    </section>

    <section class="card">
        <h2>Status</h2>
        <div class="statusbar">
            <span class="badge" id="badge"><span class="dot"></span><span id="badgeText">idle</span></span>
            <span class="meta" id="meta"></span>
        </div>
        <pre id="log">—</pre>
    </section>
</main>
<script>
const el = (id) => document.getElementById(id);
let apps = [];
let busy = false;
let poll = null;

function badge(kind, text) {
    const b = el('badge');
    b.className = 'badge ' + (kind || '');
    el('badgeText').textContent = text;
}
function setBusy(v) {
    busy = v;
    el('deployBtn').disabled = v;
    el('testBtn').disabled = v;
}
function showLog(text) {
    const log = el('log');
    const atBottom = log.scrollTop + log.clientHeight >= log.scrollHeight - 30;
    log.textContent = text || '—';
    if (atBottom) log.scrollTop = log.scrollHeight;
}
async function api(path, opts) {
    const res = await fetch(path, opts);
    const data = await res.json().catch(() => ({ ok: false, error: 'Bad response' }));
    return data;
}
function fill(select, items, selected) {
    select.innerHTML = items.map((v) => `<option value="${v}">${v}</option>`).join('');
    if (selected && items.includes(selected)) select.value = selected;
}
function updateLinks() {
    const app = apps.find((a) => a.name === el('env').value);
    if (!app) { el('links').innerHTML = ''; return; }
    el('links').innerHTML =
        `API: <a href="${app.api}/login" target="_blank" rel="noopener">${app.api}/login</a>` +
        `Front: <a href="${app.front}" target="_blank" rel="noopener">${app.front}</a>`;
}
async function load() {
    const [appsRes, brRes] = await Promise.all([api('?api=apps'), api('?api=branches')]);
    apps = appsRes.apps || [];
    fill(el('env'), apps.map((a) => a.name), 'beta');
    const branches = brRes.branches || {};
    fill(el('backend'), branches.backend || ['master']);
    fill(el('frontend'), branches.frontend || ['master']);
    fill(el('parser'), branches.parser || ['master']);
    updateLinks();
}
function stopPoll() { if (poll) { clearInterval(poll); poll = null; } }
async function pollDeployment(id) {
    stopPoll();
    poll = setInterval(async () => {
        const data = await api('?api=deployment&id=' + encodeURIComponent(id));
        if (!data.ok) { badge('error', 'error'); el('meta').textContent = data.error || ''; stopPoll(); setBusy(false); return; }
        badge(data.status, data.status);
        el('meta').textContent = 'deployment ' + id + (data.commit ? ' · ' + data.commit.slice(0, 12) : '');
        showLog(data.log);
        if (['finished', 'failed', 'cancelled'].includes(data.status)) { stopPoll(); setBusy(false); }
    }, 3000);
}
async function doDeploy() {
    if (busy) return;
    setBusy(true); badge('running', 'queued'); el('meta').textContent = 'queued'; showLog('Queueing deployment…');
    const body = { env: el('env').value, backend: el('backend').value, frontend: el('frontend').value, parser: el('parser').value };
    const data = await api('?api=deploy', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
    if (!data.ok) { badge('error', 'error'); showLog(data.error || 'Deploy failed'); setBusy(false); return; }
    el('meta').textContent = 'deployment ' + data.deployment + ' · tag ' + data.tag;
    pollDeployment(data.deployment);
}
async function pollTest(id) {
    stopPoll();
    poll = setInterval(async () => {
        const data = await api('?api=test_status&id=' + encodeURIComponent(id));
        badge(data.status, 'tests: ' + data.status);
        showLog(data.log);
        if (['passed', 'failed'].includes(data.status)) { stopPoll(); setBusy(false); }
    }, 3000);
}
async function doTest() {
    if (busy) return;
    setBusy(true); badge('running', 'tests: starting'); el('meta').textContent = 'test run'; showLog('Starting tests…');
    const body = { backend: el('backend').value, frontend: el('frontend').value, parser: el('parser').value };
    const data = await api('?api=test', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
    if (!data.ok) { badge('error', 'error'); showLog(data.error || 'Test start failed'); setBusy(false); return; }
    el('meta').textContent = 'test run ' + data.run;
    pollTest(data.run);
}
el('env').addEventListener('change', updateLinks);
el('deployBtn').addEventListener('click', doDeploy);
el('testBtn').addEventListener('click', doTest);
load();
</script>
</body>
</html>
