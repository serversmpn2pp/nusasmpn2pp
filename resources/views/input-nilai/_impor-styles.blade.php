<style>
    .nilai-impor-konteks { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px 20px; margin: 0 0 16px; }
    .nilai-impor-konteks dt, .nilai-impor-metrik dt { color: var(--muted); font-size: .82rem; }
    .nilai-impor-konteks dd, .nilai-impor-metrik dd { margin: 4px 0 0; font-weight: 750; overflow-wrap: anywhere; }
    .nilai-impor-upload { display: flex; flex-wrap: wrap; gap: 12px 16px; align-items: center; }
    .nilai-impor-upload .field { flex: 1 1 260px; min-width: 0; margin: 0; }
    .nilai-impor-upload .input { max-width: 100%; }
    .nilai-impor-catatan { margin: 12px 0 0; }
    .nilai-impor-metrik { display: flex; flex-wrap: wrap; gap: 10px 24px; margin: 0 0 16px; }
    .nilai-impor-file { margin-top: 0; overflow-wrap: anywhere; }
    .nilai-impor-tabel { width: 100%; min-width: 0; }
    .nilai-impor-tabel :is(th, td) { white-space: normal; overflow-wrap: anywhere; }
    .nilai-impor-tabel .nilai-impor-skor { white-space: nowrap; }
    .nilai-impor-problem { margin-bottom: 16px; }
    .nilai-impor-problem ul { margin: 8px 0 0; padding-left: 20px; }
    .nilai-impor-perubahan { scroll-margin-top: 80px; }
    @media (max-width: 900px) {
        .nilai-impor-tabel tbody tr { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 14px; }
        .nilai-impor-tabel td { min-width: 0; padding: 0; }
        .nilai-impor-tabel td:nth-child(3) { grid-column: 1 / -1; }
        .nilai-impor-tabel td::before { margin-bottom: 2px; text-transform: none; }
    }
    @media (max-width: 700px) { .nilai-impor-konteks { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
