<?php
declare(strict_types=1);
require dirname(__DIR__) . '/lib.php';
panel_auth();

$api = $_GET['api'] ?? null;
if ($api !== null) {
    global $CONFIG;

    if ($api === 'apps') {
        $apps = [];
        foreach (apps_config() as $name => $meta) {
            $apps[] = [
                'name' => $name,
                'uuid' => $meta['uuid'],
                'api' => $meta['api'],
                'front' => $meta['front'],
                'domains' => $meta['domains'] ?? [],
                'refs' => $meta['refs'] ?? [],
                'api_port' => $meta['api_port'] ?? 0,
                'front_port' => $meta['front_port'] ?? 0,
                'active_color' => env_active_color($name, $meta),
                'colors' => array_keys(env_colors($meta)),
            ];
        }
        json_out(['ok' => true, 'apps' => $apps]);
    }

    if ($api === 'branches') {
        json_out(['ok' => true, 'branches' => all_branches()]);
    }

    if ($api === 'overview') {
        json_out(['ok' => true] + overview());
    }

    // Deploy history only: one file read, no Coolify calls. The panel polls it while a pipeline
    // runs so the history badges update live without reloading the page.
    if ($api === 'history') {
        json_out(['ok' => true, 'history' => deploy_history(50), 'e2e' => e2e_by_pipeline()]);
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
        $supersede = !empty($body['supersede']);

        $apps = apps_config();
        if (!isset($apps[$env])) {
            json_out(['ok' => false, 'error' => 'Unknown environment'], 400);
        }
        foreach (['backend' => $backend, 'frontend' => $frontend, 'parser' => $parser] as $name => $ref) {
            if (!valid_ref($ref)) {
                json_out(['ok' => false, 'error' => 'Invalid ' . $name . ' ref'], 400);
            }
        }

        $lock = deploy_control_lock();
        $superseded = [];
        if ($supersede) {
            $result = cancel_active_pipelines($env);
            if ($result['error'] !== '') {
                deploy_control_unlock($lock);
                json_out(['ok' => false, 'error' => $result['error']], 409);
            }
            $superseded = $result['cancelled'];
        }

        $pipeline = 'p' . bin2hex(random_bytes(6));
        $testRun = bin2hex(random_bytes(6));
        $tag = $env . '-' . date('YmdHis');
        $dir = RUNS_DIR . '/' . $testRun;
        if (!@mkdir($dir, 0700, true) && !is_dir($dir)) {
            deploy_control_unlock($lock);
            json_out(['ok' => false, 'error' => 'Cannot create run directory'], 500);
        }
        record_deploy_row($env, $apps[$env]['uuid'], ['backend' => $backend, 'frontend' => $frontend, 'parser' => $parser], $tag, '', $pipeline, $testRun, 'running', 'testing');

        $cmd = 'nohup /usr/bin/env bash ' . escapeshellarg(PANEL_ROOT . '/deploy-pipeline.sh')
            . ' ' . escapeshellarg($pipeline)
            . ' ' . escapeshellarg($testRun)
            . ' ' . escapeshellarg($env)
            . ' ' . escapeshellarg($backend)
            . ' ' . escapeshellarg($frontend)
            . ' ' . escapeshellarg($parser)
            . ' ' . escapeshellarg($tag)
            . ' >> ' . escapeshellarg($dir . '/pipeline.log') . ' 2>&1 & echo $!';
        $pid = trim((string) shell_exec($cmd));
        deploy_control_unlock($lock);

        json_out([
            'ok' => true,
            'pipeline' => $pipeline,
            'test_run' => $testRun,
            'tag' => $tag,
            'pid' => $pid,
            'status' => 'testing',
            'superseded' => $superseded,
        ]);
    }

    // One-click rollback: switch Apache back to the other colour of a blue-green
    // environment. The script health-checks that colour before touching Apache.
    if ($api === 'rollback') {
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($body)) {
            json_out(['ok' => false, 'error' => 'Invalid JSON'], 400);
        }
        $env = (string) ($body['env'] ?? '');
        if (!isset(apps_config()[$env])) {
            json_out(['ok' => false, 'error' => 'Unknown environment'], 400);
        }
        $res = perform_rollback($env);
        json_out($res, ($res['ok'] ?? false) ? 200 : 409);
    }

    // Internal: called by deploy-pipeline.sh after the tests passed.
    if ($api === 'deploy_start') {
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($body)) {
            json_out(['ok' => false, 'error' => 'Invalid JSON'], 400);
        }
        $pipeline = (string) ($body['pipeline'] ?? '');
        $testRun = (string) ($body['test_run'] ?? '');
        $env = (string) ($body['env'] ?? '');
        $backend = (string) ($body['backend'] ?? '');
        $frontend = (string) ($body['frontend'] ?? '');
        $parser = (string) ($body['parser'] ?? '');
        $tag = (string) ($body['tag'] ?? '');
        if (!preg_match('/^p[a-f0-9]{8,24}$/', $pipeline) || !preg_match('/^[a-f0-9]{8,24}$/', $testRun)) {
            json_out(['ok' => false, 'error' => 'Invalid pipeline id'], 400);
        }
        $apps = apps_config();
        if (!isset($apps[$env])) {
            json_out(['ok' => false, 'error' => 'Unknown environment'], 400);
        }
        foreach (['backend' => $backend, 'frontend' => $frontend, 'parser' => $parser] as $name => $ref) {
            if (!valid_ref($ref)) {
                json_out(['ok' => false, 'error' => 'Invalid ' . $name . ' ref'], 400);
            }
        }
        if (!valid_ref($tag) || pipeline_row($pipeline) === null) {
            json_out(['ok' => false, 'error' => 'Unknown pipeline or tag'], 400);
        }
        $lock = deploy_control_lock();
        $row = pipeline_row($pipeline);
        $current = (string) ($row['status'] ?? '');
        if (in_array($current, ['cancelled', 'cancel_failed', 'tests_failed', 'deploy_failed', 'finished'], true)) {
            deploy_control_unlock($lock);
            json_out(['ok' => false, 'error' => 'Pipeline is ' . $current], 409);
        }
        $res = perform_deploy($env, ['backend' => $backend, 'frontend' => $frontend, 'parser' => $parser], $tag, $pipeline, $testRun);
        if (! ($res['ok'] ?? false)) {
            $error = (string) ($res['error'] ?? 'Deploy failed');
            record_pipeline_result($pipeline, 'deploy_failed', 'passed', $error);
            deploy_control_unlock($lock);
            json_out(['ok' => false, 'error' => $error], 500);
        }
        deploy_control_unlock($lock);
        json_out(['ok' => true, 'pipeline' => $pipeline, 'deployment' => $res['deployment'], 'tag' => $res['tag']]);
    }

    // Internal: called by after-deploy.sh once the new colour is healthy (or failed).
    if ($api === 'deploy_result') {
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (! is_array($body)) {
            json_out(['ok' => false, 'error' => 'Invalid JSON'], 400);
        }
        $pipeline = (string) ($body['pipeline'] ?? '');
        $deployment = (string) ($body['deployment'] ?? '');
        $status = (string) ($body['status'] ?? '');
        if (! preg_match('/^p[a-f0-9]{8,24}$/', $pipeline) || pipeline_row($pipeline) === null) {
            json_out(['ok' => false, 'error' => 'Unknown pipeline'], 400);
        }
        $pipelineRow = pipeline_row($pipeline);
        if (in_array((string) ($pipelineRow['status'] ?? ''), ['cancelled', 'cancel_failed'], true)) {
            json_out(['ok' => true, 'pipeline' => $pipeline, 'status' => 'ignored']);
        }
        if (! preg_match('/^[a-z0-9]{10,40}$/', $deployment)) {
            json_out(['ok' => false, 'error' => 'Invalid deployment id'], 400);
        }
        if (! in_array($status, ['finished', 'deploy_failed'], true)) {
            json_out(['ok' => false, 'error' => 'Invalid status'], 400);
        }
        $color = (string) ($body['color'] ?? '');
        $activeColor = (string) ($body['active_color'] ?? '');
        $switched = (bool) ($body['switched'] ?? false);
        $error = (string) ($body['error'] ?? '');
        record_deploy_status($deployment, $status, $pipeline, [
            'color' => $color,
            'active_color' => $activeColor,
            'switched' => $switched ? '1' : '0',
        ]);
        if ($status === 'finished') {
            record_pipeline_result($pipeline, 'finished', 'passed');
        } else {
            record_pipeline_result($pipeline, 'deploy_failed', 'passed', $error !== '' ? $error : 'deployment or health check failed');
        }
        json_out(['ok' => true, 'pipeline' => $pipeline, 'status' => $status]);
    }

    // Internal: called by deploy-pipeline.sh when the tests failed.
    if ($api === 'deploy_failed') {
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($body)) {
            json_out(['ok' => false, 'error' => 'Invalid JSON'], 400);
        }
        $pipeline = (string) ($body['pipeline'] ?? '');
        if (!preg_match('/^p[a-f0-9]{8,24}$/', $pipeline) || pipeline_row($pipeline) === null) {
            json_out(['ok' => false, 'error' => 'Unknown pipeline'], 400);
        }
        $pipelineRow = pipeline_row($pipeline);
        if (in_array((string) ($pipelineRow['status'] ?? ''), ['cancelled', 'cancel_failed'], true)) {
            json_out(['ok' => true, 'pipeline' => $pipeline, 'status' => 'ignored']);
        }
        record_pipeline_result($pipeline, 'tests_failed', 'failed', 'tests failed');
        json_out(['ok' => true, 'pipeline' => $pipeline]);
    }

    if ($api === 'deploy_status') {
        $id = (string) ($_GET['id'] ?? '');
        if (!preg_match('/^p[a-f0-9]{8,24}$/', $id)) {
            json_out(['ok' => false, 'error' => 'Invalid pipeline id'], 400);
        }
        $res = pipeline_status($id);
        if (! ($res['ok'] ?? false)) {
            json_out($res, 404);
        }
        json_out($res);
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
        $pipeline = pipeline_for_deployment($id);
        if (deploy_status($id) !== $status) {
            record_deploy_status($id, $status, $pipeline);
        }
        json_out([
            'ok' => true,
            'status' => $status,
            'pipeline' => $pipeline,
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

    if ($api === 'deploy_log') {
        $id = (string) ($_GET['id'] ?? '');
        if (! preg_match('/^[a-z0-9]{10,40}$/', $id)) {
            json_out(['ok' => false, 'error' => 'Invalid deployment id'], 400);
        }
        json_out(['ok' => true, 'deployment' => $id, 'log' => deployment_log_full($id)]);
    }

    // Browser tests (Playwright) on a throwaway stack: run-e2e.sh, one run at a time.
    if ($api === 'e2e_support') {
        $out = ['ok' => true];
        foreach (['backend', 'frontend'] as $repoKey) {
            $ref = (string) ($_GET[$repoKey] ?? '');
            $out[$repoKey] = $ref === '' ? null : e2e_ref_support($repoKey, $ref);
        }
        json_out($out);
    }

    if ($api === 'e2e_run') {
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (! is_array($body)) {
            json_out(['ok' => false, 'error' => 'Invalid JSON'], 400);
        }
        $backend = (string) ($body['backend'] ?? '');
        $frontend = (string) ($body['frontend'] ?? '');
        $pipeline = (string) ($body['pipeline'] ?? '');
        // From the deploy history: the refs are those the pipeline deployed, read here, not sent by the page.
        if ($pipeline !== '') {
            $row = preg_match('/^p[a-f0-9]{8,24}$/', $pipeline) === 1 ? pipeline_row($pipeline) : null;
            if ($row === null) {
                json_out(['ok' => false, 'error' => 'Unknown pipeline'], 404);
            }
            $backend = (string) ($row['backend'] ?? '');
            $frontend = (string) ($row['frontend'] ?? '');
        }
        $res = e2e_start($backend, $frontend, $pipeline, (string) ($body['source'] ?? 'manual'));
        $code = (int) ($res['code'] ?? 200);
        unset($res['code']);
        json_out($res, $code);
    }

    if ($api === 'e2e_runs') {
        json_out(['ok' => true, 'runs' => e2e_runs(30)]);
    }

    if ($api === 'e2e_status') {
        $id = (string) ($_GET['id'] ?? '');
        if (! e2e_valid_id($id) || ! is_dir(e2e_dir($id))) {
            json_out(['ok' => false, 'error' => 'Unknown e2e run'], 404);
        }
        json_out(['ok' => true] + e2e_details($id));
    }

    if ($api === 'e2e_cancel') {
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (! is_array($body)) {
            json_out(['ok' => false, 'error' => 'Invalid JSON'], 400);
        }
        $res = e2e_cancel((string) ($body['id'] ?? ''));
        $code = (int) ($res['code'] ?? 200);
        unset($res['code']);
        json_out($res, $code);
    }

    if ($api === 'e2e_log') {
        $id = (string) ($_GET['id'] ?? '');
        if (! e2e_valid_id($id) || ! is_dir(e2e_dir($id))) {
            json_out(['ok' => false, 'error' => 'Unknown e2e run'], 404);
        }
        json_out(['ok' => true, 'run' => $id, 'log' => e2e_log_text($id, 2 * 1024 * 1024)]);
    }

    // Raw file from artifacts/ of a run (Playwright report, screenshots, videos, traces).
    if ($api === 'e2e_file') {
        $path = e2e_artifact_path((string) ($_GET['id'] ?? ''), (string) ($_GET['path'] ?? ''));
        if ($path === null) {
            json_out(['ok' => false, 'error' => 'Not found'], 404);
        }
        header('Content-Type: ' . e2e_mime($path));
        header('Content-Length: ' . (string) filesize($path));
        header('Cache-Control: no-store');
        readfile($path);
        exit;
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
    .badge.cancelled, .badge.cancel_failed { color: var(--warn); }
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
            <button class="primary" id="deployBtn">Deploy</button>
        </div>
        <div class="hint">Deploy сначала прогоняет тесты (backend phpunit + frontend tsc/lint); при падении тестов деплой не запускается.</div>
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
    const colour = app.active_color ? ` · active: <strong>${app.active_color}</strong>` : '';
    el('links').innerHTML =
        `Environment: ${app.name}${colour}` +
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
async function pollPipeline(id) {
    stopPoll();
    poll = setInterval(async () => {
        const data = await api('?api=deploy_status&id=' + encodeURIComponent(id));
        if (!data.ok) { badge('error', 'error'); el('meta').textContent = data.error || ''; stopPoll(); setBusy(false); return; }
        badge(data.status, data.status + (data.test_status ? ' · tests: ' + data.test_status : ''));
        el('meta').textContent = 'pipeline ' + id + (data.tag ? ' · tag ' + data.tag : '') + (data.deployment ? ' · deployment ' + data.deployment : '');
        showLog(data.log);
        if (['finished', 'failed', 'tests_failed', 'deploy_failed', 'cancelled', 'cancel_failed'].includes(data.status)) { stopPoll(); setBusy(false); }
    }, 3000);
}
async function doDeploy() {
    if (busy) return;
    setBusy(true); badge('running', 'tests: starting'); el('meta').textContent = 'starting'; showLog('Запуск тестов…');
    const body = { env: el('env').value, backend: el('backend').value, frontend: el('frontend').value, parser: el('parser').value };
    const data = await api('?api=deploy', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
    if (!data.ok) { badge('error', 'error'); showLog(data.error || 'Deploy failed'); setBusy(false); return; }
    el('meta').textContent = 'pipeline ' + data.pipeline + ' · tag ' + data.tag;
    pollPipeline(data.pipeline);
}
el('env').addEventListener('change', updateLinks);
el('deployBtn').addEventListener('click', doDeploy);
load();
</script>
</body>
</html>
