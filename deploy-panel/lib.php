<?php
declare(strict_types=1);

const PANEL_ROOT = '/srv/deploy-panel';
const RUNS_DIR = PANEL_ROOT . '/runs';
const CACHE_DIR = PANEL_ROOT . '/cache';

$CONFIG = [
    'project_uuid' => 'ythcal2zzf9jshp5snv9pqyf',
    'coolify_api' => 'http://127.0.0.1:8090/api/v1',
    'token_file' => '/data/coolify/app/storage/app/coolify-api-token',
    'ssh_key' => '/home/vlad/.ssh/dentelo_deploy',
    'git_base' => 'git@github.com:dentelo-fr',
    'repos' => [
        'backend' => 'Dentelo',
        'frontend' => 'dentelo-web',
        'parser' => 'parser',
    ],
    'apps' => [
        'beta' => [
            'uuid' => 'bnyhcjkqt6wssuzqbypk1cee',
            'api' => 'http://116.202.179.95:8281',
            'front' => 'http://116.202.179.95:8282',
        ],
        'beta1' => [
            'uuid' => 'snjn6mlxq0eyhf3odyiodzbz',
            'api' => 'http://116.202.179.95:8181',
            'front' => 'http://116.202.179.95:8182',
        ],
    ],
];

function panel_auth(): void
{
    $auth = require PANEL_ROOT . '/auth.php';
    $user = $_SERVER['PHP_AUTH_USER'] ?? '';
    $pass = $_SERVER['PHP_AUTH_PW'] ?? '';
    if ($user !== $auth['user'] || !password_verify($pass, $auth['hash'])) {
        header('WWW-Authenticate: Basic realm="Dentelo deploy"');
        http_response_code(401);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Authentication required\n";
        exit;
    }
}

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function coolify(string $method, string $path, ?array $body = null): array
{
    global $CONFIG;
    $token = trim((string) @file_get_contents($CONFIG['token_file']));
    if ($token === '') {
        return [0, null, '', 'Coolify API token is missing'];
    }
    $ch = curl_init($CONFIG['coolify_api'] . $path);
    $headers = ['Authorization: Bearer ' . $token, 'Accept: application/json'];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    return [$code, json_decode((string) $raw, true), (string) $raw, $error];
}

function set_env(string $appUuid, string $key, string $value, bool $buildtime, bool $runtime): array
{
    return coolify('PATCH', '/applications/' . rawurlencode($appUuid) . '/envs', [
        'key' => $key,
        'value' => $value,
        'is_preview' => false,
        'is_buildtime' => $buildtime,
        'is_runtime' => $runtime,
    ]);
}

function valid_ref(string $ref): bool
{
    return (bool) preg_match('#^[A-Za-z0-9][A-Za-z0-9._/-]{0,119}$#', $ref);
}

function git_branches(string $repoKey): array
{
    global $CONFIG;
    if (!isset($CONFIG['repos'][$repoKey])) {
        return [];
    }
    $name = $CONFIG['repos'][$repoKey];
    $url = $CONFIG['git_base'] . '/' . $name . '.git';
    $mirror = CACHE_DIR . '/git/' . $name . '.git';
    @mkdir(dirname($mirror), 0700, true);

    $ssh = 'ssh -i ' . $CONFIG['ssh_key'] . ' -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new -o ConnectTimeout=20';
    $prefix = 'GIT_SSH_COMMAND=' . escapeshellarg($ssh) . ' ';

    // Mirrors are refreshed by refresh-branches.sh on a timer; this request only reads them.
    $out = (string) shell_exec('git -C ' . escapeshellarg($mirror) . ' for-each-ref --sort=-committerdate --format='
        . escapeshellarg('%(committerdate:unix) %(refname:short)') . ' refs/heads 2>/dev/null');

    $rows = [];
    foreach (preg_split('/\R/', trim($out)) as $line) {
        if (preg_match('/^(\d+)\s+(\S+)$/', $line, $m)) {
            $rows[] = ['name' => $m[2], 'ts' => (int) $m[1]];
        }
    }

    if ($rows === []) {
        // Mirror unavailable: fall back to the remote ref list (alphabetical).
        $raw = (string) shell_exec($prefix . 'git ls-remote --heads ' . escapeshellarg($url) . ' 2>/dev/null');
        if (! preg_match_all('#refs/heads/(.+)$#m', $raw, $m)) {
            return [];
        }
        $names = array_values(array_unique(array_map('trim', $m[1])));
        sort($names);

        return $names;
    }

    usort($rows, fn (array $a, array $b): int => $b['ts'] <=> $a['ts']);

    return array_column($rows, 'name');
}

