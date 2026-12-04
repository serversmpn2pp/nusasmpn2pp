<style>
    .bulk-grade-context { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; margin-bottom: 16px; }
    .bulk-grade-context .field, .bulk-grade-context .select { min-width: 0; width: 100%; }
    .bulk-grade-pick { margin-bottom: 16px; }
    .bulk-grade-pick summary { padding: 14px 16px; cursor: pointer; font-weight: 800; }
    .bulk-grade-pick summary .badge { margin-left: 8px; }
    .bulk-grade-picker { border-top: 1px solid var(--line); padding: 14px 16px; }
    .bulk-grade-options { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(215px, 100%), 1fr)); gap: 8px; padding: 0; margin: 0; border: 0; }
    .bulk-grade-option { display: grid; grid-template-columns: 18px minmax(0, 1fr); align-items: start; gap: 8px; padding: 10px 12px; border: 1px solid var(--line); border-radius: 6px; overflow-wrap: anywhere; cursor: pointer; }
    .bulk-grade-option:has(input:checked) { background: var(--primary-soft); border-color: var(--primary); }
    .bulk-grade-option:has(input:disabled) { cursor: default; }
    .bulk-grade-option input { width: 17px; height: 17px; margin: 2px 0 0; accent-color: var(--primary); }
    .bulk-grade-option small, .bulk-grade-table small { display: block; margin-top: 3px; color: var(--muted); font-size: .8rem; font-weight: normal; }
    .bulk-grade-option .bulk-grade-locked { display: flex; align-items: center; gap: 5px; }
    .bulk-grade-locked svg { width: 14px; height: 14px; flex: none; }
    .bulk-grade-picker-end { margin-top: 12px; display: flex; justify-content: flex-end; }
    .bulk-grade-workspace { min-width: 0; }
    .bulk-grade-heading, .bulk-grade-footer { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px 16px; padding: 14px 16px; }
    .bulk-grade-heading { border-bottom: 1px solid var(--line); }
    .bulk-grade-heading h2 { margin: 0; font-size: 1.1rem; }
    .bulk-grade-heading p { margin: 4px 0 0; color: var(--muted); }
    .bulk-grade-heading-context { min-width: 0; overflow-wrap: anywhere; }
    .bulk-grade-heading-actions, [data-bulk-fullscreen-toggle] span { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .bulk-grade-fullscreen-context { display: none; }
    .bulk-grade-scroll { max-height: min(65vh, 600px); overflow: auto; }
    .bulk-grade-table { width: max-content; min-width: 100%; border-spacing: 0; }
    .bulk-grade-table th, .bulk-grade-table td { border-right: 1px solid var(--line); border-bottom: 1px solid var(--line); padding: 8px 10px; vertical-align: top; }
    .bulk-grade-table th { text-align: left; overflow-wrap: anywhere; }
    .bulk-grade-table thead th { position: sticky; top: 0; z-index: 2; width: 142px; min-width: 142px; max-width: 142px; background: var(--primary-soft); }
    .bulk-grade-table th:first-child { position: sticky; left: 0; z-index: 1; width: clamp(128px, 28vw, 232px); min-width: clamp(128px, 28vw, 232px); max-width: 232px; }
    .bulk-grade-table thead th:first-child { z-index: 3; }
    .bulk-grade-table tbody th { background: #fff; font-size: .88rem; }
    .bulk-grade-table tbody tr:nth-child(even) > :is(th, td) { background: #f8fafc; }
    .bulk-grade-table td .input, .bulk-grade-table td .select { width: 100%; min-height: 38px; padding: 7px 9px; }
    .bulk-grade-readonly { min-width: 0; min-height: 38px; overflow-wrap: anywhere; }
    .bulk-grade-table .bulk-grade-source { display: flex; align-items: flex-start; gap: 4px; line-height: 1.25; overflow-wrap: anywhere; }
    .bulk-grade-source svg { width: 13px; height: 13px; flex: none; }
    .bulk-grade-table .bulk-grade-source-manual { color: var(--success-text, #0a6259); font-weight: 600; }
    .bulk-grade-table td .bulk-grade-reason { margin-top: 4px; font-size: .8rem; }
    .bulk-grade-remedial { display: inline-flex; align-items: center; gap: 4px; max-width: 100%; margin-top: 4px; color: var(--primary); font-size: .82rem; font-weight: 700; }
    .bulk-grade-remedial svg { width: 14px; height: 14px; flex: none; }
    .bulk-grade-table td:has([data-changed]) { background: var(--primary-soft); }
    .bulk-grade-cell-error { max-width: 120px; margin: 5px 0 0; overflow-wrap: anywhere; font-size: .76rem; }
    .bulk-grade-footer { color: var(--muted); }
    .bulk-grade-footer > div { min-width: 0; }
    .bulk-grade-footer .error-text { margin: 4px 0 0; }
    .bulk-grade-footer [hidden], .bulk-grade-cell-error[hidden] { display: none !important; }

    .bulk-order-dialog { width: min(900px, calc(100% - 24px)); max-height: calc(100dvh - 24px); padding: 0; border: 1px solid var(--line); border-radius: 8px; color: inherit; background: var(--panel, #fff); }
    .bulk-order-dialog::backdrop { background: rgb(16 35 51 / 50%); }
    .bulk-order-dialog form { display: flex; min-width: 0; max-height: calc(100dvh - 26px); flex-direction: column; }
    .bulk-order-header, .bulk-order-footer { display: flex; align-items: center; justify-content: space-between; gap: 10px 16px; padding: 14px 16px; flex: none; }
    .bulk-order-header { border-bottom: 1px solid var(--line); }
    .bulk-order-header > div { min-width: 0; overflow-wrap: anywhere; }
    .bulk-order-header h2 { margin: 0; font-size: 1.15rem; }
    .bulk-order-header p { margin: 4px 0 0; color: var(--muted); font-size: .85rem; }
    .bulk-order-body { min-height: 0; overflow-y: auto; padding: 4px 16px 14px; }
    .bulk-order-group { margin-block: 12px 16px; }
    .bulk-order-group h3 { margin: 0 0 6px; font-size: 1rem; }
    .bulk-order-strip { display: flex; gap: 8px; max-width: 100%; overflow-x: auto; padding: 3px 2px 8px; margin: 0; list-style: none; }
    .bulk-order-item { display: flex; flex: 0 0 min(186px, 80%); flex-direction: column; align-self: stretch; gap: 6px; min-width: 0; padding: 9px; border: 1px solid var(--line); border-radius: 6px; background: var(--primary-soft); }
    .bulk-order-item-heading { display: flex; align-items: flex-start; gap: 7px; font-size: .88rem; overflow-wrap: anywhere; }
    .bulk-order-grip { display: inline-flex; align-items: center; justify-content: center; flex: 0 0 22px; min-height: 24px; cursor: grab; color: var(--muted); }
    .bulk-order-grip svg, .bulk-order-icon svg, .bulk-order-fixed svg { width: 17px; height: 17px; flex: none; }
    .bulk-order-item small { color: var(--muted); }
    .bulk-order-arrows { display: flex; gap: 6px; margin-top: auto; }
    .bulk-order-icon.button { width: 44px; min-width: 44px; height: 44px; padding: 0; flex: none; }
    .bulk-order-item.is-dragging { opacity: .55; }
    .bulk-order-item.is-before { box-shadow: -3px 0 var(--primary); }
    .bulk-order-item.is-after { box-shadow: 3px 0 var(--primary); }
    .bulk-order-fixed { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 14px; color: var(--muted); font-size: .84rem; }
    .bulk-order-footer { flex-wrap: wrap; border-top: 1px solid var(--line); }

    body:has([data-bulk-fullscreen]), .app-content:has([data-bulk-fullscreen]) { overflow: hidden; }
    .bulk-grade-workspace[data-bulk-fullscreen] {
        position: fixed;
        inset: 0;
        z-index: 1000;
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        grid-template-rows: auto minmax(0, 1fr);
        width: 100%;
        height: 100%;
        margin: 0;
        border: 0;
        border-radius: 0;
        overflow: hidden;
        background: var(--panel, #fff);
    }
    [data-bulk-fullscreen] [data-bulk-form] { display: grid; grid-template: minmax(0, 1fr) auto / minmax(0, 1fr); min-width: 0; min-height: 0; }
    [data-bulk-fullscreen] .bulk-grade-heading { gap: 6px 12px; padding-block: 10px; }
    [data-bulk-fullscreen] .bulk-grade-fullscreen-context { display: inline; }
    [data-bulk-fullscreen] .bulk-grade-scroll { max-height: none; min-height: 0; overscroll-behavior: contain; }
    [data-bulk-fullscreen] .bulk-grade-table thead th { line-height: 1.35; vertical-align: bottom; }
    [data-bulk-fullscreen] .bulk-grade-table tbody :is(th, td) { padding-block: 6px; }
    [data-bulk-fullscreen] .bulk-grade-table td :is(.input, .select) { min-height: 38px; }
    [data-bulk-fullscreen] .bulk-grade-footer { border-top: 1px solid var(--line); padding-block: 10px; }

    @media (max-width: 800px) {
        .bulk-grade-context { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 520px) {
        .bulk-order-footer > .button { width: 100%; }
        .bulk-order-footer .actions { display: grid; grid-template-columns: minmax(0, .85fr) minmax(0, 1.15fr); gap: 8px; width: 100%; }
        .bulk-order-footer .actions .button { width: 100%; min-width: 0; padding-inline: 8px; }
    }
    @media (max-width: 420px) {
        .bulk-grade-table thead th:not(:first-child) { width: 132px; min-width: 132px; max-width: 132px; font-size: .88rem; }
        .bulk-grade-table th, .bulk-grade-table td { padding-inline: 7px; }
        .bulk-grade-table tbody th { max-width: 128px; }
        .bulk-grade-footer .button { width: 100%; }
    }
</style>
