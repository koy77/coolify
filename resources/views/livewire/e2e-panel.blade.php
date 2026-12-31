<div class="dp dp-e2e" wire:init="loadBranches">
    <x-slot:title>E2E tests | Coolify</x-slot>

    @assets
        <link rel="stylesheet" href="{{ asset('vendor/tom-select/tom-select.min.css') }}">
        <script src="{{ asset('vendor/tom-select/tom-select.min.js') }}"></script>
    @endassets

    @include('livewire.partials.deploy-panel-styles')
    <style>
        .dp-e2e .dp-run-form { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; gap: 12px; align-items: end; }
        .dp-e2e .dp-run-form .dp-btn-primary { min-height: 37px; white-space: nowrap; }
        .dp-e2e .dp-support-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; gap: 12px; margin-top: 6px; font-size: 11.5px; }
        .dp-e2e .dp-support.ok { color: var(--dp-ok); }
        .dp-e2e .dp-support.no { color: var(--dp-err); font-weight: 600; }
        .dp-e2e .dp-support.unknown { color: var(--dp-faint); }
        .dp-e2e .dp-hint { margin-top: 12px; font-size: 12px; color: var(--dp-muted); }
        .dp-e2e .dp-hint code { font-size: 11.5px; background: var(--dp-surface-2); border: 1px solid var(--dp-line-soft); border-radius: 6px; padding: 0 5px; }
        .dp-e2e .dp-busy { margin-top: 12px; font-size: 12.5px; color: var(--dp-warn); }
        .dp-e2e .dp-counts { display: flex; gap: 14px; flex-wrap: wrap; align-items: baseline; margin-top: 12px; font-size: 13px; font-weight: 600; }
        .dp-e2e .dp-counts .big { font-size: 20px; letter-spacing: -.3px; color: var(--dp-text); }
        .dp-e2e .dp-counts .ok { color: var(--dp-ok); }
        .dp-e2e .dp-counts .fail { color: var(--dp-err); }
        .dp-e2e .dp-counts .skip { color: var(--dp-warn); }
        .dp-e2e .dp-counts .muted { color: var(--dp-muted); font-weight: 500; font-size: 12px; }
        .dp-e2e .dp-progress { height: 8px; border-radius: 999px; background: var(--dp-line-soft); overflow: hidden; margin-top: 10px; }
        .dp-e2e .dp-progress > span { display: block; height: 100%; background: var(--dp-ok); transition: width .5s ease; }
        .dp-e2e .dp-progress.has-failed > span { background: var(--dp-err); }
        .dp-e2e .dp-progress.is-building > span { width: 100% !important; background: repeating-linear-gradient(45deg, #efdcb8 0 10px, #fbf2df 10px 20px); }
        .dp-e2e .dp-subtitle { margin: 16px 0 0; font-size: 11.5px; text-transform: uppercase; letter-spacing: .7px; color: var(--dp-faint); font-weight: 700; }
        .dp-e2e .dp-fail-list { margin: 8px 0 0; padding: 0; list-style: none; display: grid; gap: 8px; }
        .dp-e2e .dp-fail-list li { padding: 9px 12px; border: 1px solid #f4cdd0; background: var(--dp-err-soft); border-radius: 10px; font-size: 12.5px; color: var(--dp-text); word-break: break-word; }
        .dp-e2e .dp-fail-list .err { display: block; margin-top: 4px; font: 11.5px/1.5 ui-monospace, monospace; color: var(--dp-err); }
        .dp-e2e .dp-attach { margin-top: 8px; display: grid; gap: 6px; font-size: 12px; }
        .dp-e2e .dp-attach .dir { font-family: ui-monospace, monospace; color: var(--dp-muted); word-break: break-all; }
        .dp-e2e .dp-attach .files { display: inline-flex; gap: 10px; flex-wrap: wrap; margin-left: 8px; }
        .dp-e2e .dp-table tr.is-selected td { background: var(--dp-accent-wash); }
        .dp-e2e .dp-table .sha { display: block; color: var(--dp-faint); font-size: 11px; }
        .dp-e2e .dp-btn-stop { color: var(--dp-err); border-color: #f4cdd0; background: var(--dp-err-soft); }
        .dp-e2e .dp-btn-stop:hover:not(:disabled) { border-color: var(--dp-err); }
        @media (max-width: 900px) { .dp-e2e .dp-run-form, .dp-e2e .dp-support-row { grid-template-columns: 1fr; } .dp-e2e .dp-table-wrap { overflow-x: auto; } }
    </style>

    @php
        $fmtDuration = function (int $seconds): string {
            $seconds = max(0, $seconds);

            return $seconds >= 3600
                ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60)
                : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
        };
        $fmtResult = function (array $row): string {
            if (! empty($row['summary'])) {
                $parts = [(int) ($row['passed'] ?? 0) . ' passed'];
                foreach (['failed' => 'failed', 'flaky' => 'flaky', 'skipped' => 'skipped', 'did_not_run' => 'did not run'] as $key => $label) {
                    if ((int) ($row[$key] ?? 0) > 0) {
                        $parts[] = (int) $row[$key] . ' ' . $label;
                    }
                }

                if ((int) ($row['expected_failures'] ?? 0) > 0) {
                    $parts[0] .= ' (' . (int) $row['expected_failures'] . ' test.fail)';
                }

                return implode(', ', $parts);
            }
            if ((int) ($row['total'] ?? 0) > 0) {
                return (int) ($row['done'] ?? 0) . '/' . (int) $row['total'] . ((int) ($row['failed'] ?? 0) > 0 ? ' · ✘ ' . (int) $row['failed'] : '');
            }

            return '—';
        };
        $supportHint = function ($value): array {
            return match ($value) {
                true => ['ok', '✓ e2e есть'],
                false => ['no', '✗ в ветке нет e2e'],
                default => ['unknown', 'не проверено'],
            };
        };
        $sourceLabels = ['manual' => 'вручную', 'deploy-history' => 'Deploy history'];
        $d = $details;
        $status = (string) ($d['status'] ?? '');
        $isRunning = $status === 'running';
        $total = (int) ($d['total'] ?? 0);
        $done = (int) ($d['done'] ?? 0);
        $failed = (int) ($d['failed'] ?? 0);
        $pct = $total > 0 ? min(100, (int) round($done * 100 / $total)) : 0;
        $file = fn (string $path): string => route('deploy-panel.e2e-file', ['run' => (string) ($d['run'] ?? ''), 'path' => $path]);
        [$backendClass, $backendHint] = $supportHint($support['backend'] ?? null);
        [$frontendClass, $frontendHint] = $supportHint($support['frontend'] ?? null);
        $refsBlocked = ($support['backend'] ?? null) === false || ($support['frontend'] ?? null) === false;
    @endphp

    <div class="dp-head">
        <div>
            <h1>E2E tests</h1>
            <p>Playwright · dentelo-web/e2e · свежие образы выбранных веток и своя база на каждый прогон</p>
        </div>
        <button type="button" class="dp-btn" wire:click="loadBranches" wire:loading.attr="disabled" wire:target="loadBranches">
            <span wire:loading.remove wire:target="loadBranches">Обновить ветки</span>
            <span wire:loading wire:target="loadBranches">Обновляю…</span>
        </button>
    </div>

    <div class="dp-card">
        <div class="dp-run-form">
            <div class="dp-field" wire:ignore>
                <label for="e2e-backend">Backend (Dentelo)</label>
                <select id="e2e-backend" class="dp-input" data-branch="backend"></select>
            </div>
            <div class="dp-field" wire:ignore>
                <label for="e2e-frontend">Frontend (dentelo-web)</label>
                <select id="e2e-frontend" class="dp-input" data-branch="frontend"></select>
            </div>
            <div class="dp-field">
                <button type="button" class="dp-btn dp-btn-primary" wire:click="start" wire:loading.attr="disabled" wire:target="start" @disabled($activeRun !== null || $refsBlocked)>
                    <span wire:loading.remove wire:target="start">▶ Run e2e</span>
                    <span wire:loading wire:target="start">Запуск…</span>
                </button>
            </div>
        </div>
        <div class="dp-support-row">
            <span class="dp-support {{ $backendClass }}">Dentelo&#64;{{ $backend }}: {{ $backendHint }}</span>
            <span class="dp-support {{ $frontendClass }}">dentelo-web&#64;{{ $frontend }}: {{ $frontendHint }}</span>
            <span></span>
        </div>

        @if ($activeRun !== null)
            <div class="dp-busy">
                Идёт прогон {{ $activeRun['backend'] ?? '' }} / {{ $activeRun['frontend'] ?? '' }}: одновременно идёт только один, у стека общие имена и порты.
                @if (($activeRun['run'] ?? '') !== ($d['run'] ?? ''))
                    <button type="button" class="dp-btn dp-btn-sm" wire:click="selectRun('{{ $activeRun['run'] }}')">показать</button>
                @endif
            </div>
        @endif

        <div class="dp-hint">
            Как <code>make e2e</code>: dentelo-infra master, образы app/web/front из выбранных веток, своя MariaDB, Redis и Mailpit.
            Базы окружений и почта не затрагиваются. Тесты деплоя идут параллельно и не ждут e2e.
        </div>

        @if ($error)
            <div class="dp-alert dp-alert-err">{{ $error }}</div>
        @endif
        @if ($notice)
            <div class="dp-alert dp-alert-ok">{{ $notice }}</div>
        @endif
    </div>

    <div class="dp-card dp-section">
        <div class="dp-card-head">
            <h2>Прогон {{ $d['run'] ?? '' }}</h2>
            <span class="dp-badge {{ $status }}">{{ $status ?: '—' }}</span>
        </div>

        @if ($d)
            <div class="dp-meta">
                backend <b>{{ $d['backend'] ?? '' }}</b>@if (!empty($d['backend_sha']))&#64;<span>{{ $d['backend_sha'] }}</span>@endif
                · frontend <b>{{ $d['frontend'] ?? '' }}</b>@if (!empty($d['frontend_sha']))&#64;<span>{{ $d['frontend_sha'] }}</span>@endif
                @if (!empty($d['infra_sha'])) · infra master&#64;{{ $d['infra_sha'] }} @endif
                · старт {{ !empty($d['ts']) ? date('Y-m-d H:i', (int) $d['ts']) : '—' }}
                · {{ $isRunning ? 'идёт' : 'длилось' }} {{ $fmtDuration((int) ($d['duration'] ?? 0)) }}
                · {{ $sourceLabels[$d['source'] ?? 'manual'] ?? ($d['source'] ?? '') }}
            </div>

            <div class="dp-counts">
                @if ($total > 0)
                    <span class="big">{{ $done }}/{{ $total }}</span>
                @endif
                <span class="ok">✓ {{ (int) ($d['passed'] ?? 0) }}</span>
                @if ((int) ($d['expected_failures'] ?? 0) > 0)
                    <span class="muted" title="Тест помечен test.fail(): известный баг, падение ожидается и считается пройденным">в т.ч. {{ (int) $d['expected_failures'] }} test.fail</span>
                @endif
                <span class="fail">✘ {{ $failed }}</span>
                @if ((int) ($d['skipped'] ?? 0) > 0)
                    <span class="skip">– {{ (int) $d['skipped'] }} skipped</span>
                @endif
                @if ((int) ($d['did_not_run'] ?? 0) > 0)
                    <span class="skip">{{ (int) $d['did_not_run'] }} did not run</span>
                @endif
                @if (!empty($d['tests_duration']))
                    <span class="muted">тесты {{ $d['tests_duration'] }}</span>
                @endif
                @if ($isRunning && !empty($d['phase']))
                    <span class="muted">этап: {{ $d['phase'] }}</span>
                @endif
            </div>
            <div class="dp-progress {{ $failed > 0 ? 'has-failed' : '' }} {{ $isRunning && $total === 0 ? 'is-building' : '' }}">
                <span style="width: {{ $pct }}%"></span>
            </div>
            @if ($isRunning && !empty($d['last_test']))
                <div class="dp-meta">последний: {{ $d['last_test'] }}</div>
            @endif

            <div class="dp-links">
                <a href="{{ route('deploy-panel.e2e-log', $d['run']) }}" target="_blank" rel="noopener">полный лог ↗</a>
                @if (!empty($d['report']))
                    <a href="{{ $file('report/index.html') }}" target="_blank" rel="noopener">отчёт Playwright ↗</a>
                @endif
                @if (!empty($d['has_playwright_log']))
                    <a href="{{ $file('playwright.log') }}" target="_blank" rel="noopener">playwright.log ↗</a>
                @endif
                @if (!empty($d['has_compose_log']))
                    <a href="{{ $file('compose.log.gz') }}">compose.log.gz ↓</a>
                @endif
                @if (!empty($d['pipeline']))
                    <a href="{{ route('deploy-panel') }}" wire:navigate>деплой {{ $d['pipeline'] }}</a>
                @endif
            </div>

            @if ($isRunning)
                <div class="dp-actions">
                    <button type="button" class="dp-btn dp-btn-stop" wire:click="cancel" wire:confirm="Остановить прогон и удалить его стек?" wire:loading.attr="disabled" wire:target="cancel">
                        <span wire:loading.remove wire:target="cancel">■ Остановить</span>
                        <span wire:loading wire:target="cancel">Останавливаю…</span>
                    </button>
                </div>
            @endif

            @if (!empty($d['failures']))
                <h3 class="dp-subtitle">Упавшие тесты</h3>
                <ul class="dp-fail-list">
                    @foreach ($d['failures'] as $failure)
                        <li wire:key="fail-{{ $loop->index }}">
                            {{ $failure['title'] ?? '' }}
                            @if (!empty($failure['error']))
                                <span class="err">{{ $failure['error'] }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            @if (!empty($d['attachments']))
                <h3 class="dp-subtitle">Скриншоты, видео, trace</h3>
                <div class="dp-attach">
                    @foreach ($d['attachments'] as $group)
                        <div wire:key="att-{{ $loop->index }}">
                            <span class="dir">{{ $group['dir'] }}</span>
                            <span class="files">
                                @foreach ($group['files'] as $attachment)
                                    <a class="dp-link" href="{{ $file($attachment['path']) }}" target="_blank" rel="noopener">{{ $attachment['name'] }} ({{ max(1, (int) round(($attachment['size'] ?? 0) / 1024)) }} KB)</a>
                                @endforeach
                            </span>
                        </div>
                    @endforeach
                </div>
                <div class="dp-meta">trace.zip открывается в trace.playwright.dev (файл не покидает браузер).</div>
            @endif
        @else
            <div class="dp-meta">Прогонов ещё не было: выбери ветки и нажми ▶ Run e2e.</div>
        @endif

        <pre class="dp-log" id="e2e-log" wire:ignore>{{ ($d['log'] ?? '') ?: '—' }}</pre>
    </div>

    <div class="dp-card dp-section">
        <div class="dp-card-head" style="margin-bottom:10px">
            <h2>История прогонов</h2>
            <span class="dp-meta" style="margin:0">последние {{ count($runs) }} · хранятся 20</span>
        </div>
        <div class="dp-table-wrap">
            <table class="dp-table">
                <thead>
                    <tr><th>Когда</th><th>Backend</th><th>Frontend</th><th>Откуда</th><th>Время</th><th>Итог</th><th>Статус</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($runs as $row)
                        <tr class="{{ ($row['run'] ?? '') === $run ? 'is-selected' : '' }}" wire:key="e2e-row-{{ $row['run'] }}">
                            <td>{{ !empty($row['ts']) ? date('Y-m-d H:i', (int) $row['ts']) : '' }}</td>
                            <td class="mono">{{ $row['backend'] ?? '' }}@if (!empty($row['backend_sha']))<span class="sha">{{ $row['backend_sha'] }}</span>@endif</td>
                            <td class="mono">{{ $row['frontend'] ?? '' }}@if (!empty($row['frontend_sha']))<span class="sha">{{ $row['frontend_sha'] }}</span>@endif</td>
                            <td>{{ $sourceLabels[$row['source'] ?? 'manual'] ?? ($row['source'] ?? '') }}</td>
                            <td class="mono">{{ $fmtDuration((int) ($row['duration'] ?? 0)) }}</td>
                            <td>{{ $fmtResult($row) }}</td>
                            <td><span class="dp-badge {{ $row['status'] ?? '' }}">{{ $row['status'] ?? '' }}</span></td>
                            <td>
                                <button type="button" class="dp-btn dp-btn-sm" wire:click="selectRun('{{ $row['run'] }}')">открыть</button>
                                @if (!empty($row['report']))
                                    <a class="dp-link dp-log-link" href="{{ route('deploy-panel.e2e-file', ['run' => $row['run'], 'path' => 'report/index.html']) }}" target="_blank" rel="noopener">отчёт ↗</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" style="color:var(--dp-faint)">Пока пусто.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @script
    <script>
        (() => {
            const fields = ['backend', 'frontend'];
            const controls = {};
            const signatures = {};

            const optionsFor = (field) => {
                const branches = $wire.get('branches') || {};
                return Array.isArray(branches[field]) ? branches[field] : [];
            };
            const controlBusy = (control) => control && (control.isOpen || control.wrapper.classList.contains('focus'));
            const isSearching = () => fields.some((field) => controlBusy(controls[field]));

            const nativeFill = (select, list, value) => {
                const signature = list.join('\n');
                if (select.dataset.signature !== signature) {
                    select.dataset.signature = signature;
                    select.innerHTML = '';
                    list.forEach((branch) => {
                        const option = document.createElement('option');
                        option.value = branch;
                        option.textContent = branch;
                        select.appendChild(option);
                    });
                }
                if (value && list.includes(value)) select.value = value;
            };

            const syncField = (field) => {
                const select = document.getElementById('e2e-' + field);
                if (!select) return;
                const list = optionsFor(field);
                const wanted = $wire.get(field);
                const control = controls[field];
                if (!control) {
                    nativeFill(select, list, wanted);
                    return;
                }
                // Never rewrite the field under the cursor: a poll must not replace what is typed.
                if (controlBusy(control)) return;
                const signature = list.join('\n');
                if (signatures[field] !== signature) {
                    const keep = control.getValue();
                    control.clearOptions();
                    list.forEach((branch) => control.addOption({ value: branch, text: branch }));
                    control.refreshOptions(false);
                    signatures[field] = signature;
                    const next = list.includes(wanted) ? wanted : (list.includes(keep) ? keep : list[0]);
                    if (next) control.setValue(next, true);
                } else if (wanted && control.getValue() !== wanted) {
                    control.setValue(wanted, true);
                }
            };
            const sync = () => fields.forEach(syncField);

            const init = () => {
                if (typeof window.TomSelect !== 'function') return;
                fields.forEach((field) => {
                    const select = document.getElementById('e2e-' + field);
                    if (!select || select.tomselect) return;
                    controls[field] = new window.TomSelect(select, {
                        create: false,
                        maxOptions: null,
                        openOnFocus: true,
                        selectOnTab: false,
                        placeholder: 'Найти ветку…',
                        onChange: (value) => { if (value) $wire.set(field, value); },
                    });
                });
            };

            // The log <pre> is wire:ignore: written here after each round trip, scroll kept unless the
            // reader is at the bottom.
            if (window.__e2eLogStick === undefined) window.__e2eLogStick = true;
            const nearBottom = (log) => log.scrollHeight - log.scrollTop - log.clientHeight < 40;
            if (!window.__e2eLogBound) {
                window.__e2eLogBound = true;
                document.addEventListener('scroll', (event) => {
                    const log = event.target;
                    if (log && log.id === 'e2e-log') window.__e2eLogStick = nearBottom(log);
                }, true);
            }
            const syncLog = () => {
                const log = document.getElementById('e2e-log');
                if (!log) return;
                const details = $wire.get('details') || {};
                const text = String(details.log || '—');
                if (log.textContent !== text) {
                    const previousTop = log.scrollTop;
                    log.textContent = text;
                    log.scrollTop = window.__e2eLogStick ? log.scrollHeight : previousTop;
                } else if (window.__e2eLogStick) {
                    log.scrollTop = log.scrollHeight;
                }
            };

            init();
            sync();
            syncLog();
            Livewire.hook('commit', ({ succeed }) => succeed(() => setTimeout(() => { sync(); syncLog(); }, 0)));

            // Poll from here, not with wire:poll (a re-render under a focused branch select swallows the
            // typed query). Every 4 s while a run is going on, every 20 s otherwise.
            const isActive = () => {
                const details = $wire.get('details') || {};
                const runs = $wire.get('runs') || [];
                return details.status === 'running' || runs.some((row) => row && row.status === 'running');
            };
            let polling = false;
            let idleTicks = 0;
            const tick = async () => {
                if (polling || isSearching() || document.hidden) return;
                if (!isActive() && ++idleTicks < 5) return;
                idleTicks = 0;
                polling = true;
                try { await $wire.poll(); } catch (error) { /* page may be gone */ } finally { polling = false; }
                syncLog();
            };
            if (window.__e2ePollTimer) clearInterval(window.__e2ePollTimer);
            window.__e2ePollTimer = setInterval(tick, 4000);
            document.addEventListener('livewire:navigating', () => {
                clearInterval(window.__e2ePollTimer);
                window.__e2ePollTimer = null;
            }, { once: true });
        })();
    </script>
    @endscript
</div>