function all_branches(): array
{
    global $CONFIG;
    @mkdir(CACHE_DIR, 0700, true);
    $cacheFile = CACHE_DIR . '/branches.json';
    $cache = @json_decode((string) @file_get_contents($cacheFile), true);
    if (is_array($cache) && ($cache['ts'] ?? 0) > time() - 300) {
        return $cache['data'];
    }
    $data = [];
    foreach (array_keys($CONFIG['repos']) as $repo) {
        $data[$repo] = git_branches($repo);
    }
    if (is_array($cache['data'] ?? null)) {
        foreach ($data as $repo => $list) {
            if ($list === []) {
                $data[$repo] = $cache['data'][$repo] ?? [];
            }
        }
    }
    @file_put_contents($cacheFile, json_encode(['ts' => time(), 'data' => $data]), LOCK_EX);

    return $data;
}

const DEPLOYS_LOG = PANEL_ROOT . '/deploys.jsonl';

function record_deploy(string $env, string $app, array $refs, string $tag, string $deployment): void
{
    $row = [
        'ts' => time(),
        'env' => $env,
        'app' => $app,
        'tag' => $tag,
        'deployment' => $deployment,
        'backend' => $refs['backend'] ?? '',
        'frontend' => $refs['frontend'] ?? '',
        'parser' => $refs['parser'] ?? '',
        'status' => 'queued',
    ];
    @file_put_contents(DEPLOYS_LOG, json_encode($row, JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
}

function record_deploy_status(string $deployment, string $status): void
{
    $row = ['ts' => time(), 'status_ts' => time(), 'deployment' => $deployment, 'status' => $status];
    @file_put_contents(DEPLOYS_LOG, json_encode($row, JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
}

function deploy_history(int $limit = 50): array
{
    if (!is_file(DEPLOYS_LOG)) {
        return [];
    }
    $rows = [];
    foreach (file(DEPLOYS_LOG, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $row = json_decode($line, true);
        if (!is_array($row) || empty($row['deployment'])) {
            continue;
        }
        $id = $row['deployment'];
        $rows[$id] = array_merge($rows[$id] ?? [], $row);
    }
    $out = array_values($rows);
    usort($out, fn (array $a, array $b): int => ($b['ts'] ?? 0) <=> ($a['ts'] ?? 0));

    return array_slice($out, 0, $limit);
}

function deploy_status(string $deployment): ?string
{
    foreach (deploy_history(500) as $row) {
        if (($row['deployment'] ?? '') === $deployment) {
            return $row['status'] ?? null;
        }
    }

    return null;
}

function app_env_refs(string $uuid): array
{
    global $CONFIG;
    $token = trim((string) @file_get_contents($CONFIG['token_file']));
    if ($token === '') {
        return [];
    }
    $ch = curl_init($CONFIG['coolify_api'] . '/applications/' . rawurlencode($uuid) . '/envs');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Accept: application/json'],
        CURLOPT_TIMEOUT => 10,
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);
    $list = json_decode((string) $raw, true);
    if (!is_array($list)) {
        return [];
    }
    $wanted = ['BACKEND_REF', 'FRONTEND_REF', 'PARSER_REF', 'RELEASE_TAG'];
    $out = [];
    foreach ($list as $env) {
        if (isset($env['key'], $env['value']) && in_array($env['key'], $wanted, true) && ! ($env['is_preview'] ?? false)) {
            $out[$env['key']] = $env['value'];
        }
    }

    return $out;
}

function current_deploys(): array
{
    global $CONFIG;
    $history = deploy_history(500);
    $current = [];
    foreach ($CONFIG['apps'] as $name => $meta) {
        $lastFinished = null;
        $lastAny = null;
        foreach ($history as $row) {
            if (($row['env'] ?? '') !== $name) {
                continue;
            }
            $lastAny ??= $row;
            if (($row['status'] ?? '') === 'finished') {
                $lastFinished = $row;
                break;
            }
        }
        $current[$name] = [
            'current' => $lastFinished,
            'last' => $lastAny,
            'env_refs' => app_env_refs($meta['uuid']),
        ];
    }

    return $current;
}

function tests_history(int $limit = 30): array
{
    $out = [];
    foreach (glob(RUNS_DIR . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $id = basename($dir);
        $meta = json_decode((string) @file_get_contents($dir . '/meta.json'), true) ?: [];
        if (empty($meta['backend']) || empty($meta['frontend']) || empty($meta['parser'])) {
            $head = (string) @file_get_contents($dir . '/test.log', false, null, 0, 4096);
            if (preg_match('/backend=(\S+)\s+frontend=(\S+)\s+parser=(\S+)/', $head, $m)) {
                $meta += ['backend' => $m[1], 'frontend' => $m[2], 'parser' => $m[3]];
            }
        }
        $out[] = [
            'run' => $id,
            'status' => trim((string) @file_get_contents($dir . '/status')) ?: 'unknown',
            'started' => $meta['started'] ?? date('c', (int) @filemtime($dir)),
            'backend' => $meta['backend'] ?? '',
            'frontend' => $meta['frontend'] ?? '',
            'parser' => $meta['parser'] ?? '',
            'log_size' => is_file($dir . '/test.log') ? (int) filesize($dir . '/test.log') : 0,
        ];
    }
    usort($out, fn (array $a, array $b): int => strcmp((string) $b['started'], (string) $a['started']));

    return array_slice($out, 0, $limit);
}

function refresh_active_deploys(): void
{
    foreach (deploy_history(20) as $row) {
        $status = (string) ($row['status'] ?? '');
        if (! in_array($status, ['queued', 'in_progress', 'running'], true)) {
            continue;
        }
        $id = (string) ($row['deployment'] ?? '');
        if (! preg_match('/^[a-z0-9]{10,40}$/', $id)) {
            continue;
        }
        [$code, $data] = coolify('GET', '/deployments/' . rawurlencode($id));
        if ($code === 200 && is_array($data)) {
            $new = (string) ($data['status'] ?? '');
            if ($new !== '' && $new !== $status) {
                record_deploy_status($id, $new);
            }
        }
    }
}

function overview(): array
{
    global $CONFIG;
    refresh_active_deploys();

    $urls = [];
    foreach ($CONFIG['apps'] as $name => $meta) {
        $urls[$name] = ['api' => $meta['api'], 'front' => $meta['front']];
    }

    return [
        'current' => current_deploys(),
        'history' => deploy_history(50),
        'tests' => tests_history(30),
        'urls' => $urls,
    ];
}

function deployment_logs(string $id): string
{
    if (!preg_match('/^[a-z0-9]{10,40}$/', $id)) {
        return '';
    }
    $sql = "select right(coalesce(logs,''), 250000) from application_deployment_queues"
        . " where deployment_uuid='" . $id . "' limit 1";
    $raw = (string) shell_exec('docker exec coolify-db psql -U coolify -d coolify -tAc ' . escapeshellarg($sql) . ' 2>/dev/null');
    $entries = json_decode(trim($raw), true);
    if (!is_array($entries)) {
        return '';
    }
    $text = '';
    foreach ($entries as $entry) {
        if (isset($entry['output'])) {
            $text .= $entry['output'];
        }
    }
    $text = (string) preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $text);

    return mb_substr($text, -14000);
}

function test_status(string $id): array
{
    if (!preg_match('/^[a-f0-9]{8,24}$/', $id)) {
        return ['status' => 'unknown', 'log' => ''];
    }
    $dir = RUNS_DIR . '/' . $id;
    $status = trim((string) @file_get_contents($dir . '/status'));
    $log = (string) shell_exec('tail -c 14000 ' . escapeshellarg($dir . '/test.log') . ' 2>/dev/null');
    $log = (string) preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $log);

    return ['status' => $status !== '' ? $status : 'unknown', 'log' => $log];
}

function test_log(string $id): string
{
    if (!preg_match('/^[a-f0-9]{8,24}$/', $id)) {
        return '';
    }
    $path = RUNS_DIR . '/' . $id . '/test.log';
    if (! is_file($path)) {
        return '';
    }
    $max = 2 * 1024 * 1024;
    if ((int) filesize($path) > $max) {
        $raw = (string) shell_exec('tail -c ' . $max . ' ' . escapeshellarg($path) . ' 2>/dev/null');
    } else {
        $raw = (string) file_get_contents($path);
    }

    return (string) preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $raw);
}
