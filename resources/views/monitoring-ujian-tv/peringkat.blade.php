<dialog id="score-rank-dialog" class="score-rank-dialog" aria-labelledby="score-rank-title" aria-describedby="score-rank-context" data-endpoint="{{ route('monitoring-ujian-tv.peringkat') }}">
    <header class="score-rank-header">
        <div>
            <h2 id="score-rank-title">Peringkat nilai</h2>
            <p id="score-rank-context"></p>
        </div>
        <button type="button" id="score-rank-close" class="detail-icon" aria-label="Tutup peringkat" title="Tutup peringkat" autofocus><i data-lucide="x" aria-hidden="true"></i></button>
    </header>
    <div class="score-rank-scroll">
        <div id="score-rank-state" class="score-rank-state">
            <p id="score-rank-message" role="status"></p>
            <div class="score-rank-actions">
                <a href="{{ route('login') }}" id="score-rank-sign-in" class="score-rank-trigger" target="_blank" rel="noopener noreferrer" hidden><i data-lucide="log-in" aria-hidden="true"></i> Masuk NUSA</a>
                <button type="button" id="score-rank-retry" class="score-rank-trigger" hidden><i data-lucide="refresh-cw" aria-hidden="true"></i> Periksa lagi</button>
            </div>
        </div>
        <table id="score-rank-table" class="score-rank-table" aria-label="Urutan nilai siswa" hidden>
            <thead><tr><th class="score-rank-position" scope="col" abbr="Nomor urut">No.</th><th scope="col">Nama siswa</th><th class="score-rank-class" scope="col">Kelas</th><th class="score-rank-value" scope="col">Nilai</th></tr></thead>
            <tbody id="score-rank-top"></tbody>
            <tbody id="score-rank-gap" hidden><tr><td colspan="4"><span aria-hidden="true">&hellip;</span> <span id="score-rank-gap-label"></span></td></tr></tbody>
            <tbody id="score-rank-bottom"></tbody>
        </table>
    </div>
    <footer id="score-rank-footer" class="score-rank-footer" hidden>
        <p id="score-rank-ready" role="status"></p>
        <span id="score-rank-status" class="tag"></span>
    </footer>
</dialog>
