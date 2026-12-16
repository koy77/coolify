<div class="dp" wire:init="loadBranches">
    <x-slot:title>Deploy | Coolify</x-slot>

    @assets
        <link rel="stylesheet" href="{{ asset('vendor/tom-select/tom-select.min.css') }}">
        <script src="{{ asset('vendor/tom-select/tom-select.min.js') }}"></script>
    @endassets

    <style>
        .dp {
            --dp-bg: #f5f4ee; --dp-surface: #ffffff; --dp-surface-2: #fbfbf6;
            --dp-line: #e6e2d8; --dp-line-soft: #efebe2;
            --dp-text: #1b1b17; --dp-muted: #6f6c60; --dp-faint: #98938a;
            --dp-accent: #c60027; --dp-accent-strong: #a80021;
            --dp-accent-soft: #fdedec; --dp-accent-wash: #fff9fa;
            --dp-ok: #1f7a4d; --dp-ok-soft: #e9f4ee;
            --dp-warn: #8f6210; --dp-warn-soft: #fbf2df;
            --dp-err: #b3151f; --dp-err-soft: #fdecec;
            max-width: 1180px; margin: 16px auto; padding: 26px 26px 44px;
            background: var(--dp-bg); color: var(--dp-text);
            border: 1px solid var(--dp-line); border-radius: 18px;
            font: 14px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", sans-serif;
        }
        .dp * { box-sizing: border-box; }
        /* Headings inherit the layout colour, which is white on the dark shell: pin them
           to the panel ink so they stay readable on the light sheet. */
        .dp h1, .dp h2, .dp h3, .dp h4 { color: var(--dp-text); }
        .dp-card-head h2 { color: var(--dp-faint); }
        .dp-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 18px; }
        .dp-head h1 { margin: 0; font-size: 26px; font-weight: 700; letter-spacing: -.4px; }
        .dp-head p { margin: 6px 0 0; font-size: 12.5px; color: var(--dp-muted); }
        .dp-card { border: 1px solid var(--dp-line); border-radius: 16px; padding: 18px 20px; background: var(--dp-surface); }
        .dp-card.dp-accent-card { background: var(--dp-accent-wash); border-color: #f6dfe1; }
        /* Production selection: the release card and the env card go warning-red. */
        .dp-card.dp-prod { background: #fffafa; border-color: #e9b0b6; box-shadow: 0 0 0 3px rgba(198, 0, 39, .07); }
        .dp-card.dp-prod-card { background: #fff9fa; border-color: #f0cdd1; }
        .dp-card.dp-prod-card .dp-card-head h2 { color: var(--dp-accent); }
        .dp-prod-note { display: inline-flex; align-items: center; gap: 8px; padding: 8px 12px; border-radius: 10px; background: var(--dp-err-soft); border: 1px solid #f4cdd0; color: var(--dp-err); font-size: 12.5px; font-weight: 700; }
        .dp-grid4 { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
        .dp-grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .dp-grid2.cards { margin-top: 0; }
        .dp-field label { display: block; font-size: 11px; text-transform: uppercase; letter-spacing: .6px; color: var(--dp-faint); margin-bottom: 6px; font-weight: 600; }
        .dp-input { width: 100%; padding: 9px 11px; border-radius: 10px; border: 1px solid var(--dp-line); background: var(--dp-surface); color: var(--dp-text); font: inherit; font-size: 13.5px; outline: none; }
        .dp-input:focus { border-color: var(--dp-accent); box-shadow: 0 0 0 3px rgba(198, 0, 39, .12); }
        .dp-actions { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-top: 16px; }
        .dp-btn { padding: 9px 16px; border-radius: 10px; border: 1px solid var(--dp-line); background: var(--dp-surface); color: var(--dp-text); font: inherit; font-size: 13.5px; font-weight: 600; cursor: pointer; transition: border-color .15s, background .15s, color .15s; }
        .dp-btn:hover { border-color: var(--dp-faint); }
        .dp-btn-primary { background: var(--dp-accent); border-color: var(--dp-accent); color: #fff; }
        .dp-btn-primary:hover { background: var(--dp-accent-strong); border-color: var(--dp-accent-strong); }
        .dp-btn:disabled { opacity: .5; cursor: default; }
        .dp-links { display: flex; gap: 14px; flex-wrap: wrap; margin-top: 12px; font-size: 12.5px; }
        .dp-links a, .dp-link { color: var(--dp-accent); text-decoration: none; }
        .dp-links a:hover, .dp-link:hover { text-decoration: underline; }
        .dp-alert { margin-top: 14px; padding: 10px 12px; border-radius: 10px; font-size: 13px; }
        .dp-alert-err { background: var(--dp-err-soft); color: var(--dp-err); border: 1px solid #f4cdd0; }
        .dp-alert-ok { background: var(--dp-ok-soft); color: var(--dp-ok); border: 1px solid #cfe6d8; }
        .dp-card-head { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
        .dp-card-head h2 { margin: 0; font-size: 11.5px; text-transform: uppercase; letter-spacing: .7px; color: var(--dp-faint); font-weight: 700; }
        .dp-refs { flex: 1 1 320px; min-width: 0; font: 11.5px/1.5 ui-monospace, monospace; color: var(--dp-muted); }
        .dp-refs b { font-weight: 600; color: var(--dp-text); }
        .dp-card-line2 { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-top: 4px; }
        .dp-card-meta { display: inline-flex; align-items: baseline; gap: 10px; flex-wrap: wrap; }
        .dp-active { color: var(--dp-muted); font-size: 11.5px; }
        .dp-active b { color: var(--dp-text); font-weight: 600; }
        .dp-card-actions { display: inline-flex; align-items: center; gap: 12px; flex-wrap: wrap; justify-content: flex-end; }
        .dp-btn-sm { padding: 4px 10px; font-size: 11.5px; border-radius: 8px; line-height: 1.4; }
        .dp-btn-rollback { color: var(--dp-accent); border-color: #e8bfc4; background: var(--dp-accent-wash); font-weight: 600; }
        .dp-btn-rollback:hover:not(:disabled) { background: var(--dp-accent-soft); border-color: var(--dp-accent); }
        .dp-links-inline { display: inline-flex; gap: 12px; }
        .dp-badge { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; border: 1px solid transparent; background: #f4f2ea; font-size: 11px; font-weight: 600; color: var(--dp-muted); white-space: nowrap; }
        .dp-badge.queued, .dp-badge.running, .dp-badge.in_progress, .dp-badge.testing { color: var(--dp-warn); background: var(--dp-warn-soft); border-color: #efdcb8; }
        .dp-badge.finished, .dp-badge.passed { color: var(--dp-ok); background: var(--dp-ok-soft); border-color: #cfe6d8; }
        .dp-badge.failed, .dp-badge.cancelled, .dp-badge.tests_failed, .dp-badge.deploy_failed { color: var(--dp-err); background: var(--dp-err-soft); border-color: #f4cdd0; }
        .dp-meta { margin-top: 8px; font: 12px/1.5 ui-monospace, monospace; color: var(--dp-muted); word-break: break-word; }
        .dp-log { margin: 12px 0 0; padding: 14px; background: var(--dp-surface-2); color: #3a382f; border: 1px solid var(--dp-line); border-radius: 12px; font: 12px/1.55 ui-monospace, SFMono-Regular, Menlo, monospace; height: 560px; overflow: auto; overscroll-behavior: contain; overflow-anchor: none; white-space: pre-wrap; word-break: break-word; }
        .dp-section { margin-top: 16px; }
        .dp-table { width: 100%; border-collapse: collapse; font-size: 12px; }
        .dp-table th { text-align: left; font-weight: 600; color: var(--dp-faint); padding: 8px 10px; border-bottom: 1px solid var(--dp-line); white-space: nowrap; text-transform: uppercase; letter-spacing: .4px; font-size: 10.5px; }
        .dp-table td { padding: 9px 10px; border-bottom: 1px solid var(--dp-line-soft); vertical-align: top; }
        .dp-table tbody tr:hover td { background: var(--dp-surface-2); }
        .dp-table .mono { font-family: ui-monospace, monospace; color: var(--dp-muted); }
        .dp-log-link { display: inline-block; margin-top: 6px; font-size: 11px; }

        /* Tom Select, restyled to the light panel */
        .dp .ts-wrapper { position: relative; }
        .dp .ts-wrapper .ts-control { border: 1px solid var(--dp-line); border-radius: 10px; background: var(--dp-surface); color: var(--dp-text); padding: 8px 11px; min-height: 37px; box-shadow: none; font-size: 13.5px; }
        .dp .ts-wrapper.focus .ts-control { border-color: var(--dp-accent); box-shadow: 0 0 0 3px rgba(198, 0, 39, .12); }
        .dp .ts-wrapper .ts-control > input { color: var(--dp-text); font-size: 13.5px; }
        .dp .ts-wrapper .ts-control > input::placeholder { color: var(--dp-faint); }
        .dp .ts-wrapper.single .ts-control:after { border-color: var(--dp-muted) transparent transparent transparent; }
        .dp .ts-wrapper .ts-control .item { color: var(--dp-text); }
        .dp .ts-dropdown { background: var(--dp-surface); border: 1px solid var(--dp-line); border-radius: 12px; box-shadow: 0 14px 30px rgba(27, 27, 23, .12); margin-top: 4px; overflow: hidden; font-size: 13.5px; color: var(--dp-text); }
        .dp .ts-dropdown .option { padding: 8px 12px; }
        .dp .ts-dropdown .option:hover, .dp .ts-dropdown .option.active { background: var(--dp-accent-soft); color: var(--dp-accent); }
        .dp .ts-dropdown .option.selected { background: var(--dp-accent-soft); color: var(--dp-accent); font-weight: 600; }
        .dp .ts-dropdown .no-results { padding: 10px 12px; color: var(--dp-faint); }

        @media (max-width: 900px) { .dp { margin: 0; border-radius: 0; border-left: 0; border-right: 0; } .dp-grid4 { grid-template-columns: 1fr 1fr; } .dp-grid2 { grid-template-columns: 1fr; } }
        @media (max-width: 560px) { .dp-grid4 { grid-template-columns: 1fr; } }
    </style>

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
                <tr><th>Когда</th><th>Env</th><th>Backend</th><th>Frontend</th><th>Parser</th><th>API</th><th>Front</th><th>Tag</th><th>Тесты</th><th>Deploy</th><th>Deployment</th></tr>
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
                        </td>
                        <td>
                            <span class="dp-badge {{ $row['status'] ?? '' }}">{{ $row['status'] ?? '' }}</span>
                            @if (!empty($row['deployment']))
                                <a class="dp-link dp-log-link" href="{{ route('deploy-panel.deploy-log', $row['deployment']) }}" target="_blank" rel="noopener">лог ↗</a>
                            @endif
                        </td>
                        <td class="mono">{{ !empty($row['deployment']) ? $row['deployment'] : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="11" style="color:var(--dp-faint)">Пока пусто — сделай деплой.</td></tr>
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
