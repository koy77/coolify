<?php

namespace App\Livewire;

use App\Livewire\Concerns\CallsDeployBridge;
use Livewire\Component;

class DeployPanel extends Component
{
    use CallsDeployBridge;

    public array $apps = [];

    public array $current = [];

    public array $history = [];

    public array $urls = [];

    public array $branches = ['backend' => [], 'frontend' => [], 'parser' => []];

    public string $env = 'beta';

    public string $backend = 'master';

    public string $frontend = 'master';

    public string $parser = 'master';

    public string $error = '';

    public string $notice = '';

    public ?string $pipeline = null;

    public string $pipelineStatus = '';

    public string $pipelineLog = '';

    public ?string $testRun = null;

    public string $testStatus = '';

    public ?string $deployment = null;

    public string $deploymentStatus = '';

    public string $deploymentLog = '';

    public string $tag = '';

    /** Latest e2e run per deploy pipeline (run, status, counts), from the bridge. */
    public array $e2e = [];

    /** "backend|frontend" => whether both branches of a history row carry the browser tests. */
    public array $e2eSupport = [];

    public function mount(): void
    {
        // Fallback keeps the page usable if the host bridge is briefly unavailable.
        $this->apps = $this->fallbackApps();
        $this->loadApps();
        $this->loadOverview();
    }

    private function fallbackApps(): array
    {
        return [
            [
                'name' => 'beta',
                'uuid' => 'bnyhcjkqt6wssuzqbypk1cee',
                'api' => 'https://preprod.dentelo.fr',
                'front' => 'https://front-preprod.dentelo.fr',
                'domains' => ['api' => 'preprod.dentelo.fr', 'front' => 'front-preprod.dentelo.fr'],
                'refs' => ['backend' => 'beta', 'frontend' => 'preprod', 'parser' => 'master'],
            ],
            [
                'name' => 'beta1',
                'uuid' => 'snjn6mlxq0eyhf3odyiodzbz',
                'api' => 'http://116.202.179.95:8181',
                'front' => 'https://dev.dentelo.fr',
                'domains' => ['api' => '', 'front' => 'dev.dentelo.fr'],
                'refs' => ['backend' => 'master', 'frontend' => 'master', 'parser' => 'master'],
            ],
        ];
    }

    public function loadApps(): void
    {
        $res = $this->host('GET', '?api=apps', null, 5);
        if (($res['ok'] ?? false) && is_array($res['apps'] ?? null) && $res['apps'] !== []) {
            $this->apps = $res['apps'];
        }
        $names = array_column($this->apps, 'name');
        if ($names !== [] && ! in_array($this->env, $names, true)) {
            $this->env = $names[0];
        }
        $this->applyEnvRefs();
    }

    public function updatedEnv($value): void
    {
        $this->applyEnvRefs();
        $this->loadOverview();
    }

    private function applyEnvRefs(): void
    {
        foreach ($this->apps as $app) {
            if (($app['name'] ?? '') !== $this->env) {
                continue;
            }
            $refs = $app['refs'] ?? [];
            foreach (['backend', 'frontend', 'parser'] as $repo) {
                if (! empty($refs[$repo])) {
                    $this->{$repo} = (string) $refs[$repo];
                }
            }

            return;
        }
    }

