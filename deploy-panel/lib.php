<?php
declare(strict_types=1);

const PANEL_ROOT = '/srv/deploy-panel';
const RUNS_DIR = PANEL_ROOT . '/runs';
const CACHE_DIR = PANEL_ROOT . '/cache';

$CONFIG = [
    'project_uuid' => 'ythcal2zzf9jshp5snv9pqyf',
    'coolify_api' => 'http://10.66.66.1:8090/api/v1',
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
            'api' => 'https://preprod.dentelo.fr',
            'front' => 'https://dev.dentelo.fr',
            'domains' => ['api' => 'preprod.dentelo.fr', 'front' => 'dev.dentelo.fr'],
            'refs' => ['backend' => 'beta', 'frontend' => 'preprod', 'parser' => 'master'],
        ],
        'beta1' => [
            'uuid' => 'snjn6mlxq0eyhf3odyiodzbz',
            'api' => 'http://116.202.179.95:8181',
            'front' => 'http://116.202.179.95:8182',
            'domains' => ['api' => '', 'front' => ''],
            'refs' => ['backend' => 'master', 'frontend' => 'master', 'parser' => 'master'],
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

/**
 * Public URLs and defaults per environment. The live file is outside git:
 * /srv/deploy-panel/config/environments.yml. The repo carries an example only.
 */
function panel_config(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $candidates = [
        PANEL_ROOT . '/config/environments.yml',
        dirname(__DIR__) . '/deploy-panel/config/environments.example.yml',
    ];
    foreach ($candidates as $file) {
        if (! is_file($file)) {
            continue;
        }
        $parsed = parse_simple_yaml((string) file_get_contents($file));
        $apps = normalize_apps(is_array($parsed['environments'] ?? null) ? $parsed['environments'] : []);
        if ($apps !== []) {
            $cache = ['apps' => apply_apache_domains($apps)];

            return $cache;
        }
    }
    global $CONFIG;
    $cache = ['apps' => $CONFIG['apps']];

    return $cache;
}

function apps_config(): array
{
    return panel_config()['apps'];
}

/** Minimal YAML for the environments file: nested maps, scalar values, comments. */
function parse_simple_yaml(string $text): array
{
    $data = [];
    $stack = [];
    foreach (preg_split('/\R/', $text) ?: [] as $line) {
        if (trim($line) === '' || str_starts_with(ltrim($line), '#')) {
            continue;
        }
        $indent = strlen($line) - strlen(ltrim($line, " \t"));
        $line = trim($line);
        if (! preg_match('/^([^:]+):(.*)$/', $line, $m)) {
            continue;
        }
        $key = trim($m[1]);
        $raw = trim($m[2]);
        while ($stack !== [] && end($stack)[0] >= $indent) {
            array_pop($stack);
        }
        $target = &$data;
        foreach ($stack as [, $pathKey]) {
            if (! isset($target[$pathKey]) || ! is_array($target[$pathKey])) {
                $target[$pathKey] = [];
            }
            $target = &$target[$pathKey];
        }
        if ($raw === '') {
            $target[$key] = [];
            $stack[] = [$indent, $key];
        } else {
            $target[$key] = parse_yaml_scalar($raw);
        }
        unset($target);
    }

    return $data;
}

function parse_yaml_scalar(string $raw)
{
    if (preg_match('/^"(.*)"$/s', $raw, $m) || preg_match("/^'(.*)'$/s", $raw, $m)) {
        return $m[1];
    }
    if ($raw === 'null' || $raw === '~') {
        return null;
    }
    if ($raw === 'true') {
        return true;
    }
    if ($raw === 'false') {
        return false;
    }
    if (preg_match('/^-?\d+$/', $raw)) {
        return (int) $raw;
    }

    return $raw;
}

function normalize_apps(array $environments): array
{
    $apps = [];
    foreach ($environments as $name => $meta) {
        if (! is_array($meta)) {
            continue;
        }
        $uuid = (string) ($meta['app_uuid'] ?? $meta['uuid'] ?? '');
        if ($uuid === '') {
            continue;
        }
        $domains = is_array($meta['domains'] ?? null) ? $meta['domains'] : [];
        $refs = is_array($meta['refs'] ?? null) ? $meta['refs'] : [];
        $colors = [];
        foreach (is_array($meta['colors'] ?? null) ? $meta['colors'] : [] as $colorName => $color) {
            if (! is_array($color)) {
                continue;
            }
            $colorUuid = (string) ($color['app_uuid'] ?? $color['uuid'] ?? '');
            if ($colorUuid === '') {
                continue;
            }
            $colors[(string) $colorName] = [
                'name' => (string) $colorName,
                'uuid' => $colorUuid,
                'api_port' => (int) ($color['api_port'] ?? 0),
                'front_port' => (int) ($color['front_port'] ?? 0),
            ];
        }
        $apps[(string) $name] = [
            'name' => (string) $name,
            'uuid' => $uuid,
            'colors' => $colors,
            'api' => rtrim((string) ($meta['api_url'] ?? $meta['api'] ?? ''), '/'),
            'front' => rtrim((string) ($meta['front_url'] ?? $meta['front'] ?? ''), '/'),
            'domains' => [
                'api' => (string) ($domains['api'] ?? ''),
                'front' => (string) ($domains['front'] ?? ''),
            ],
            'refs' => [
                'backend' => (string) ($refs['backend'] ?? 'master'),
                'frontend' => (string) ($refs['frontend'] ?? 'master'),
                'parser' => (string) ($refs['parser'] ?? 'master'),
            ],
            'api_port' => (int) ($meta['api_port'] ?? 0),
            'front_port' => (int) ($meta['front_port'] ?? 0),
            'environment_uuid' => (string) ($meta['environment_uuid'] ?? ''),
        ];
    }

    return $apps;
}

/**
 * Public hostnames Apache serves for each environment, read from the vhost files.
 * A vhost that includes snippets/dentelo-<env>-<api|front>.conf maps its ServerName to that
 * environment and side. Listener-only vhosts with a bare internal name (beta2-api on 8181) have
 * no dot in ServerName and are ignored. When several hostnames map to the same target, HTTPS wins.
 *
 * @return array<string, array<string, array{host: string, scheme: string}>>
 */
function apache_domains(string $sitesDir = '/etc/apache2/sites-enabled'): array
{
    $out = [];
    foreach (glob(rtrim($sitesDir, '/') . '/*.conf') ?: [] as $file) {
        if (! is_file($file) || ! is_readable($file)) {
            continue;
        }
        $text = (string) file_get_contents($file);
        if (! preg_match('/^[ \t]*ServerName[ \t]+(\S+)/mi', $text, $m)) {
            continue;
        }
        $host = strtolower(rtrim((string) $m[1], '.'));
        if (! str_contains($host, '.') || ! preg_match('/^[a-z0-9.-]+$/', $host)) {
            continue;
        }
        if (! preg_match_all('/^[ \t]*Include(?:Optional)?[ \t]+\S*dentelo-([a-z0-9_-]+)-(api|front)\.conf\b/mi', $text, $matches, PREG_SET_ORDER)) {
            continue;
        }
        $scheme = preg_match('/SSLEngine[ \t]+on\b|:[ \t]*443\b/i', $text) ? 'https' : 'http';
        foreach ($matches as $match) {
            $env = strtolower((string) $match[1]);
            $kind = strtolower((string) $match[2]);
            if (! isset($out[$env][$kind]) || ($out[$env][$kind]['scheme'] === 'http' && $scheme === 'https')) {
                $out[$env][$kind] = ['host' => $host, 'scheme' => $scheme];
            }
        }
    }
    ksort($out);

    return $out;
}

/**
 * Override the fallback URLs/domains from environments.yml with the hostnames Apache actually
 * routes. Targets without a vhost keep the configured fallback (e.g. an API reachable only on a
 * loopback port so far).
 */
function apply_apache_domains(array $apps, ?array $apache = null): array
{
    $apache ??= apache_domains();
    foreach ($apps as $name => $app) {
        if (! is_array($app)) {
            continue;
        }
        foreach (['api', 'front'] as $kind) {
            $entry = $apache[$name][$kind] ?? null;
            if (! is_array($entry) || empty($entry['host'])) {
                continue;
            }
            $host = (string) $entry['host'];
            $apps[$name][$kind] = ($entry['scheme'] ?? 'https') . '://' . $host;
            if (! is_array($apps[$name]['domains'] ?? null)) {
                $apps[$name]['domains'] = [];
            }
            $apps[$name]['domains'][$kind] = $host;
        }
    }

    return $apps;
}

/** Colours of an environment (blue/green). Empty when the environment has a single application. */
function env_colors(array $app): array
{
    return is_array($app['colors'] ?? null) ? $app['colors'] : [];
}

/** Active colour from config/active-<env>.json; the first colour when the file is missing. */
function env_active_color(string $env, array $app): string
{
    $colors = env_colors($app);
    if ($colors === []) {
        return '';
    }
    $state = json_decode((string) @file_get_contents(PANEL_ROOT . '/config/active-' . $env . '.json'), true);
    $color = is_array($state) ? (string) ($state['color'] ?? '') : '';
    if ($color !== '' && isset($colors[$color])) {
        return $color;
    }
    $names = array_keys($colors);

    return (string) $names[0];
}

/** The other colour: the one a deploy goes to while the active colour keeps serving. */
function env_inactive_color(string $env, array $app): string
{
    $colors = env_colors($app);
    $active = env_active_color($env, $app);
    foreach (array_keys($colors) as $name) {
        if ((string) $name !== $active) {
            return (string) $name;
        }
    }

    return $active;
}

/** Persist the colour that Apache now points at. */
function env_save_active_color(string $env, string $color, string $deployment = ''): void
{
    $payload = ['color' => $color, 'deployment' => $deployment, 'at' => date('c')];
    @file_put_contents(PANEL_ROOT . '/config/active-' . $env . '.json', json_encode($payload, JSON_UNESCAPED_SLASHES) . "\n");
}

/** URL env values written to the application on every deploy. */
function panel_url_envs(array $app): array
{
    $api = rtrim((string) ($app['api'] ?? ''), '/');
    $front = rtrim((string) ($app['front'] ?? ''), '/');
    $out = [];
    if ($api !== '') {
        $nextApi = preg_match('#/api$#', $api) ? $api : $api . '/api';
        $host = (string) (parse_url($api, PHP_URL_HOST) ?: '');
        $out[] = ['APP_URL', $api, false, true];
        $out[] = ['NEXT_PUBLIC_API_URL', $nextApi, true, false];
        if ($host !== '') {
            $out[] = ['NEXT_PUBLIC_IMAGE_HOSTNAME', $host, true, false];
        }
    }
    if ($front !== '') {
        $out[] = ['FRONTEND_URL', $front, false, true];
    }

    return $out;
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

function set_env_or_create(string $appUuid, string $key, string $value, bool $buildtime, bool $runtime): array
{
    $result = set_env($appUuid, $key, $value, $buildtime, $runtime);
    if ((int) $result[0] === 404) {
        $result = coolify('POST', '/applications/' . rawurlencode($appUuid) . '/envs', [
            'key' => $key,
            'value' => $value,
            'is_preview' => false,
            'is_buildtime' => $buildtime,
            'is_runtime' => $runtime,
        ]);
    }

    return $result;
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
    record_deploy_row($env, $app, $refs, $tag, $deployment);
}

function record_deploy_row(
    string $env,
    string $app,
    array $refs,
    string $tag,
    string $deployment,
    string $pipeline = '',
    string $testRun = '',
    string $testStatus = '',
    string $status = 'queued',
    string $error = '',
    string $color = ''
): void {
    $row = [
        'ts' => time(),
        'env' => $env,
        'app' => $app,
        'tag' => $tag,
        'deployment' => $deployment,
        'pipeline' => $pipeline,
        'test_run' => $testRun,
        'test_status' => $testStatus,
        'backend' => $refs['backend'] ?? '',
        'frontend' => $refs['frontend'] ?? '',
        'parser' => $refs['parser'] ?? '',
        'status' => $status,
    ];
    if ($color !== '') {
        $row['color'] = $color;
    }
    if ($error !== '') {
        $row['error'] = $error;
    }
    @file_put_contents(DEPLOYS_LOG, json_encode($row, JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
}

function record_deploy_status(string $deployment, string $status, string $pipeline = '', array $extra = []): void
{
    $row = ['ts' => time(), 'status_ts' => time(), 'deployment' => $deployment, 'status' => $status];
    if ($pipeline !== '') {
        $row['pipeline'] = $pipeline;
    }
    foreach ($extra as $key => $value) {
        if ($value !== '' && $value !== null) {
            $row[$key] = $value;
        }
    }
    @file_put_contents(DEPLOYS_LOG, json_encode($row, JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
}

function record_pipeline_result(string $pipeline, string $status, string $testStatus, string $error = ''): void
{
    $row = [
        'ts' => time(),
        'status_ts' => time(),
        'pipeline' => $pipeline,
        'status' => $status,
        'test_status' => $testStatus,
    ];
    if ($error !== '') {
        $row['error'] = $error;
    }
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
        if (!is_array($row)) {
            continue;
        }
        $id = (string) ($row['pipeline'] ?? '');
        if ($id === '') {
            $id = (string) ($row['deployment'] ?? '');
        }
        if ($id === '') {
            continue;
        }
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

function pipeline_for_deployment(string $deployment): string
{
    foreach (deploy_history(500) as $row) {
        if (($row['deployment'] ?? '') === $deployment && ! empty($row['pipeline'])) {
            return (string) $row['pipeline'];
        }
    }

    return '';
}

function pipeline_row(string $pipeline): ?array
{
    foreach (deploy_history(500) as $row) {
        if (($row['pipeline'] ?? '') === $pipeline) {
            return $row;
        }
    }

    return null;
}

function pipeline_status(string $pipeline): array
{
    $row = pipeline_row($pipeline);
    if ($row === null) {
        return ['ok' => false, 'error' => 'Pipeline not found'];
    }
    $testRun = (string) ($row['test_run'] ?? '');
    $test = $testRun !== '' ? test_status($testRun) : ['status' => '', 'log' => ''];
    $deployment = (string) ($row['deployment'] ?? '');
    $log = (string) ($test['log'] ?? '');
    if ($deployment !== '') {
        $deployLog = deployment_logs($deployment);
        if ($deployLog !== '') {
            $log = $deployLog;
        }
    }

    return [
        'ok' => true,
        'status' => (string) ($row['status'] ?? ''),
        'test_status' => (string) ($row['test_status'] ?? ($test['status'] ?? '')),
        'test_run' => $testRun,
        'deployment' => $deployment,
        'tag' => (string) ($row['tag'] ?? ''),
        'error' => (string) ($row['error'] ?? ''),
        'log' => $log,
    ];
}

/** Set refs/tag/public URLs and trigger the Coolify deploy. Called by the tests pipeline.
 *  With colours configured the deploy goes to the inactive colour, and after-deploy.sh flips
 *  Apache only after that colour answers its health checks; the active colour keeps serving. */
function perform_deploy(string $env, array $refs, string $tag, string $pipeline, string $testRun): array
{
    $apps = apps_config();
    if (! isset($apps[$env])) {
        return ['ok' => false, 'error' => 'Unknown environment'];
    }
    $app = $apps[$env];
    $colors = env_colors($app);
    $color = '';
    $apiPort = 0;
    $frontPort = 0;
    if ($colors !== []) {
        $color = env_inactive_color($env, $app);
        $target = $colors[$color];
        $uuid = (string) $target['uuid'];
        $apiPort = (int) $target['api_port'];
        $frontPort = (int) $target['front_port'];
    } else {
        $uuid = (string) $app['uuid'];
    }
    $values = [
        ['BACKEND_REF', $refs['backend'], true, false],
        ['FRONTEND_REF', $refs['frontend'], true, false],
        ['PARSER_REF', $refs['parser'], true, false],
        ['RELEASE_TAG', $tag, true, true],
    ];
    if ($colors !== []) {
        $values[] = ['WEB_PORT', (string) $apiPort, false, true];
        $values[] = ['FRONT_PORT', (string) $frontPort, false, true];
    }
    foreach (panel_url_envs($app) as $item) {
        $values[] = $item;
    }
    $errors = [];
    foreach ($values as [$key, $value, $buildtime, $runtime]) {
        [$code, $data, $raw] = set_env_or_create($uuid, $key, (string) $value, (bool) $buildtime, (bool) $runtime);
        if ($code < 200 || $code >= 300) {
            $errors[] = $key . ': HTTP ' . $code . ' ' . ($data['message'] ?? mb_substr($raw, 0, 200));
        }
    }
    if ($errors !== []) {
        return ['ok' => false, 'error' => implode('; ', $errors)];
    }
    [$code, $data, $raw] = coolify('POST', '/deploy', ['uuid' => $uuid]);
    $deployment = $data['deployments'][0]['deployment_uuid'] ?? null;
    if ($code < 200 || $code >= 300 || ! $deployment) {
        return ['ok' => false, 'error' => 'Deploy failed: HTTP ' . $code . ' ' . mb_substr($raw, 0, 300)];
    }
    record_deploy_row($env, $uuid, $refs, $tag, (string) $deployment, $pipeline, $testRun, 'passed', 'queued', '', $color);
    if ($colors !== []) {
        $logDir = RUNS_DIR . '/' . $testRun;
        @mkdir($logDir, 0700, true);
        $cmd = 'nohup /usr/bin/env bash ' . escapeshellarg(PANEL_ROOT . '/after-deploy.sh')
            . ' ' . escapeshellarg($env)
            . ' ' . escapeshellarg($pipeline)
            . ' ' . escapeshellarg((string) $deployment)
            . ' ' . escapeshellarg($color)
            . ' ' . escapeshellarg((string) $apiPort)
            . ' ' . escapeshellarg((string) $frontPort)
            . ' >> ' . escapeshellarg($logDir . '/deploy.log') . ' 2>&1 & echo $!';
        shell_exec($cmd);
    }

    return ['ok' => true, 'deployment' => (string) $deployment, 'tag' => $tag, 'color' => $color];
}

/** Latest finished deploy of an environment, optionally for one colour. */
function last_finished_deploy(string $env, string $color = ''): ?array
{
    foreach (deploy_history(500) as $row) {
        if (($row['env'] ?? '') !== $env || ($row['status'] ?? '') !== 'finished') {
            continue;
        }
        if ($color !== '' && (string) ($row['color'] ?? $row['active_color'] ?? '') !== $color) {
            continue;
        }

        return $row;
    }

    return null;
}

/**
 * One-click rollback of a blue-green environment: point Apache at the previous colour (the
 * release that served before the current deploy). The target colour health-checks first, so a
 * broken previous colour never takes traffic; snippets are restored if Apache configtest fails.
 */
function perform_rollback(string $env): array
{
    $apps = apps_config();
    if (! isset($apps[$env])) {
        return ['ok' => false, 'error' => 'Unknown environment'];
    }
    $app = $apps[$env];
    $colors = env_colors($app);
    if ($colors === []) {
        return ['ok' => false, 'error' => 'Environment ' . $env . ' has no blue-green colours'];
    }
    $from = env_active_color($env, $app);
    $to = env_inactive_color($env, $app);
    if ($to === '' || $to === $from || ! isset($colors[$to])) {
        return ['ok' => false, 'error' => 'No previous colour to roll back to'];
    }
    foreach (deploy_history(500) as $row) {
        if (($row['env'] ?? '') !== $env) {
            continue;
        }
        if (in_array((string) ($row['status'] ?? ''), ['testing', 'queued', 'in_progress', 'running'], true)) {
            return ['ok' => false, 'error' => 'Deploy in progress for ' . $env . ' — rollback is unavailable until it finishes'];
        }
    }
    $target = $colors[$to];
    $apiPort = (int) ($target['api_port'] ?? 0);
    $frontPort = (int) ($target['front_port'] ?? 0);
    if ($apiPort <= 0 || $frontPort <= 0) {
        return ['ok' => false, 'error' => 'Colour ' . $to . ' has no ports configured'];
    }
    $previous = last_finished_deploy($env, $to);
    $deployment = (string) ($previous['deployment'] ?? '');

    $script = PANEL_ROOT . '/rollback.sh';
    if (! is_file($script)) {
        $script = dirname(__DIR__) . '/deploy-panel/rollback.sh';
    }
    if (! is_file($script)) {
        return ['ok' => false, 'error' => 'rollback.sh is missing'];
    }

    $lockFile = PANEL_ROOT . '/.rollback-' . preg_replace('/[^A-Za-z0-9_-]/', '', $env) . '.lock';
    $lock = @fopen($lockFile, 'c');
    if ($lock === false) {
        return ['ok' => false, 'error' => 'Cannot open rollback lock'];
    }
    if (! flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);

        return ['ok' => false, 'error' => 'Rollback already in progress'];
    }
    try {
        $cmd = '/usr/bin/env bash ' . escapeshellarg($script)
            . ' ' . escapeshellarg($env)
            . ' ' . escapeshellarg($from)
            . ' ' . escapeshellarg($to)
            . ' ' . escapeshellarg((string) $apiPort)
            . ' ' . escapeshellarg((string) $frontPort)
            . ' ' . escapeshellarg($deployment)
            . ' 2>&1';
        $raw = (string) shell_exec($cmd);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }

    $result = null;
    foreach (array_reverse(preg_split('/\R/', trim($raw)) ?: []) as $line) {
        $decoded = json_decode((string) $line, true);
        if (is_array($decoded) && array_key_exists('ok', $decoded)) {
            $result = $decoded;
            break;
        }
    }
    if (! is_array($result)) {
        return ['ok' => false, 'error' => 'Rollback script returned no result: ' . mb_substr(trim($raw), 0, 300)];
    }
    if (! ($result['ok'] ?? false)) {
        return [
            'ok' => false,
            'error' => (string) ($result['error'] ?? 'Rollback failed'),
            'from_color' => $from,
            'to_color' => $to,
            'log' => (string) ($result['log'] ?? ''),
        ];
    }

    return [
        'ok' => true,
        'env' => $env,
        'from_color' => $from,
        'to_color' => $to,
        'deployment' => $deployment,
        'tag' => (string) ($previous['tag'] ?? ''),
        'api_port' => $apiPort,
        'front_port' => $frontPort,
        'log' => (string) ($result['log'] ?? ''),
    ];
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
    $history = deploy_history(500);
    $current = [];
    foreach (apps_config() as $name => $meta) {
        $activeColor = env_active_color($name, $meta);
        $lastFinished = null;
        $lastFinishedActive = null;
        $lastAny = null;
        foreach ($history as $row) {
            if (($row['env'] ?? '') !== $name) {
                continue;
            }
            $lastAny ??= $row;
            if (($row['status'] ?? '') === 'finished') {
                $lastFinished ??= $row;
                // The stack card shows what the active colour is serving (matters after a rollback).
                $rowColor = (string) ($row['color'] ?? $row['active_color'] ?? '');
                if ($activeColor !== '' && $rowColor === $activeColor) {
                    $lastFinishedActive = $row;
                    break;
                }
            }
        }
        $current[$name] = [
            'current' => $lastFinishedActive ?? $lastFinished,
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
                record_deploy_status($id, $new, (string) ($row['pipeline'] ?? ''));
            }
        }
    }
}

function overview(): array
{
    refresh_active_deploys();

    $urls = [];
    global $CONFIG;
    foreach (apps_config() as $name => $meta) {
        $colorApps = [];
        foreach (env_colors($meta) as $colorName => $color) {
            $colorApps[(string) $colorName] = (string) ($color['uuid'] ?? '');
        }
        $urls[$name] = [
            'api' => $meta['api'],
            'front' => $meta['front'],
            'domains' => $meta['domains'] ?? [],
            'active_color' => env_active_color($name, $meta),
            'colors' => array_keys(env_colors($meta)),
            'color_apps' => $colorApps,
            'app_uuid' => (string) ($meta['uuid'] ?? ''),
            'project_uuid' => (string) ($CONFIG['project_uuid'] ?? ''),
            'environment_uuid' => (string) ($meta['environment_uuid'] ?? ''),
        ];
    }

    $history = deploy_history(50);

    return [
        'current' => current_deploys(),
        'history' => $history,
        'tests' => tests_history(30),
        'urls' => $urls,
        'e2e' => e2e_by_pipeline(),
        'e2e_support' => e2e_support_map($history),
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

    return mb_substr($text, -60000);
}

/** Full deployment log for the stand-alone log page (up to ~2 MB, no tail cut). */
function deployment_log_full(string $id): string
{
    if (!preg_match('/^[a-z0-9]{10,40}$/', $id)) {
        return '';
    }
    $sql = "select right(coalesce(logs,''), 2000000) from application_deployment_queues"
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

    return (string) preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $text);
}

function test_status(string $id): array
{
    if (!preg_match('/^[a-f0-9]{8,24}$/', $id)) {
        return ['status' => 'unknown', 'log' => ''];
    }
    $dir = RUNS_DIR . '/' . $id;
    $status = trim((string) @file_get_contents($dir . '/status'));
    $log = (string) shell_exec('tail -c 60000 ' . escapeshellarg($dir . '/test.log') . ' 2>/dev/null');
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

const ACTIVE_PIPELINE_STATUSES = ['running', 'testing', 'queued', 'in_progress'];

/** Serialize deploy start/cancel decisions across the PHP server workers. */
function deploy_control_lock()
{
    $handle = @fopen(PANEL_ROOT . '/.deploy-control.lock', 'c');
    if ($handle === false) {
        return null;
    }
    flock($handle, LOCK_EX);

    return $handle;
}

function deploy_control_unlock($handle): void
{
    if ($handle) {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function active_env_pipelines(string $env): array
{
    $rows = [];
    foreach (deploy_history(300) as $row) {
        if (($row['env'] ?? '') !== $env || empty($row['pipeline'])) {
            continue;
        }
        if (in_array((string) ($row['status'] ?? ''), ACTIVE_PIPELINE_STATUSES, true)) {
            $rows[] = $row;
        }
    }

    return $rows;
}

function proc_cmdline(int $pid): string
{
    $raw = @file_get_contents('/proc/' . $pid . '/cmdline');
    if (!is_string($raw) || $raw === '') {
        return '';
    }

    return trim(str_replace("\0", ' ', $raw));
}

function proc_stat_fields(int $pid): array
{
    $stat = @file_get_contents('/proc/' . $pid . '/stat');
    if (!is_string($stat)) {
        return [];
    }
    $pos = strrpos($stat, ')');
    if ($pos === false) {
        return [];
    }

    return preg_split('/\s+/', trim(substr($stat, $pos + 1))) ?: [];
}

function proc_is_gone_or_zombie(int $pid): bool
{
    $fields = proc_stat_fields($pid);
    if ($fields === []) {
        return true;
    }

    return strtoupper((string) ($fields[0] ?? '')) === 'Z';
}

/** PIDs of the panel scripts that belong to one pipeline and its test run. */
function pipeline_root_pids(string $pipeline, string $testRun): array
{
    $pids = [];
    foreach (glob('/proc/[0-9]*', GLOB_ONLYDIR) ?: [] as $dir) {
        $pid = (int) basename($dir);
        if ($pid <= 1 || $pid === getmypid()) {
            continue;
        }
        $cmd = proc_cmdline($pid);
        if ($cmd === '') {
            continue;
        }
        $isPipeline = $pipeline !== '' && str_contains($cmd, $pipeline)
            && (str_contains($cmd, 'deploy-panel/deploy-pipeline.sh') || str_contains($cmd, 'deploy-panel/after-deploy.sh'));
        $isTests = $testRun !== '' && str_contains($cmd, $testRun) && str_contains($cmd, 'deploy-panel/run-tests.sh');
        if ($isPipeline || $isTests) {
            $pids[] = $pid;
        }
    }

    return array_values(array_unique($pids));
}

/** Expand PIDs with all descendants (children, grandchildren, ...). */
function process_tree_pids(array $roots): array
{
    $children = [];
    foreach (glob('/proc/[0-9]*', GLOB_ONLYDIR) ?: [] as $dir) {
        $pid = (int) basename($dir);
        $ppid = (int) (proc_stat_fields($pid)[1] ?? 0);
        if ($ppid > 0) {
            $children[$ppid][] = $pid;
        }
    }
    $seen = [];
    $stack = $roots;
    while ($stack !== []) {
        $pid = array_pop($stack);
        if (isset($seen[$pid])) {
            continue;
        }
        $seen[$pid] = true;
        foreach ($children[$pid] ?? [] as $child) {
            $stack[] = $child;
        }
    }

    return array_keys($seen);
}

function kill_process_tree(array $roots, int $graceSeconds = 8): void
{
    $all = process_tree_pids($roots);
    if ($all === []) {
        return;
    }
    foreach ($all as $pid) {
        if ($pid > 1 && $pid !== getmypid() && !proc_is_gone_or_zombie($pid)) {
            @posix_kill($pid, 15);
        }
    }
    $deadline = microtime(true) + $graceSeconds;
    while (microtime(true) < $deadline) {
        $alive = false;
        foreach ($all as $pid) {
            if ($pid > 1 && !proc_is_gone_or_zombie($pid)) {
                $alive = true;
                break;
            }
        }
        if (!$alive) {
            break;
        }
        usleep(200000);
    }
    foreach ($all as $pid) {
        if ($pid > 1 && $pid !== getmypid() && !proc_is_gone_or_zombie($pid)) {
            @posix_kill($pid, 9);
        }
    }
}

/** Remove containers, volumes, networks and images left by an interrupted test run. */
function cleanup_cancelled_test_run(string $testRun): void
{
    if (!preg_match('/^[a-f0-9]{8,24}$/', $testRun)) {
        return;
    }
    $tag = 'paneltest-' . $testRun;
    $commands = [
        'docker ps -aq --filter ' . escapeshellarg('label=com.docker.compose.project=' . $tag) . ' | xargs -r docker rm -f >/dev/null 2>&1',
        'docker ps -aq --filter ' . escapeshellarg('ancestor=dentelo-api:' . $tag . '-test') . ' | xargs -r docker rm -f >/dev/null 2>&1',
        'docker ps -aq --filter ' . escapeshellarg('ancestor=dentelo-front:' . $tag . '-test') . ' | xargs -r docker rm -f >/dev/null 2>&1',
        'docker volume ls -q --filter ' . escapeshellarg('label=com.docker.compose.project=' . $tag) . ' | xargs -r docker volume rm -f >/dev/null 2>&1',
        'docker network ls -q --filter ' . escapeshellarg('label=com.docker.compose.project=' . $tag) . ' | xargs -r docker network rm >/dev/null 2>&1',
        'docker image rm -f dentelo-api:' . $tag . '-test dentelo-front:' . $tag . '-test dentelo-api:' . $tag
            . ' dentelo-web:' . $tag . ' dentelo-front:' . $tag . ' dentelo-parser:' . $tag . ' >/dev/null 2>&1',
    ];
    shell_exec(implode('; ', $commands));
}

function wait_coolify_deployment_final(string $deployment, int $seconds = 60): string
{
    $deadline = microtime(true) + $seconds;
    $status = '';
    do {
        [$code, $data] = coolify('GET', '/deployments/' . rawurlencode($deployment));
        if ($code === 404) {
            return 'not-found';
        }
        if ($code === 200 && is_array($data)) {
            $status = (string) ($data['status'] ?? '');
            if ($status !== '' && !in_array($status, ['queued', 'in_progress'], true)) {
                return $status;
            }
        }
        usleep(1000000);
    } while (microtime(true) < $deadline);

    return $status;
}

/**
 * Stop active pipelines of an environment before GitHub starts a new deploy:
 * kills the local test/deploy scripts, cancels a queued or building Coolify
 * deployment and marks the superseded pipelines as cancelled.
 *
 * @return array{cancelled: array<int, string>, error: string}
 */
function cancel_active_pipelines(string $env): array
{
    $cancelled = [];
    $error = '';
    foreach (active_env_pipelines($env) as $row) {
        $pipeline = (string) ($row['pipeline'] ?? '');
        $testRun = (string) ($row['test_run'] ?? '');
        $deployment = (string) ($row['deployment'] ?? '');
        if ($pipeline === '') {
            continue;
        }

        if ($deployment !== '') {
            [$code, $data] = coolify('GET', '/deployments/' . rawurlencode($deployment));
            $status = $code === 200 && is_array($data) ? (string) ($data['status'] ?? '') : '';
            if ($code !== 200 && $code !== 404) {
                $error = 'Cannot read Coolify deployment ' . $deployment . ': HTTP ' . $code;
                break;
            }
            if ($code === 200 && !in_array($status, ['queued', 'in_progress'], true)) {
                // Already finished/failed: let after-deploy.sh finish or fail on its own.
                continue;
            }
            if ($code === 200) {
                [$cancelCode, $cancelData, $cancelRaw] = coolify('POST', '/deployments/' . rawurlencode($deployment) . '/cancel');
                if ($cancelCode < 200 || $cancelCode >= 300) {
                    $message = (string) ($cancelData['message'] ?? mb_substr((string) $cancelRaw, 0, 200));
                    if (stripos($message, 'cannot be cancelled') !== false) {
                        continue;
                    }
                    $error = 'Cannot cancel Coolify deployment ' . $deployment . ': HTTP ' . $cancelCode . ' ' . $message;
                    break;
                }
                $final = wait_coolify_deployment_final($deployment, 60);
                if (in_array($final, ['queued', 'in_progress', ''], true)) {
                    $error = 'Coolify deployment ' . $deployment . ' did not stop in time (' . ($final ?: 'unknown') . ')';
                    break;
                }
            }
        }

        kill_process_tree(pipeline_root_pids($pipeline, $testRun));
        cleanup_cancelled_test_run($testRun);
        $testStatus = ($row['test_status'] ?? '') === 'passed' ? 'passed' : 'cancelled';
        record_pipeline_result($pipeline, 'cancelled', $testStatus, 'superseded by a newer deploy');
        $cancelled[] = $pipeline;
    }

    return ['cancelled' => $cancelled, 'error' => $error];
}

// ---------------------------------------------------------------------------------------------
// Browser tests (Playwright, dentelo-web/e2e) on a throwaway stack. run-e2e.sh does the work; the
// bridge starts it, reads its files and stops it. Runs live in /srv/deploy-panel/e2e/<id>/:
// meta.json, status, finished, run.log, shas.json, summary.json and artifacts/ (playwright.log,
// report/, test-results/, compose.log.gz).
// ---------------------------------------------------------------------------------------------

const E2E_DIR = PANEL_ROOT . '/e2e';
const E2E_KEEP_RUNS = 20;
/** A branch carries the browser tests when it has these files (scripts/e2e.sh checks the same). */
const E2E_MARKERS = [
    'backend' => 'database/seeders/E2eSeeder.php',
    'frontend' => 'e2e/package-lock.json',
];
const E2E_FINAL_STATUSES = ['passed', 'failed', 'cancelled', 'interrupted'];

function e2e_valid_id(string $id): bool
{
    return preg_match('/^[a-f0-9]{8,24}$/', $id) === 1;
}

function e2e_dir(string $id): string
{
    return E2E_DIR . '/' . $id;
}

function e2e_file_text(string $path): string
{
    return trim((string) @file_get_contents($path));
}

/** Log text safe for JSON: no colour codes, valid UTF-8 even when a tail cuts a character. */
function e2e_clean_text(string $text): string
{
    $text = (string) preg_replace('/\x1b\[[0-9;?]*[A-Za-z]/', '', $text);

    return mb_scrub($text, 'UTF-8');
}

/**
 * Does the branch carry the browser tests? Read from the bare mirrors behind the branch lists
 * (trees only, nothing is cloned). null: unknown (no mirror, not a branch of the mirror).
 */
function e2e_ref_support(string $repoKey, string $ref): ?bool
{
    static $cache = [];
    global $CONFIG;
    $name = (string) ($CONFIG['repos'][$repoKey] ?? '');
    $marker = E2E_MARKERS[$repoKey] ?? '';
    if ($name === '' || $marker === '' || ! valid_ref($ref)) {
        return null;
    }
    $key = $repoKey . ':' . $ref;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $result = null;
    $mirror = CACHE_DIR . '/git/' . $name . '.git';
    if (is_dir($mirror . '/objects')) {
        $git = 'git -C ' . escapeshellarg($mirror) . ' ';
        $commit = trim((string) shell_exec($git . 'rev-parse --verify --quiet ' . escapeshellarg('refs/heads/' . $ref . '^{commit}') . ' 2>/dev/null'));
        if ($commit !== '') {
            $found = trim((string) shell_exec($git . 'ls-tree --name-only ' . escapeshellarg($commit) . ' -- ' . escapeshellarg($marker) . ' 2>/dev/null'));
            $result = $found === $marker;
        }
    }
    $cache[$key] = $result;

    return $result;
}

/** PIDs of the runner of one run: bash /srv/deploy-panel/run-e2e.sh <id> <backend> <frontend>. */
function e2e_root_pids(string $id): array
{
    if (! e2e_valid_id($id)) {
        return [];
    }
    $pids = [];
    foreach (glob('/proc/[0-9]*', GLOB_ONLYDIR) ?: [] as $dir) {
        $pid = (int) basename($dir);
        if ($pid <= 1 || $pid === getmypid()) {
            continue;
        }
        $cmd = proc_cmdline($pid);
        if ($cmd !== '' && str_contains($cmd, 'deploy-panel/run-e2e.sh ' . $id . ' ') && ! proc_is_gone_or_zombie($pid)) {
            $pids[] = $pid;
        }
    }

    return $pids;
}

/** "running" without a live runner (host restart, kill -9) reads as "interrupted". */
function e2e_status_of(string $id): string
{
    $file = e2e_dir($id) . '/status';
    $status = e2e_file_text($file);
    if ($status === '') {
        return 'unknown';
    }
    if ($status === 'running' && e2e_root_pids($id) === []) {
        // The runner writes its final status just before it exits: read once more.
        clearstatcache(true, $file);
        $status = e2e_file_text($file);

        return $status === 'running' ? 'interrupted' : $status;
    }

    return $status;
}

function e2e_meta(string $id): array
{
    $meta = json_decode((string) @file_get_contents(e2e_dir($id) . '/meta.json'), true);

    return is_array($meta) ? $meta : [];
}

/** Playwright output of a run: inside the clone while it runs, in artifacts/ once it is over. */
function e2e_playwright_log(string $id): string
{
    $dir = e2e_dir($id);
    foreach ([$dir . '/artifacts/playwright.log', $dir . '/repo/e2e-artifacts/playwright.log'] as $file) {
        if (is_file($file)) {
            return e2e_clean_text((string) @file_get_contents($file, false, null, 0, 4 * 1024 * 1024));
        }
    }

    return '';
}

/** The e2e/ directory with the spec sources of a run: in the clone while it runs, a copy afterwards. */
function e2e_spec_root(string $id): string
{
    $dir = e2e_dir($id);
    foreach ([$dir . '/repo/dentelo-web/e2e', $dir . '/artifacts/e2e-specs'] as $root) {
        if (is_dir($root . '/tests')) {
            return $root;
        }
    }

    return '';
}

/**
 * Is the test declared at tests/<file>:<line> marked test.fail() (a known bug, expected to fail)?
 * Without colours the list reporter prints such a test with the same ✘ as a real failure.
 */
function e2e_expects_failure(string $specRoot, string $file, int $line): bool
{
    static $sources = [];
    if ($specRoot === '' || $line < 1 || preg_match('#^tests/[A-Za-z0-9._/-]+\.spec\.ts$#', $file) !== 1 || str_contains($file, '..')) {
        return false;
    }
    $path = $specRoot . '/' . $file;
    if (! isset($sources[$path])) {
        $sources[$path] = is_file($path) ? (file($path, FILE_IGNORE_NEW_LINES) ?: []) : [];
    }
    $lines = $sources[$path];
    $end = min(count($lines), $line + 400);
    for ($i = $line - 1; $i < $end; $i++) {
        if ($i > $line - 1 && preg_match('/^\s*test(?:\.only)?\(/', $lines[$i]) === 1) {
            break;
        }
        if (str_contains($lines[$i], 'test.fail(')) {
            return true;
        }
    }

    return false;
}

/**
 * Progress from the Playwright list reporter: "Running 65 tests using 1 worker", one line per
 * finished test ("  ✓  12 [chromium] › tests/x.spec.ts:45:5 › … (3.2s)"), then the summary
 * ("  64 passed (10.9m)", "  1 failed"). The summary, once printed, is the authoritative count.
 * An expected failure (test.fail) counts as passed, as in the summary, and in expected_failures.
 */
function e2e_progress(string $log, string $specRoot = ''): array
{
    $out = [
        'total' => 0, 'done' => 0, 'passed' => 0, 'failed' => 0, 'skipped' => 0, 'flaky' => 0,
        'did_not_run' => 0, 'interrupted' => 0, 'expected_failures' => 0, 'duration' => '', 'summary' => false, 'last' => '',
    ];
    if (preg_match('/^Running (\d+) tests? using/m', $log, $m)) {
        $out['total'] = (int) $m[1];
    }
    if (preg_match_all('/^\s+(✓|✘|-|ok|x)\s+(\d+)\s+(\[[^\]]+\]\s+›\s+.+)$/mu', $log, $rows, PREG_SET_ORDER)) {
        foreach ($rows as $row) {
            $out['done']++;
            $out['last'] = trim((string) preg_replace('/(\s+\((?:retry #\d+|[\d.]+(?:ms|s|m|h))\))+\s*$/u', '', $row[3]));
            if ($row[1] === '✘' || $row[1] === 'x') {
                $where = preg_match('/›\s+(tests\/[^\s:]+\.spec\.ts):(\d+):\d+/u', $row[3], $at) === 1;
                if ($where && e2e_expects_failure($specRoot, $at[1], (int) $at[2])) {
                    $out['expected_failures']++;
                    $out['passed']++;
                } else {
                    $out['failed']++;
                }
            } elseif ($row[1] === '-') {
                $out['skipped']++;
            } else {
                $out['passed']++;
            }
        }
    }
    if (preg_match_all('/^\s+(\d+) (passed|failed|flaky|skipped|interrupted|did not run)(?: \(([^)]+)\))?\s*$/m', $log, $sums, PREG_SET_ORDER)) {
        foreach (['passed', 'failed', 'skipped', 'flaky', 'did_not_run', 'interrupted'] as $key) {
            $out[$key] = 0;
        }
        foreach ($sums as $sum) {
            $out[str_replace(' ', '_', $sum[2])] = (int) $sum[1];
            if (! empty($sum[3])) {
                $out['duration'] = $sum[3];
            }
        }
        $out['summary'] = true;
    }

    return $out;
}

/** Failed tests with the first line of their error, from the failure blocks Playwright prints at the end. */
function e2e_failure_details(string $log): array
{
    $out = [];
    $current = null;
    foreach (preg_split('/\R/u', $log) ?: [] as $line) {
        if (preg_match('/^\s+\d+\) (\[[^\]]+\] › .+?)\s*─*\s*$/u', $line, $m)) {
            if ($current !== null) {
                $out[] = $current;
            }
            $current = ['title' => trim($m[1]), 'error' => ''];

            continue;
        }
        if ($current === null) {
            continue;
        }
        if (preg_match('/^\s+\d+ (passed|failed|flaky|skipped|interrupted|did not run)\b/', $line)) {
            $out[] = $current;
            $current = null;

            continue;
        }
        $text = trim($line);
        if ($current['error'] === '' && $text !== '' && preg_match('/^[─━-]+$/u', $text) !== 1) {
            $current['error'] = mb_substr($text, 0, 300);
        }
    }
    if ($current !== null) {
        $out[] = $current;
    }

    return array_slice($out, 0, 50);
}

/** Progress of a finished run is stored once in summary.json; a running one is parsed on each call. */
function e2e_cached_progress(string $id, bool $final): array
{
    $file = e2e_dir($id) . '/summary.json';
    if ($final && is_file($file)) {
        $cached = json_decode((string) @file_get_contents($file), true);
        if (is_array($cached)) {
            return $cached;
        }
    }
    $progress = e2e_progress(e2e_playwright_log($id), e2e_spec_root($id));
    if ($final) {
        @file_put_contents($file, json_encode($progress, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    return $progress;
}

function e2e_row(string $id): array
{
    $dir = e2e_dir($id);
    $meta = e2e_meta($id);
    $shas = json_decode((string) @file_get_contents($dir . '/shas.json'), true);
    $shas = is_array($shas) ? $shas : [];
    $status = e2e_status_of($id);
    $final = in_array($status, E2E_FINAL_STATUSES, true);
    $started = (int) ($meta['ts'] ?? @filemtime($dir));
    $finished = (int) e2e_file_text($dir . '/finished');
    if ($final && $finished === 0) {
        $finished = (int) @filemtime($dir . '/status');
    }
    $progress = e2e_cached_progress($id, $final);

    return [
        'run' => $id,
        'ts' => $started,
        'finished_ts' => $finished,
        'duration' => $started > 0 ? max(0, ($finished > 0 ? $finished : time()) - $started) : 0,
        'status' => $status,
        'backend' => (string) ($meta['backend'] ?? ''),
        'frontend' => (string) ($meta['frontend'] ?? ''),
        'pipeline' => (string) ($meta['pipeline'] ?? ''),
        'source' => (string) ($meta['source'] ?? 'manual'),
        'backend_sha' => substr((string) ($shas['backend'] ?? ''), 0, 8),
        'frontend_sha' => substr((string) ($shas['frontend'] ?? ''), 0, 8),
        'infra_sha' => substr((string) ($shas['infra'] ?? ''), 0, 8),
        'total' => (int) ($progress['total'] ?? 0),
        'done' => (int) ($progress['done'] ?? 0),
        'passed' => (int) ($progress['passed'] ?? 0),
        'failed' => (int) ($progress['failed'] ?? 0),
        'skipped' => (int) ($progress['skipped'] ?? 0),
        'flaky' => (int) ($progress['flaky'] ?? 0),
        'did_not_run' => (int) ($progress['did_not_run'] ?? 0),
        'expected_failures' => (int) ($progress['expected_failures'] ?? 0),
        'tests_duration' => (string) ($progress['duration'] ?? ''),
        'summary' => (bool) ($progress['summary'] ?? false),
        'report' => is_file($dir . '/artifacts/report/index.html'),
    ];
}

function e2e_runs(int $limit = 30): array
{
    $rows = [];
    foreach (glob(E2E_DIR . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $id = basename($dir);
        if (e2e_valid_id($id)) {
            $rows[] = e2e_row($id);
        }
    }
    usort($rows, fn (array $a, array $b): int => ($b['ts'] ?? 0) <=> ($a['ts'] ?? 0));

    return array_slice($rows, 0, $limit);
}

function e2e_active_run(): ?string
{
    foreach (glob(E2E_DIR . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $id = basename($dir);
        if (e2e_valid_id($id) && e2e_file_text($dir . '/status') === 'running' && e2e_root_pids($id) !== []) {
            return $id;
        }
    }

    return null;
}

/** Last "== step ==" line of the run log: clone, fetch, build, start, seed, playwright, tear down. */
function e2e_phase(string $id): string
{
    $file = e2e_dir($id) . '/run.log';
    if (! is_file($file)) {
        return '';
    }
    $line = (string) shell_exec('grep -a -E ' . escapeshellarg('^== .+ ==$') . ' ' . escapeshellarg($file) . ' 2>/dev/null | tail -n 1');

    return mb_substr(trim(e2e_clean_text($line), "= \t\n\r"), 0, 160);
}

function e2e_log_text(string $id, int $bytes): string
{
    $file = e2e_dir($id) . '/run.log';
    $handle = is_file($file) ? @fopen($file, 'rb') : false;
    if ($handle === false) {
        return '';
    }
    if ((int) filesize($file) > $bytes) {
        fseek($handle, -$bytes, SEEK_END);
    }
    $text = (string) stream_get_contents($handle);
    fclose($handle);

    return e2e_clean_text($text);
}

/** Screenshots, videos and traces Playwright kept (failed tests, expected failures). */
function e2e_attachments(string $id): array
{
    $out = [];
    foreach (glob(e2e_dir($id) . '/artifacts/test-results/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $files = [];
        foreach (glob($dir . '/*') ?: [] as $file) {
            if (is_file($file)) {
                $files[] = [
                    'name' => basename($file),
                    'path' => 'test-results/' . basename($dir) . '/' . basename($file),
                    'size' => (int) filesize($file),
                ];
            }
        }
        if ($files !== []) {
            $out[] = ['dir' => basename($dir), 'files' => $files];
        }
    }

    return array_slice($out, 0, 60);
}

/** Everything the run page shows: the history row, the step, the log tail and the failures. */
function e2e_details(string $id): array
{
    $row = e2e_row($id);
    $dir = e2e_dir($id);
    $playwright = e2e_playwright_log($id);
    $final = in_array($row['status'], E2E_FINAL_STATUSES, true);

    return $row + [
        'phase' => e2e_phase($id),
        'last_test' => e2e_progress($playwright)['last'],
        'failures' => e2e_failure_details($playwright),
        'attachments' => $final ? e2e_attachments($id) : [],
        'has_playwright_log' => is_file($dir . '/artifacts/playwright.log'),
        'has_compose_log' => is_file($dir . '/artifacts/compose.log.gz'),
        'log' => e2e_log_text($id, 60000),
    ];
}

/** Absolute path of a file inside artifacts/ of a run, or null (missing, outside, not a file). */
function e2e_artifact_path(string $id, string $relative): ?string
{
    if (! e2e_valid_id($id) || $relative === '' || strlen($relative) > 400 || str_contains($relative, "\0")) {
        return null;
    }
    $root = realpath(e2e_dir($id) . '/artifacts');
    if ($root === false) {
        return null;
    }
    $path = realpath($root . '/' . ltrim($relative, '/'));
    if ($path === false || ! is_file($path) || ! str_starts_with($path, $root . '/')) {
        return null;
    }

    return $path;
}

function e2e_mime(string $path): string
{
    $types = [
        'html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8', 'mjs' => 'text/javascript; charset=utf-8',
        'css' => 'text/css; charset=utf-8', 'json' => 'application/json', 'map' => 'application/json',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
        'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'webm' => 'video/webm', 'mp4' => 'video/mp4',
        'zip' => 'application/zip', 'gz' => 'application/gzip',
        'md' => 'text/plain; charset=utf-8', 'txt' => 'text/plain; charset=utf-8', 'log' => 'text/plain; charset=utf-8',
        'ttf' => 'font/ttf', 'woff' => 'font/woff', 'woff2' => 'font/woff2',
    ];

    return $types[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
}

/** Keep the newest runs; older run directories (logs, report, videos) are removed. */
function e2e_prune(int $keep): void
{
    $runs = [];
    foreach (glob(E2E_DIR . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $id = basename($dir);
        if (e2e_valid_id($id)) {
            $runs[$id] = (int) (e2e_meta($id)['ts'] ?? @filemtime($dir));
        }
    }
    arsort($runs);
    foreach (array_slice(array_keys($runs), max(0, $keep)) as $id) {
        if (e2e_status_of($id) !== 'running') {
            shell_exec('rm -rf ' . escapeshellarg(e2e_dir($id)));
        }
    }
}

/**
 * Start a run of the browser tests for two refs. One run at a time: the e2e stack has fixed
 * names, subnets and ports. Deploy pipelines use their own lock and are never blocked by it.
 */
function e2e_start(string $backend, string $frontend, string $pipeline = '', string $source = 'manual'): array
{
    $repoNames = ['backend' => 'Dentelo', 'frontend' => 'dentelo-web'];
    foreach (['backend' => $backend, 'frontend' => $frontend] as $repoKey => $ref) {
        if (! valid_ref($ref)) {
            return ['ok' => false, 'code' => 400, 'error' => 'Invalid ' . $repoKey . ' ref'];
        }
        if (e2e_ref_support($repoKey, $ref) === false) {
            return ['ok' => false, 'code' => 409, 'error' => $repoNames[$repoKey] . '@' . $ref . ' has no browser tests (' . E2E_MARKERS[$repoKey] . ' is missing)'];
        }
    }
    if ($pipeline !== '' && preg_match('/^p[a-f0-9]{8,24}$/', $pipeline) !== 1) {
        return ['ok' => false, 'code' => 400, 'error' => 'Invalid pipeline id'];
    }
    $source = in_array($source, ['manual', 'deploy-history'], true) ? $source : 'manual';
    if (! is_dir(E2E_DIR) && ! @mkdir(E2E_DIR, 0700, true) && ! is_dir(E2E_DIR)) {
        return ['ok' => false, 'code' => 500, 'error' => 'Cannot create ' . E2E_DIR];
    }

    $lock = @fopen(PANEL_ROOT . '/.e2e-control.lock', 'c');
    if ($lock !== false) {
        flock($lock, LOCK_EX);
    }
    try {
        $active = e2e_active_run();
        if ($active !== null) {
            return ['ok' => false, 'code' => 409, 'error' => 'E2E run ' . $active . ' is still running', 'run' => $active];
        }
        e2e_prune(E2E_KEEP_RUNS - 1);

        $id = bin2hex(random_bytes(6));
        $dir = e2e_dir($id);
        if (! @mkdir($dir, 0700, true)) {
            return ['ok' => false, 'code' => 500, 'error' => 'Cannot create the run directory'];
        }
        file_put_contents($dir . '/meta.json', json_encode([
            'id' => $id,
            'ts' => time(),
            'started' => date('c'),
            'backend' => $backend,
            'frontend' => $frontend,
            'pipeline' => $pipeline,
            'source' => $source,
        ], JSON_UNESCAPED_SLASHES));
        file_put_contents($dir . '/status', 'running');
        $cmd = 'nohup /usr/bin/env bash ' . escapeshellarg(PANEL_ROOT . '/run-e2e.sh')
            . ' ' . escapeshellarg($id)
            . ' ' . escapeshellarg($backend)
            . ' ' . escapeshellarg($frontend)
            . ' > ' . escapeshellarg($dir . '/runner.out') . ' 2>&1 & echo $!';
        $pid = trim((string) shell_exec($cmd));

        return ['ok' => true, 'run' => $id, 'pid' => $pid, 'status' => 'running'];
    } finally {
        if ($lock !== false) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

/** Remove what the e2e stack of a run left: containers, volumes, networks and its images. */
function e2e_cleanup_stack(string $id): void
{
    if (! e2e_valid_id($id)) {
        return;
    }
    $project = escapeshellarg('label=com.docker.compose.project=dentelo-e2e');
    $tag = 'e2e-' . $id;
    shell_exec(implode('; ', [
        'docker ps -aq --filter ' . $project . ' | xargs -r docker rm -f >/dev/null 2>&1',
        'docker volume ls -q --filter ' . $project . ' | xargs -r docker volume rm -f >/dev/null 2>&1',
        'docker network ls -q --filter ' . $project . ' | xargs -r docker network rm >/dev/null 2>&1',
        'docker image rm -f dentelo-api:' . $tag . ' dentelo-web:' . $tag . ' dentelo-front:' . $tag . ' dentelo-e2e:' . $tag . ' >/dev/null 2>&1',
    ]));
}

/** Stop a run: the runner and scripts/e2e.sh trap TERM and remove the stack; KILL after the grace time. */
function e2e_cancel(string $id): array
{
    if (! e2e_valid_id($id) || ! is_dir(e2e_dir($id))) {
        return ['ok' => false, 'code' => 404, 'error' => 'Unknown e2e run'];
    }
    $dir = e2e_dir($id);
    $status = e2e_status_of($id);
    if (! in_array($status, ['running', 'interrupted'], true)) {
        return ['ok' => false, 'code' => 409, 'error' => 'E2E run is ' . $status];
    }
    @file_put_contents($dir . '/cancelled', (string) time());
    kill_process_tree(e2e_root_pids($id), 20);
    e2e_cleanup_stack($id);
    if (is_dir($dir . '/repo/e2e-artifacts') && ! is_dir($dir . '/artifacts')) {
        @rename($dir . '/repo/e2e-artifacts', $dir . '/artifacts');
    }
    shell_exec('rm -rf ' . escapeshellarg($dir . '/repo'));
    file_put_contents($dir . '/status', 'cancelled');
    if (! is_file($dir . '/finished')) {
        file_put_contents($dir . '/finished', (string) time());
    }

    return ['ok' => true, 'run' => $id, 'status' => 'cancelled'];
}

/** Latest e2e run of each deploy pipeline (runs started from the deploy history). */
function e2e_by_pipeline(): array
{
    $map = [];
    foreach (array_reverse(e2e_runs(E2E_KEEP_RUNS)) as $row) {
        if ($row['pipeline'] !== '') {
            $map[$row['pipeline']] = array_intersect_key($row, array_flip(['run', 'status', 'total', 'done', 'passed', 'failed']));
        }
    }

    return $map;
}

/** For each backend|frontend pair of the deploy history: do both branches carry the browser tests? */
function e2e_support_map(array $history): array
{
    $map = [];
    foreach ($history as $row) {
        $backend = (string) ($row['backend'] ?? '');
        $frontend = (string) ($row['frontend'] ?? '');
        $key = $backend . '|' . $frontend;
        if ($backend === '' || $frontend === '' || array_key_exists($key, $map)) {
            continue;
        }
        $map[$key] = e2e_ref_support('backend', $backend) === true && e2e_ref_support('frontend', $frontend) === true;
    }

    return $map;
}
