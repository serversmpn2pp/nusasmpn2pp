<section id="score-view" class="score-view" aria-label="Statistik Nilai" hidden>
    <div class="score-toolbar">
        <label for="score-exam">
            <span id="score-exam-label">Ujian selesai</span>
            <select id="score-exam" aria-labelledby="score-exam-label"><option value="">Otomatis: ujian terakhir</option></select>
        </label>
        <div class="score-filter-group" id="score-filters" hidden>
            <div class="segments score-modes" role="group" aria-label="Pengelompokan nilai">
                <button type="button" data-score-mode="tingkat" aria-pressed="true"><i data-lucide="layers" aria-hidden="true"></i> Per Tingkat</button>
                <button type="button" data-score-mode="kelas" aria-pressed="false"><i data-lucide="school" aria-hidden="true"></i> Per Kelas</button>
            </div>
            <label for="score-level" id="score-level-control" hidden>
                <span id="score-level-label">Tingkat</span>
                <select id="score-level" aria-labelledby="score-level-label"></select>
            </label>
        </div>
    </div>
    <p id="score-empty" class="empty" role="status">Memuat statistik nilai...</p>
    <div id="score-content" class="score-content" hidden>
        <div class="score-heading">
            <div><h2 id="score-subject"></h2><p id="score-slot"></p></div>
            <span class="tag">Skala 0&ndash;100</span>
        </div>
        <div id="score-groups" class="score-groups"></div>
        <section class="score-dist" aria-labelledby="score-dist-title">
            <div class="score-heading">
                <div><h2 id="score-dist-title">Sebaran nilai</h2><p>Jumlah peserta per rentang nilai</p></div>
                <label for="score-class" id="score-class-control" hidden>
                    <span id="score-class-label">Sebaran kelas</span>
                    <select id="score-class" aria-labelledby="score-class-label"></select>
                </label>
            </div>
            <div class="score-canvas" id="score-chart-area"><canvas id="score-chart" role="img" aria-label="Sebaran nilai CBT"></canvas></div>
            <p id="score-chart-empty" class="empty" hidden></p>
        </section>
    </div>
</section>