    public function loadOverview(): void
    {
        $res = $this->host('GET', '?api=overview', null, 10);
        if (! ($res['ok'] ?? false)) {
            return;
        }
        $this->current = $res['current'] ?? [];
        $this->history = $res['history'] ?? [];
        $this->urls = $res['urls'] ?? [];
        $this->e2e = is_array($res['e2e'] ?? null) ? $res['e2e'] : [];
        $this->e2eSupport = is_array($res['e2e_support'] ?? null) ? $res['e2e_support'] : [];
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
        ], 30);
        if (! ($res['ok'] ?? false)) {
            $this->error = $res['error'] ?? 'Deploy start failed';

            return;
        }
        $this->pipeline = (string) ($res['pipeline'] ?? '');
        $this->testRun = (string) ($res['test_run'] ?? '');
        $this->tag = (string) ($res['tag'] ?? '');
        $this->pipelineStatus = 'testing';
        $this->testStatus = 'running';
        $this->pipelineLog = '';
        $this->deployment = null;
        $this->deploymentStatus = '';
        $this->deploymentLog = '';
        $this->notice = 'Тесты запущены (pipeline ' . $this->pipeline . ', tag ' . $this->tag . '). Деплой стартует после успешных тестов.';
        $this->loadOverview();
    }

    public function rollback(string $env): void
    {
        $this->resetMessages();
        $res = $this->host('POST', '?api=rollback', ['env' => $env], 40);
        if (! ($res['ok'] ?? false)) {
            $this->error = (string) ($res['error'] ?? 'Rollback failed');
            $this->loadOverview();

            return;
        }
        $from = (string) ($res['from_color'] ?? '');
        $to = (string) ($res['to_color'] ?? '');
        $tag = (string) ($res['tag'] ?? '');
        $this->notice = 'Откат ' . $env . ': ' . $from . ' → ' . $to . ($tag !== '' ? ' · tag ' . $tag : '');
        $this->loadOverview();
    }

    public function poll(): void
    {
        if ($this->pipeline) {
            $previous = $this->pipelineStatus;
            $res = $this->host('GET', '?api=deploy_status&id=' . urlencode($this->pipeline), null, 20);
            if ($res['ok'] ?? false) {
                $this->pipelineStatus = (string) ($res['status'] ?? 'unknown');
                $this->testStatus = (string) ($res['test_status'] ?? $this->testStatus);
                if (! empty($res['test_run'])) {
                    $this->testRun = (string) $res['test_run'];
                }
                if (! empty($res['deployment'])) {
                    $this->deployment = (string) $res['deployment'];
                }
                if (! empty($res['tag'])) {
                    $this->tag = (string) $res['tag'];
                }
                $this->pipelineLog = (string) ($res['log'] ?? '');
                if (! empty($res['error'])) {
                    $this->error = (string) $res['error'];
                }
                if ($this->pipelineStatus !== $previous && in_array($this->pipelineStatus, ['finished', 'failed', 'tests_failed', 'deploy_failed'], true)) {
                    $this->loadOverview();
                }
            }
        }
        if ($this->deployment) {
            $previous = $this->deploymentStatus;
            $res = $this->host('GET', '?api=deployment&id=' . urlencode($this->deployment), null, 20);
            if ($res['ok'] ?? false) {
                $this->deploymentStatus = (string) ($res['status'] ?? 'unknown');
                $this->deploymentLog = (string) ($res['log'] ?? '');
                if ($this->deploymentStatus !== $previous && in_array($this->deploymentStatus, ['finished', 'failed', 'cancelled'], true)) {
                    $this->loadOverview();
                }
            }
        }

        // Live history: cheap bridge call (one file read) while anything is still running, so the
        // badges in the table change without a page reload.
        $active = in_array($this->pipelineStatus, ['testing', 'queued', 'in_progress'], true)
            || in_array($this->deploymentStatus, ['queued', 'in_progress'], true)
            || $this->hasActiveHistory();
        if ($active) {
            $res = $this->host('GET', '?api=history', null, 5);
            if (($res['ok'] ?? false) && is_array($res['history'] ?? null)) {
                $this->history = $res['history'];
            }
            if (($res['ok'] ?? false) && is_array($res['e2e'] ?? null)) {
                $this->e2e = $res['e2e'];
            }
        }
    }

    private function hasActiveHistory(): bool
    {
        foreach ($this->history as $row) {
            if (in_array((string) ($row['status'] ?? ''), ['testing', 'queued', 'in_progress'], true)) {
                return true;
            }
        }
        foreach ($this->e2e as $run) {
            if ((string) ($run['status'] ?? '') === 'running') {
                return true;
            }
        }

        return false;
    }

    /**
     * Browser tests for the refs a deploy pipeline shipped. The bridge reads the refs of the
     * pipeline itself; the page only names the pipeline. Opens the e2e page on the new run.
     */
    public function runE2e(string $pipeline): void
    {
        $this->resetMessages();
        if (preg_match('/^p[a-f0-9]{8,24}$/', $pipeline) !== 1) {
            $this->error = 'Unknown pipeline';

            return;
        }
        $res = $this->host('POST', '?api=e2e_run', ['pipeline' => $pipeline, 'source' => 'deploy-history'], 30);
        if (! ($res['ok'] ?? false)) {
            $this->error = (string) ($res['error'] ?? 'E2E start failed');

            return;
        }
        $this->redirectRoute('deploy-panel.e2e', ['run' => (string) ($res['run'] ?? '')], navigate: true);
    }

    private function resetMessages(): void
    {
        $this->error = '';
        $this->notice = '';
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
