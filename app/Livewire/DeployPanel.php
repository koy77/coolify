<?php

namespace App\Livewire;

use Livewire\Component;

class DeployPanel extends Component
{
    public array $apps = [];

    public array $branches = ['backend' => [], 'frontend' => [], 'parser' => []];

    public string $env = 'beta';

    public string $backend = 'master';

    public string $frontend = 'master';

    public string $parser = 'master';

    public string $error = '';

    public string $notice = '';

    public ?string $deployment = null;

    public string $deploymentStatus = '';

    public string $deploymentLog = '';

    public ?string $testRun = null;

    public string $testStatus = '';

    public string $testLog = '';

    public function mount(): void
    {
        // The environment map is stable; keep it in code so the page never waits on the bridge.
        $this->apps = [
            [
                'name' => 'beta',
                'uuid' => 'bnyhcjkqt6wssuzqbypk1cee',
                'api' => 'http://116.202.179.95:8281',
                'front' => 'http://116.202.179.95:8282',
            ],
            [
                'name' => 'beta1',
                'uuid' => 'snjn6mlxq0eyhf3odyiodzbz',
                'api' => 'http://116.202.179.95:8181',
                'front' => 'http://116.202.179.95:8182',
            ],
        ];
    }

    public function loadApps(): void
    {
        $res = $this->host('GET', '?api=apps', null, 5);
        if (! ($res['ok'] ?? false)) {
            $this->error = $res['error'] ?? 'Cannot load environments';

            return;
        }
        $this->apps = $res['apps'] ?? [];
        $names = array_column($this->apps, 'name');
        if ($names !== [] && ! in_array($this->env, $names, true)) {
            $this->env = $names[0];
        }
    }

    public function loadBranches(): void
    {
        $res = $this->host('GET', '?api=branches');
        if (! ($res['ok'] ?? false) || ! is_array($res['branches'] ?? null)) {
            $this->error = $res['error'] ?? 'Cannot load branches';

            return;
        }
        $this->branches = $res['branches'];
        foreach (['backend', 'frontend', 'parser'] as $repo) {
            $list = $this->branches[$repo] ?? [];
            if (! in_array($this->{$repo}, $list, true)) {
                $this->{$repo} = in_array('master', $list, true) ? 'master' : ($list[0] ?? 'master');
            }
        }
    }

    public function deploy(): void
    {
        $this->resetMessages();
        $res = $this->host('POST', '?api=deploy', [
            'env' => $this->env,
            'backend' => $this->backend,
            'frontend' => $this->frontend,
            'parser' => $this->parser,
        ], 60);
        if (! ($res['ok'] ?? false)) {
            $this->error = $res['error'] ?? 'Deploy failed';

            return;
        }
        $this->deployment = (string) $res['deployment'];
        $this->deploymentStatus = 'queued';
        $this->deploymentLog = '';
        $this->notice = 'Deployment queued: ' . $res['deployment'] . ' · tag ' . $res['tag'];
    }

    public function runTests(): void
    {
        $this->resetMessages();
        $res = $this->host('POST', '?api=test', [
            'backend' => $this->backend,
            'frontend' => $this->frontend,
            'parser' => $this->parser,
        ], 30);
        if (! ($res['ok'] ?? false)) {
            $this->error = $res['error'] ?? 'Test start failed';

            return;
        }
        $this->testRun = (string) $res['run'];
        $this->testStatus = 'running';
        $this->testLog = '';
        $this->notice = 'Tests started: ' . $res['run'];
    }

    public function poll(): void
    {
        if ($this->deployment) {
            $res = $this->host('GET', '?api=deployment&id=' . urlencode($this->deployment), null, 20);
            if ($res['ok'] ?? false) {
                $this->deploymentStatus = (string) ($res['status'] ?? 'unknown');
                $this->deploymentLog = (string) ($res['log'] ?? '');
            }
        }
        if ($this->testRun) {
            $res = $this->host('GET', '?api=test_status&id=' . urlencode($this->testRun), null, 20);
            if ($res['ok'] ?? false) {
                $this->testStatus = (string) ($res['status'] ?? 'unknown');
                $this->testLog = (string) ($res['log'] ?? '');
            }
        }
    }

    private function resetMessages(): void
    {
        $this->error = '';
        $this->notice = '';
    }

    private function host(string $method, string $path, ?array $body = null, int $timeout = 15): array
    {
        $pass = trim((string) @file_get_contents(storage_path('app/deploy-panel-password')));
        if ($pass === '') {
            return ['ok' => false, 'error' => 'Deploy panel bridge is not configured (password file missing)'];
        }
        $ch = curl_init('http://172.17.0.1:8092/' . $path);
        $headers = ['Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'vlad:' . $pass,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $data = json_decode((string) $raw, true);
        if (! is_array($data)) {
            return ['ok' => false, 'error' => 'Bridge HTTP ' . $code . ($err !== '' ? ': ' . $err : '')];
        }

        return $data;
    }

    public function render()
    {
        $selected = null;
        foreach ($this->apps as $app) {
            if (($app['name'] ?? '') === $this->env) {
                $selected = $app;
                break;
            }
        }

        return view('livewire.deploy-panel', ['selected' => $selected]);
    }
}
