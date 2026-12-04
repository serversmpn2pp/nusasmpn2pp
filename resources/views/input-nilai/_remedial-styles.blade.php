<style>
    .remedial-section { margin-bottom: 16px; }
    .remedial-section h2 { margin: 0 0 6px; font-size: 1.08rem; }
    .remedial-section h3 { margin: 0 0 8px; font-size: 1rem; }
    .remedial-metrik { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin: 16px 0; }
    .remedial-metrik > div { border-top: 2px solid var(--line); padding: 8px 0; }
    .remedial-metrik > div:last-child { border-color: var(--primary); }
    .remedial-metrik dt { color: var(--muted); font-size: .82rem; }
    .remedial-metrik dd { margin: 4px 0 0; color: var(--primary); font-size: 1.1rem; font-weight: 800; }
    .remedial-field { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 16px; }
    .remedial-field .input { min-width: 0; width: 100%; }
    .remedial-form { max-width: 740px; }
    .remedial-batal { margin-top: 16px; }
    .remedial-batal summary { color: var(--primary); cursor: pointer; font-weight: 700; margin-bottom: 10px; }
    .remedial-table { width: 100%; min-width: 0; }
    .remedial-table td { vertical-align: middle; overflow-wrap: anywhere; }
    .remedial-table td .button { white-space: normal; }
    .remedial-sumber { display: block; margin: 3px 0 0; color: var(--muted); font-size: .78rem; font-weight: 500; }
    .remedial-row-aktif { background: var(--primary-soft); }
    .remedial-mode { margin-bottom: 16px; }
    .remedial-batch-fields { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 3fr); gap: 0 16px; }
    .remedial-batch-fields .input { min-width: 0; width: 100%; }
    .remedial-batch-table input { width: 128px; min-width: 0; max-width: 100%; }
    .remedial-batch-table td { vertical-align: top; }
    .remedial-batch-label { display: none; }
    .remedial-batch-footer { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
    .remedial-batch-error { max-width: 24rem; margin: 4px 0 0; }
    .remedial-riwayat-link { display: flex; align-items: center; gap: 4px; width: fit-content; margin-top: 4px; color: var(--primary); font-size: .82rem; font-weight: 700; }
    .remedial-riwayat-link svg { width: 14px; height: 14px; flex: none; }
    #form-remedial, #riwayat-remedial { scroll-margin-top: 84px; }
    @media (max-width: 900px) {
        .remedial-table tbody tr { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px 12px; }
        .remedial-table td { min-width: 0; padding: 0; }
        .remedial-table td:first-child, .remedial-table td:last-child { grid-column: 1 / -1; }
        .remedial-table td::before { margin-bottom: 2px; text-transform: none; }
        .remedial-table td:first-child::before, .remedial-table td:last-child::before { display: none; }
        .remedial-riwayat tbody tr { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .remedial-batch-table tbody tr { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .remedial-batch-table td:last-child { grid-column: auto; }
        .remedial-batch-table td:last-child::before { display: block; }
        .remedial-batch-table td:nth-child(4)::before { display: none; }
        .remedial-batch-label { display: block; margin-bottom: 2px; color: var(--muted); font-size: .76rem; font-weight: 800; }
    }
    @media (max-width: 520px) { .remedial-field, .remedial-batch-fields { grid-template-columns: minmax(0, 1fr); } }
</style>
