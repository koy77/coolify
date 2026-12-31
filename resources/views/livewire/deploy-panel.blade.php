<div class="dp" wire:init="loadBranches">
    <x-slot:title>Deploy | Coolify</x-slot>

    @assets
        <link rel="stylesheet" href="{{ asset('vendor/tom-select/tom-select.min.css') }}">
        <script src="{{ asset('vendor/tom-select/tom-select.min.js') }}"></script>
    @endassets

    @include('livewire.partials.deploy-panel-styles')

    <div class="dp-head">
        <div>
            <h1>Deploy stack</h1>
            <p>Dentelo · docker-compose.coolify.yml</p>
        </div>
        <button type="button" class="dp-btn" wire:click="loadBranches" wire:loading.attr="disabled" wire:target="loadBranches">
            <span wire:loading.remove wire:target="loadBranches">Обновить ветки</span>
            <span wire:loading wire:target="loadBranches">Обновляю…</span>
        </button>
    </div>

    <div class="dp-grid2 cards">
        @foreach ($current as $envName => $state)
            @php
                $cur = $state['current'] ?? null;
                $last = $state['last'] ?? null;
                $shown = $cur ?? $last;
                $envRefs = $state['env_refs'] ?? [];
                $badge = $shown['status'] ?? '';
                $isProblem = in_array($badge, ['failed', 'cancelled', 'tests_failed', 'deploy_failed'], true);
                $refsLine = $shown
                    ? ['backend' => ($shown['backend'] ?? '') ?: '—', 'frontend' => ($shown['frontend'] ?? '') ?: '—', 'parser' => ($shown['parser'] ?? '') ?: '—']
                    : (empty($envRefs) ? null : ['backend' => ($envRefs['BACKEND_REF'] ?? '') ?: '—', 'frontend' => ($envRefs['FRONTEND_REF'] ?? '') ?: '—', 'parser' => ($envRefs['PARSER_REF'] ?? '') ?: '—']);
                $envUrls = $urls[$envName] ?? [];
                $activeColor = (string) ($envUrls['active_color'] ?? '');
                $envColors = is_array($envUrls['colors'] ?? null) ? $envUrls['colors'] : [];
                $rollbackColor = '';
                foreach ($envColors as $colorName) {
                    if ((string) $colorName !== $activeColor) {
                        $rollbackColor = (string) $colorName;
                        break;
                    }
                }
            @endphp
            <div class="dp-card {{ $isProblem ? 'dp-accent-card' : '' }} {{ strcasecmp($envName, 'production') === 0 ? 'dp-prod-card' : '' }}" wire:key="card-{{ $envName }}">
                <div class="dp-card-head">
                    <h2>{{ $envName }}</h2>
                    <span class="dp-refs">
                        @if ($refsLine)
                            backend <b>{{ $refsLine['backend'] }}</b> · frontend <b>{{ $refsLine['frontend'] }}</b> · parser <b>{{ $refsLine['parser'] }}</b>
                        @else
                            панель ещё не деплоила это окружение
                        @endif
                    </span>
                    <span class="dp-badge {{ $badge }}">{{ $badge ?: '—' }}</span>
                </div>
                <div class="dp-meta dp-card-line2">
                    @if ($activeColor !== '' || ($shown && !empty($shown['tag'])))
                        <span class="dp-card-meta">
                            @if ($activeColor !== '')
                                <span class="dp-active">active: <b>{{ $activeColor }}</b></span>
                            @endif
                            @if ($shown && !empty($shown['tag']))
                                <span>tag: {{ $shown['tag'] }}{{ !empty($shown['ts']) ? ' · ' . date('Y-m-d H:i', $shown['ts']) : '' }}</span>
                            @endif
                        </span>
                    @endif
                    @if (!empty($envUrls))
                        @php
                            $envUrl = (string) ($envUrls['project_uuid'] ?? '');
                            $envUuid = (string) ($envUrls['environment_uuid'] ?? '');
                            $colorApps = is_array($envUrls['color_apps'] ?? null) ? $envUrls['color_apps'] : [];
                            $colorLabels = ['blue' => 'env1', 'green' => 'env2'];
                        @endphp
                        <span class="dp-card-actions">
                            <span class="dp-links-inline">
                                <a class="dp-link" href="{{ $envUrls['api'] }}/login" target="_blank" rel="noopener">API ↗</a>
                                <a class="dp-link" href="{{ $envUrls['front'] }}" target="_blank" rel="noopener">Front ↗</a>
                                @if ($envUrl !== '' && $envUuid !== '')
                                    @forelse ($colorApps as $colorName => $colorUuid)
                                        @if ($colorUuid !== '')
                                            <a class="dp-link dp-link-env" href="/project/{{ $envUrl }}/environment/{{ $envUuid }}/application/{{ $colorUuid }}/environment-variables" target="_blank" rel="noopener">{{ $colorLabels[$colorName] ?? $colorName }} ↗</a>
                                        @endif
                                    @empty
                                        @if (!empty($envUrls['app_uuid']))
                                            <a class="dp-link dp-link-env" href="/project/{{ $envUrl }}/environment/{{ $envUuid }}/application/{{ $envUrls['app_uuid'] }}/environment-variables" target="_blank" rel="noopener">env ↗</a>
                                        @endif
                                    @endforelse
                                @endif
                            </span>
                            @if ($activeColor !== '' && $rollbackColor !== '')
                                <button type="button" class="dp-btn dp-btn-sm dp-btn-rollback" wire:click="rollback('{{ $envName }}')" wire:loading.attr="disabled" wire:target="rollback" title="Вернуть трафик {{ $envName }} на предыдущий цвет {{ $rollbackColor }}">
                                    <span wire:loading.remove wire:target="rollback">↩ rollback → {{ $rollbackColor }}</span>
                                    <span wire:loading wire:target="rollback">откат…</span>
                                </button>
                            @endif
                        </span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <div class="dp-card dp-section {{ strcasecmp($env, 'production') === 0 ? 'dp-prod' : '' }}">
        <div class="dp-grid4">
            <div class="dp-field">
                <label for="dp-env">Environment</label>
                <select id="dp-env" class="dp-input" wire:model.live="env">
                    @foreach ($apps as $app)
                        <option value="{{ $app['name'] }}">{{ $app['name'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="dp-field" wire:ignore>
                <label for="dp-backend">Backend (Dentelo)</label>
                <select id="dp-backend" class="dp-input" data-branch="backend"></select>
            </div>
            <div class="dp-field" wire:ignore>
                <label for="dp-frontend">Frontend (dentelo-web)</label>
                <select id="dp-frontend" class="dp-input" data-branch="frontend"></select>
            </div>
            <div class="dp-field" wire:ignore>
                <label for="dp-parser">Parser</label>
                <select id="dp-parser" class="dp-input" data-branch="parser"></select>
            </div>
        </div>

        @if ($selected)
            <div class="dp-links">
                <a href="{{ $selected['api'] }}/login" target="_blank" rel="noopener">API: {{ $selected['api'] }}/login</a>
                <a href="{{ $selected['front'] }}" target="_blank" rel="noopener">Front: {{ $selected['front'] }}</a>
            </div>
        @endif

        <div class="dp-actions">
            <button type="button" class="dp-btn dp-btn-primary" wire:click="deploy" wire:loading.attr="disabled" wire:target="deploy">
                <span wire:loading.remove wire:target="deploy">Deploy</span>
                <span wire:loading wire:target="deploy">Запуск тестов…</span>
            </button>
            @if (strcasecmp($env, 'production') === 0)
                <span class="dp-prod-note">⚠ Production — обновление боевого окружения</span>
            @endif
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
            <h2>Текущий deploy</h2>
            <span class="dp-badge {{ $pipelineStatus ?: $deploymentStatus }}">{{ $pipelineStatus ?: ($deploymentStatus ?: '—') }}</span>
        </div>
        @if ($pipeline || $deployment)
            <div class="dp-meta">
                pipeline: {{ $pipeline ?: '—' }} · tests: <span class="dp-badge {{ $testStatus }}">{{ $testStatus ?: '—' }}</span>
                @if ($tag) · tag: {{ $tag }} @endif
                @if ($deployment) · deployment: {{ $deployment }} @endif
            </div>
        @endif
        @if ($testRun)
            <a class="dp-link dp-log-link" href="{{ route('deploy-panel.test-log', $testRun) }}" target="_blank" rel="noopener">полный лог тестов ↗</a>
        @endif
        @if ($deployment)
            <a class="dp-link dp-log-link" href="{{ route('deploy-panel.deploy-log', $deployment) }}" target="_blank" rel="noopener">полный лог деплоя ↗</a>
        @endif
        <pre class="dp-log" id="dp-log" wire:ignore>{{ $pipelineLog ?: ($deploymentLog ?: '—') }}</pre>
    </div>

    <div class="dp-card dp-section">
        <div class="dp-card-head" style="margin-bottom:10px">
            <h2>Deploy history</h2>
            <span class="dp-meta" style="margin:0">последние {{ count($history) }}</span>
        </div>
        <table class="dp-table">
            <thead>
                <tr><th>Когда</th><th>Env</th><th>Backend</th><th>Frontend</th><th>Parser</th><th>API</th><th>Front</th><th>Tag</th><th>Тесты</th><th>Deploy</th></tr>
            </thead>
            <tbody>
                @forelse ($history as $row)
                    <tr>
                        <td>{{ !empty($row['ts']) ? date('Y-m-d H:i', $row['ts']) : '' }}</td>
                        <td>{{ $row['env'] ?? '' }}</td>
                        <td class="mono">{{ $row['backend'] ?? '' }}</td>
                        <td class="mono">{{ $row['frontend'] ?? '' }}</td>
                        <td class="mono">{{ $row['parser'] ?? '' }}</td>
                        <td>@if (!empty($urls[$row['env']]['api']))<a class="dp-link" href="{{ $urls[$row['env']]['api'] }}/login" target="_blank" rel="noopener">API ↗</a>@endif</td>
                        <td>@if (!empty($urls[$row['env']]['front']))<a class="dp-link" href="{{ $urls[$row['env']]['front'] }}" target="_blank" rel="noopener">Front ↗</a>@endif</td>
                        <td class="mono">{{ $row['tag'] ?? '' }}</td>
                        <td>
                            <span class="dp-badge {{ $row['test_status'] ?? '' }}">{{ $row['test_status'] ?? '—' }}</span>
                            @if (!empty($row['test_run']))
                                <a class="dp-link dp-log-link" href="{{ route('deploy-panel.test-log', $row['test_run']) }}" target="_blank" rel="noopener">лог ↗</a>
                            @endif
                            @if (!empty($row['pipeline']))
                                @php
                                    $e2eRun = $e2e[$row['pipeline']] ?? null;
                                    $e2eReady = (bool) ($e2eSupport[($row['backend'] ?? '') . '|' . ($row['frontend'] ?? '')] ?? false);
                                @endphp
                                <div class="dp-e2e-cell">
                                    @if ($e2eRun)
                                        @php
                                            $e2eStatus = (string) ($e2eRun['status'] ?? '');
                                            $e2eLabel = match ($e2eStatus) {
                                                'running' => 'e2e ' . (int) ($e2eRun['done'] ?? 0) . '/' . ((int) ($e2eRun['total'] ?? 0) ?: '?'),
                                                'passed' => 'e2e ✓ ' . (int) ($e2eRun['passed'] ?? 0),
                                                'failed' => 'e2e ✘ ' . (int) ($e2eRun['failed'] ?? 0),
                                                default => 'e2e ' . $e2eStatus,
                                            };
                                        @endphp
                                        <a class="dp-link" href="{{ route('deploy-panel.e2e', ['run' => $e2eRun['run']]) }}" wire:navigate title="Открыть прогон e2e">
                                            <span class="dp-badge {{ $e2eStatus }}">{{ $e2eLabel }}</span>
                                        </a>
                                    @else
                                        <button type="button" class="dp-btn dp-btn-sm dp-btn-e2e" wire:click="runE2e('{{ $row['pipeline'] }}')" wire:loading.attr="disabled" wire:target="runE2e" @disabled(! $e2eReady)
                                            title="{{ $e2eReady ? 'Прогнать e2e (Playwright) на ветках этой строки' : 'В ветках этой строки нет e2e: нужны Dentelo database/seeders/E2eSeeder.php и dentelo-web e2e/' }}">▶ e2e</button>
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td>
                            <span class="dp-badge {{ $row['status'] ?? '' }}">{{ $row['status'] ?? '' }}</span>
                            @if (!empty($row['deployment']))
                                <a class="dp-link dp-log-link" href="{{ route('deploy-panel.deploy-log', $row['deployment']) }}" target="_blank" rel="noopener">лог ↗</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" style="color:var(--dp-faint)">Пока пусто — сделай деплой.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @script
    <script>
        (() => {
            const fields = ['backend', 'frontend', 'parser'];
            const controls = {};
            const signatures = {};

            const optionsFor = (field) => {
                const branches = $wire.get('branches') || {};
                return Array.isArray(branches[field]) ? branches[field] : [];
            };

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
                const select = document.getElementById('dp-' + field);
                if (!select) return;
                const list = optionsFor(field);
                const wanted = $wire.get(field);
                const control = controls[field];

                if (!control) {
                    nativeFill(select, list, wanted);
                    return;
                }

                // Never rewrite the field under the cursor: a poll or a commit must not
                // replace the query the user is typing or the item they are hovering.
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

            const controlBusy = (control) => control && (control.isOpen || control.wrapper.classList.contains('focus'));
            const isSearching = () => fields.some((field) => controlBusy(controls[field]));

            const init = () => {
                if (typeof window.TomSelect !== 'function') return;
                fields.forEach((field) => {
                    const select = document.getElementById('dp-' + field);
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

            init();
            sync();
            Livewire.hook('commit', ({ succeed }) => succeed(() => sync()));

            // Poll from here, not with wire:poll: a server round-trip while a branch
            // select is focused re-renders the card and swallows the typed query.
            //
            // The log <pre> is wire:ignore, so Livewire never swaps the node under the reader.
            // We write its text after each poll and keep the scroll position unless the reader is
            // at the bottom (or just started a deploy).
            if (window.__dpLogStick === undefined) window.__dpLogStick = true;
            const nearBottom = (log) => log.scrollHeight - log.scrollTop - log.clientHeight < 40;
            if (!window.__dpLogBound) {
                window.__dpLogBound = true;
                document.addEventListener('scroll', (event) => {
                    const log = event.target;
                    if (log && log.id === 'dp-log') window.__dpLogStick = nearBottom(log);
                }, true);
                document.addEventListener('click', (event) => {
                    if (event.target.closest && event.target.closest('[wire\\:click="deploy"]')) {
                        window.__dpLogStick = true;
                    }
                }, true);
            }
            const syncLog = () => {
                const log = document.getElementById('dp-log');
                if (!log) return;
                const text = String($wire.get('pipelineLog') || $wire.get('deploymentLog') || '—');
                if (log.textContent !== text) {
                    const previousTop = log.scrollTop;
                    log.textContent = text;
                    log.scrollTop = window.__dpLogStick ? log.scrollHeight : previousTop;
                } else if (window.__dpLogStick) {
                    log.scrollTop = log.scrollHeight;
                }
            };
            syncLog();

            let polling = false;
            const tick = async () => {
                if (polling || isSearching()) return;
                polling = true;
                try { await $wire.poll(); } catch (error) { /* page may be gone */ } finally { polling = false; }
                syncLog();
            };
            if (window.__dpPollTimer) clearInterval(window.__dpPollTimer);
            window.__dpPollTimer = setInterval(tick, 3000);
            document.addEventListener('livewire:navigating', () => {
                clearInterval(window.__dpPollTimer);
                window.__dpPollTimer = null;
            }, { once: true });
        })();
    </script>
    @endscript
</div>
