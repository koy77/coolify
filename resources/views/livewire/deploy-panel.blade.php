<div class="dp" wire:init="loadBranches" wire:poll.3000ms="poll">
    <x-slot:title>Deploy | Coolify</x-slot>

    <style>
        .dp { max-width: 1180px; margin: 0 auto; padding: 24px 20px 60px; }
        .dp-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 18px; }
        .dp-head h1 { margin: 0; font-size: 22px; font-weight: 600; letter-spacing: -.2px; }
        .dp-head p { margin: 4px 0 0; font-size: 12px; color: #8b93a7; }
        .dp-card { border: 1px solid rgba(0,0,0,.08); border-radius: 12px; padding: 16px 18px; background: #fff; }
        html.dark .dp-card { background: #171a21; border-color: rgba(255,255,255,.08); }
        .dp-grid4 { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
        .dp-grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .dp-grid2.cards { margin-top: 0; }
        .dp-field label { display: block; font-size: 11px; text-transform: uppercase; letter-spacing: .6px; color: #8b93a7; margin-bottom: 6px; }
        .dp-input { width: 100%; padding: 9px 10px; border-radius: 8px; border: 1px solid rgba(0,0,0,.14); background: #fff; color: inherit; font: inherit; outline: none; }
        .dp-input:focus { border-color: #2563eb; }
        html.dark .dp-input { background: #1e222b; border-color: rgba(255,255,255,.14); }
        .dp-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 16px; }
        .dp-btn { padding: 9px 16px; border-radius: 8px; border: 1px solid rgba(0,0,0,.14); background: #fff; color: inherit; font: inherit; font-weight: 600; cursor: pointer; }
        html.dark .dp-btn { background: #1e222b; border-color: rgba(255,255,255,.14); }
        .dp-btn-primary { background: #2563eb; border-color: #2563eb; color: #fff; }
        .dp-btn:disabled { opacity: .5; cursor: default; }
        .dp-links { display: flex; gap: 14px; flex-wrap: wrap; margin-top: 12px; font-size: 12px; }
        .dp-links a { color: #2563eb; text-decoration: none; }
        .dp-links a:hover { text-decoration: underline; }
        .dp-alert { margin-top: 14px; padding: 10px 12px; border-radius: 8px; font-size: 13px; }
        .dp-alert-err { background: rgba(229,72,77,.1); color: #c22a2f; border: 1px solid rgba(229,72,77,.25); }
        .dp-alert-ok { background: rgba(47,191,113,.1); color: #1f8a50; border: 1px solid rgba(47,191,113,.25); }
        .dp-card-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
        .dp-card-head h2 { margin: 0; font-size: 12px; text-transform: uppercase; letter-spacing: .7px; color: #8b93a7; font-weight: 600; }
        .dp-badge { display: inline-flex; align-items: center; gap: 6px; padding: 3px 9px; border-radius: 999px; border: 1px solid rgba(0,0,0,.1); font-size: 11px; font-weight: 600; color: #8b93a7; }
        html.dark .dp-badge { border-color: rgba(255,255,255,.12); }
        .dp-badge.queued, .dp-badge.running, .dp-badge.in_progress, .dp-badge.testing { color: #b7791f; border-color: rgba(183,121,31,.35); }
        .dp-badge.finished, .dp-badge.passed { color: #1f8a50; border-color: rgba(47,191,113,.35); }
        .dp-badge.failed, .dp-badge.cancelled, .dp-badge.tests_failed, .dp-badge.deploy_failed { color: #c22a2f; border-color: rgba(229,72,77,.35); }
        .dp-meta { margin-top: 8px; font: 12px/1.5 ui-monospace, monospace; color: #8b93a7; word-break: break-word; }
        .dp-log { margin: 12px 0 0; padding: 12px; background: #0b0d11; color: #c8ceda; border-radius: 8px; font: 12px/1.5 ui-monospace, SFMono-Regular, Menlo, monospace; height: 560px; overflow: auto; white-space: pre-wrap; word-break: break-word; }
        .dp-section { margin-top: 16px; }
        .dp-table { width: 100%; border-collapse: collapse; font-size: 12px; }
        .dp-table th { text-align: left; font-weight: 600; color: #8b93a7; padding: 8px 10px; border-bottom: 1px solid rgba(0,0,0,.08); white-space: nowrap; }
        html.dark .dp-table th { border-color: rgba(255,255,255,.08); }
        .dp-table td { padding: 8px 10px; border-bottom: 1px solid rgba(0,0,0,.05); vertical-align: top; }
        html.dark .dp-table td { border-color: rgba(255,255,255,.05); }
        .dp-table .mono { font-family: ui-monospace, monospace; color: #8b93a7; }
        .dp-link { color: #2563eb; text-decoration: none; white-space: nowrap; }
        .dp-link:hover { text-decoration: underline; }
        .dp-log-link { display: inline-block; margin-top: 6px; font-size: 11px; }
        @media (max-width: 900px) { .dp-grid4 { grid-template-columns: 1fr 1fr; } .dp-grid2 { grid-template-columns: 1fr; } }
    </style>

    <div class="dp-head">
        <div>
            <h1>Deploy stack</h1>
            <p>Dentelo · docker-compose.coolify.yml · тесты → сборка → выкатка в окружение</p>
        </div>
        <button type="button" class="dp-btn" wire:click="loadBranches" wire:loading.attr="disabled" wire:target="loadBranches">
            Обновить ветки
        </button>
    </div>

    <div class="dp-grid2 cards">
        @foreach ($current as $envName => $state)
            @php
                $cur = $state['current'] ?? null;
                $last = $state['last'] ?? null;
                $envRefs = $state['env_refs'] ?? [];
                $badge = $cur['status'] ?? ($last['status'] ?? '');
            @endphp
            <div class="dp-card">
                <div class="dp-card-head">
                    <h2>{{ $envName }}</h2>
                    <span class="dp-badge {{ $badge }}">{{ $badge ?: '—' }}</span>
                </div>
                @if ($cur)
                    <div class="dp-meta">backend: {{ $cur['backend'] }} · frontend: {{ $cur['frontend'] }} · parser: {{ $cur['parser'] }}</div>
                    <div class="dp-meta">tag: {{ $cur['tag'] }} · {{ !empty($cur['ts']) ? date('Y-m-d H:i', $cur['ts']) : '' }}</div>
                @else
                    <div class="dp-meta">панель ещё не деплоила это окружение</div>
                @endif
                @if (!empty($envRefs))
                    <div class="dp-meta">env сейчас: backend {{ $envRefs['BACKEND_REF'] ?? '—' }} · frontend {{ $envRefs['FRONTEND_REF'] ?? '—' }} · parser {{ $envRefs['PARSER_REF'] ?? '—' }}</div>
                @endif
                @if (!empty($urls[$envName]))
                    <div class="dp-links" style="margin-top:8px">
                        <a class="dp-link" href="{{ $urls[$envName]['api'] }}/login" target="_blank" rel="noopener">API ↗</a>
                        <a class="dp-link" href="{{ $urls[$envName]['front'] }}" target="_blank" rel="noopener">Front ↗</a>
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    <div class="dp-card dp-section">
        <div class="dp-grid4">
            <div class="dp-field">
                <label for="dp-env">Environment</label>
                <select id="dp-env" class="dp-input" wire:model.live="env">
                    @foreach ($apps as $app)
                        <option value="{{ $app['name'] }}">{{ $app['name'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="dp-field">
                <label for="dp-backend">Backend (Dentelo)</label>
                <select id="dp-backend" class="dp-input" wire:model="backend">
                    @foreach ($branches['backend'] ?? [] as $branch)
                        <option value="{{ $branch }}" @selected($backend === $branch)>{{ $branch }}</option>
                    @endforeach
                </select>
            </div>
            <div class="dp-field">
                <label for="dp-frontend">Frontend (dentelo-web)</label>
                <select id="dp-frontend" class="dp-input" wire:model="frontend">
                    @foreach ($branches['frontend'] ?? [] as $branch)
                        <option value="{{ $branch }}" @selected($frontend === $branch)>{{ $branch }}</option>
                    @endforeach
                </select>
            </div>
            <div class="dp-field">
                <label for="dp-parser">Parser</label>
                <select id="dp-parser" class="dp-input" wire:model="parser">
                    @foreach ($branches['parser'] ?? [] as $branch)
                        <option value="{{ $branch }}" @selected($parser === $branch)>{{ $branch }}</option>
                    @endforeach
                </select>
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
            <span style="font-size:12px;color:#8b93a7">Deploy сначала прогоняет тесты (backend phpunit + frontend checks); при падении тестов деплой не запускается. Тесты и их логи — в истории ниже.</span>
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
        <pre class="dp-log">{{ $pipelineLog ?: ($deploymentLog ?: '—') }}</pre>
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
                        <td><span class="dp-badge {{ $row['status'] ?? '' }}">{{ $row['status'] ?? '' }}</span></td>
                        <td class="mono">{{ !empty($row['deployment']) ? $row['deployment'] : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="11" style="color:#8b93a7">Пока пусто — сделай деплой.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
