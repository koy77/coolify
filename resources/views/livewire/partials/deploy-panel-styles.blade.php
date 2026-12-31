{{-- Styles of the deploy panel pages (/deploy-panel, /deploy-panel/e2e): inline, so no Tailwind build is needed. --}}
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
    .dp-e2e-cell { margin-top: 6px; }
    .dp-btn-e2e { color: var(--dp-accent); border-color: #e8bfc4; background: var(--dp-accent-wash); }
    .dp-btn-e2e:hover:not(:disabled) { background: var(--dp-accent-soft); border-color: var(--dp-accent); }
    .dp-btn-e2e:disabled { color: var(--dp-faint); border-color: var(--dp-line); background: var(--dp-surface-2); }
    .dp-badge.interrupted, .dp-badge.unknown { color: var(--dp-err); background: var(--dp-err-soft); border-color: #f4cdd0; }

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
