<?php

namespace App\Livewire;

use App\Livewire\Concerns\CallsDeployBridge;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Browser tests (Playwright, dentelo-web/e2e) on a throwaway stack, started and followed through the
 * deploy panel host bridge: the refs to test, one run at a time, live progress and the last runs.
 */
class E2ePanel extends Component
{
    use CallsDeployBridge;

    public array $branches = ['backend' => [], 'frontend' => []];

    public string $backend = 'beta1';

    public string $frontend = 'beta1';

    /** Does each selected branch carry the browser tests: true, false or null (unknown). */
    public array $support = ['backend' => null, 'frontend' => null];

    public array $runs = [];

    /** The run shown in the run card, kept in the address as ?run=<id>. */
    #[Url(as: 'run', history: true)]
    public string $run = '';

    public array $details = [];

    public string $error = '';

    public string $notice = '';

    public function mount(): void
    {
        $this->loadRuns();
        if (! $this->validRun($this->run)) {
            $this->run = (string) ($this->runs[0]['run'] ?? '');
        }
        $this->loadDetails();
        $this->checkSupport();
    }

    public function loadBranches(): void
    {
        $res = $this->host('GET', '?api=branches');
        if (! ($res['ok'] ?? false) || ! is_array($res['branches'] ?? null)) {
            $this->error = (string) ($res['error'] ?? 'Cannot load branches');

            return;
        }
        foreach (['backend', 'frontend'] as $repo) {
            $list = array_values(array_filter((array) ($res['branches'][$repo] ?? []), 'is_string'));
            $this->branches[$repo] = $list;
            if ($list !== [] && ! in_array($this->{$repo}, $list, true)) {
                $this->{$repo} = in_array('beta1', $list, true) ? 'beta1' : $list[0];
            }
        }
        $this->checkSupport();
    }

    public function updatedBackend(): void
    {
        $this->checkSupport();
    }

    public function updatedFrontend(): void
    {
        $this->checkSupport();
    }

    public function checkSupport(): void
    {
        $res = $this->host('GET', '?api=e2e_support&backend=' . rawurlencode($this->backend) . '&frontend=' . rawurlencode($this->frontend), null, 10);
        if ($res['ok'] ?? false) {
            $this->support = ['backend' => $res['backend'] ?? null, 'frontend' => $res['frontend'] ?? null];
        }
    }

    public function start(): void
    {
        $this->resetMessages();
        $res = $this->host('POST', '?api=e2e_run', [
            'backend' => $this->backend,
            'frontend' => $this->frontend,
            'source' => 'manual',
        ], 30);
        if (! ($res['ok'] ?? false)) {
            $this->error = (string) ($res['error'] ?? 'E2E start failed');
            $busy = (string) ($res['run'] ?? '');
            if ($this->validRun($busy)) {
                $this->run = $busy;
                $this->loadDetails();
            }

            return;
        }
        $this->run = (string) ($res['run'] ?? '');
        $this->notice = 'Запущено: ' . $this->backend . ' / ' . $this->frontend . '. Сборка образов и тесты идут 15–20 минут, страницу можно закрыть.';
        $this->loadRuns();
        $this->loadDetails();
    }

    public function cancel(): void
    {
        $this->resetMessages();
        if (! $this->validRun($this->run)) {
            return;
        }
        $res = $this->host('POST', '?api=e2e_cancel', ['id' => $this->run], 90);
        if ($res['ok'] ?? false) {
            $this->notice = 'Прогон ' . $this->run . ' остановлен, его стек удалён.';
        } else {
            $this->error = (string) ($res['error'] ?? 'Cancel failed');
        }
        $this->loadRuns();
        $this->loadDetails();
    }

    public function selectRun(string $id): void
    {
        if (! $this->validRun($id)) {
            return;
        }
        $this->resetMessages();
        $this->run = $id;
        $this->loadDetails();
    }

    /** Called every few seconds from the page script while a run is going on. */
    public function poll(): void
    {
        $running = ($this->details['status'] ?? '') === 'running';
        if ($running) {
            $this->loadDetails();
        }
        if ($running || $this->hasRunningRow()) {
            $this->loadRuns();
        }
    }

    public function loadRuns(): void
    {
        $res = $this->host('GET', '?api=e2e_runs', null, 10);
        if (($res['ok'] ?? false) && is_array($res['runs'] ?? null)) {
            $this->runs = $res['runs'];
        }
    }

    public function loadDetails(): void
    {
        if (! $this->validRun($this->run)) {
            $this->details = [];

            return;
        }
        $res = $this->host('GET', '?api=e2e_status&id=' . rawurlencode($this->run), null, 20);
        if ($res['ok'] ?? false) {
            unset($res['ok']);
            $this->details = $res;
        } elseif (str_starts_with((string) ($res['error'] ?? ''), 'Unknown')) {
            $this->details = [];
        }
    }

    private function hasRunningRow(): bool
    {
        foreach ($this->runs as $row) {
            if (($row['status'] ?? '') === 'running') {
                return true;
            }
        }

        return false;
    }

    private function validRun(string $id): bool
    {
        return preg_match('/^[a-f0-9]{8,24}$/', $id) === 1;
    }

    private function resetMessages(): void
    {
        $this->error = '';
        $this->notice = '';
    }

    public function render()
    {
        return view('livewire.e2e-panel', [
            'activeRun' => collect($this->runs)->firstWhere('status', 'running'),
        ]);
    }
}
