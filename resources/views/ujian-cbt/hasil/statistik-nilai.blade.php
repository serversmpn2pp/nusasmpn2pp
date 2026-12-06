@push('styles')
    <style>
        .hasil-stat-trigger { width: 100%; text-align: left; cursor: pointer; color: inherit; font: inherit; }
        .hasil-stat-trigger:hover { border-color: var(--primary); }
        .hasil-stat-trigger .stat-label { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
        .hasil-stat-trigger .stat-label svg { width: 16px; height: 16px; }
        .hasil-stat-trigger .stat-value { display: block; }
        .hasil-score-bins { display: grid; gap: 6px; margin-top: 12px; }
        .hasil-score-bin {
            display: grid; grid-template-columns: 74px minmax(0, 1fr) 3ch; align-items: center; gap: 10px;
            text-align: left; font: inherit; font-size: .88rem; color: var(--primary-dark); min-height: 34px;
            background: transparent; border: 1px solid transparent; border-radius: 6px; padding: 4px 8px;
        }
        .hasil-score-bin:not(:disabled):hover { background: #eef5fa; border-color: #cbdceb; cursor: pointer; }
        .hasil-score-bin:disabled { color: var(--muted); }
        .hasil-score-bin strong { text-align: right; font-variant-numeric: tabular-nums; }
        .hasil-score-track { height: 11px; background: #e5edf6; border-radius: 3px; overflow: hidden; }
        .hasil-score-track span { height: 100%; display: block; background: var(--primary); }
        .hasil-nilai-dialog {
            width: min(720px, calc(100% - 24px)); max-height: calc(100dvh - 24px); padding: 0;
            border: 1px solid #bdcfe0; border-radius: 8px; color: var(--primary-dark); background: #fff;
        }
        .hasil-nilai-dialog[open] { display: flex; flex-direction: column; }
        .hasil-nilai-dialog::backdrop { background: #122d47a6; }
        .hasil-nilai-dialog header {
            display: flex; justify-content: space-between; align-items: flex-start; gap: 12px;
            padding: 16px; background: #edf4fa; border-bottom: 1px solid #d3e0eb;
        }
        .hasil-nilai-dialog header p { margin: 4px 0 0; color: var(--muted); font-size: .88rem; }
        .hasil-nilai-dialog header button { min-width: 40px; padding-inline: 8px; }
        .hasil-nilai-dialog .hasil-nilai-scroll { min-height: 0; overflow: auto; overscroll-behavior: contain; }
        .hasil-nilai-dialog table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .hasil-nilai-dialog :is(th, td) { padding: 10px; text-align: left; border-bottom: 1px solid #dce5ed; overflow-wrap: anywhere; }
        .hasil-nilai-dialog th { position: sticky; top: 0; background: #f2f7fa; font-size: .82rem; }
        .hasil-nilai-dialog th:first-child { width: 38%; }
        .hasil-nilai-dialog th:nth-child(3) { width: 17%; }
        .hasil-nilai-dialog td:nth-child(3) { font-weight: 750; font-variant-numeric: tabular-nums; }
        @media (max-width: 540px) {
            .hasil-nilai-dialog :is(th, td) { padding: 8px 6px; font-size: .78rem; }
        }
    </style>
@endpush

<section class="panel panel-pad feature-section" style="margin-bottom: 24px;" aria-labelledby="hasil-sebaran-title">
    <div class="section-heading">
        <div>
            <h2 id="hasil-sebaran-title" class="panel-title">Sebaran nilai CBT</h2>
            <p class="help-text" style="margin-top: 4px;">{{ $ringkasanNilai['nilai_siap'] }} dari {{ $ringkasanNilai['peserta'] }} nilai siap</p>
        </div>
        <span class="badge {{ $ujianCbt->hasil_difinalisasi_pada ? 'badge-active' : 'badge-warning' }}">
            {{ $ujianCbt->hasil_difinalisasi_pada ? 'Final' : 'Sementara' }}
        </span>
    </div>
    @if ($ringkasanNilai['sebaran'] !== null)
        @php
            $puncakSebaran = max($ringkasanNilai['sebaran']);
        @endphp
        <div class="hasil-score-bins">
            @foreach ($statistikNilai['rentang'] as $kode => $rentang)
                @php
                    $jumlahRentang = $ringkasanNilai['sebaran'][$kode];
                @endphp
                <button type="button" class="hasil-score-bin" data-nilai-detail="{{ $kode }}" data-label="Rentang nilai {{ $rentang['label'] }}"
                    aria-label="Rentang nilai {{ $rentang['label'] }}, {{ $jumlahRentang }} peserta" aria-haspopup="dialog" aria-controls="hasil-nilai-dialog" @disabled($jumlahRentang === 0)>
                    <span>{{ $rentang['label'] }}</span>
                    <span class="hasil-score-track" aria-hidden="true"><span style="width: {{ $jumlahRentang / $puncakSebaran * 100 }}%"></span></span>
                    <strong>{{ $jumlahRentang }}</strong>
                </button>
            @endforeach
        </div>
    @else
        <p class="empty-state">Belum ada nilai yang selesai dikoreksi.</p>
    @endif
</section>

@if ($ringkasanNilai['nilai_siap'] > 0)
    <dialog id="hasil-nilai-dialog" class="hasil-nilai-dialog" aria-labelledby="hasil-nilai-title" aria-describedby="hasil-nilai-count">
        <header>
            <div><h2 class="panel-title" id="hasil-nilai-title">Rincian nilai</h2><p id="hasil-nilai-count"></p></div>
            <button type="button" class="button button-muted" id="hasil-nilai-close" aria-label="Tutup rincian nilai" title="Tutup rincian nilai" autofocus><i data-lucide="x" aria-hidden="true"></i></button>
        </header>
        <div class="hasil-nilai-scroll">
            <table>
                <thead><tr><th scope="col">Siswa</th><th scope="col">Kelas</th><th scope="col">Nilai</th><th scope="col">Status</th></tr></thead>
                <tbody id="hasil-nilai-rows"></tbody>
            </table>
        </div>
    </dialog>
    <script type="application/json" id="hasil-nilai-data">{!! \Illuminate\Support\Js::encode($statistikNilai['peserta']) !!}</script>
    @push('scripts')
        <script defer src="{{ asset('js/rekap-statistik-nilai.js') }}?v={{ filemtime(public_path('js/rekap-statistik-nilai.js')) }}"></script>
    @endpush
@endif
