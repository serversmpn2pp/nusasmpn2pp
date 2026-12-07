(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    const fmt = new Intl.NumberFormat('id-ID');
    const scoreFmt = new Intl.NumberFormat('id-ID', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const percentFmt = new Intl.NumberFormat('id-ID', {maximumFractionDigits: 1});
    const colors = {7:'#9b6610', 8:'#214f83', 9:'#117c70'};
    const gradeName = grade => 'Tingkat ' + (({7:'VII',8:'VIII',9:'IX'})[grade] || grade);
    const modes = document.querySelectorAll('[data-score-mode]');
    const exam = $('score-exam'), level = $('score-level'), kelas = $('score-class');
    let mode = 'tingkat', snapshot = null, scope = null, chart = null, chartKey = '', groupKey = '';

    function node(tag, value, cls) {
        const e = document.createElement(tag);
        if (value !== undefined) e.textContent = value;
        if (cls) e.className = cls;
        return e;
    }

    function options(select, rows, placeholder = null) {
        const key = JSON.stringify(rows);
        if (select.dataset.options === key) return;
        const previous = select.value;
        const items = rows.map(row => new Option(row.label, String(row.id)));
        if (placeholder !== null) items.unshift(new Option(placeholder, ''));
        select.replaceChildren(...items);
        if ([...select.options].some(item => item.value === previous)) select.value = previous;
        select.dataset.options = key;
    }

    function card(row, minimum) {
        const r = row.ringkasan, article = node('article', undefined, 'score-card');
        article.dataset.tingkat = row.tingkat;
        const heading = node('div', undefined, 'score-card-heading');
        const actions = node('div', undefined, 'score-card-actions');
        const rank = node('button', undefined, 'score-rank-trigger'), icon = node('i');
        rank.type = 'button'; rank.disabled = r.nilai_siap < minimum;
        rank.dataset.rankJadwal = String(row.jadwalId); rank.dataset.rankKelas = String(row.kelasId ?? '');
        rank.dataset.rankLabel = row.nama;
        rank.setAttribute('aria-haspopup', 'dialog'); rank.setAttribute('aria-controls', 'score-rank-dialog');
        rank.setAttribute('aria-label', 'Lihat peringkat ' + row.nama);
        icon.dataset.lucide = 'list-ordered'; icon.setAttribute('aria-hidden', 'true');
        rank.append(icon, node('span', 'Lihat peringkat'));
        actions.append(node('span', row.final ? 'Final' : 'Sementara', 'tag ' + (row.final ? 'teal-tag' : 'yellow-tag')), rank);
        heading.append(node('h3', row.nama), actions);
        const numbers = node('dl', undefined, 'score-numbers');
        for (const [key, label] of [['tertinggi','Tertinggi'],['rata_rata','Rata-rata'],['terendah','Terendah']]) {
            const item = node('div');
            item.append(node('dt', label), node('dd', r[key] === null ? '-' : scoreFmt.format(r[key])));
            numbers.append(item);
        }
        const readiness = node('div', undefined, 'score-ready');
        readiness.append(node('span', 'Nilai siap'), node('strong', fmt.format(r.nilai_siap) + ' / ' + fmt.format(r.peserta)));
        const progress = node('div', undefined, 'score-progress'), fill = node('span');
        progress.setAttribute('aria-hidden', 'true');
        fill.style.width = (r.peserta ? 100 * r.nilai_siap / r.peserta : 0) + '%';
        progress.append(fill);
        const followup = [];
        if (r.menunggu_koreksi) followup.push(fmt.format(r.menunggu_koreksi) + ' menunggu koreksi');
        if (r.menunggu_susulan) followup.push(fmt.format(r.menunggu_susulan) + ' susulan');
        if (r.belum_ada_nilai) followup.push(fmt.format(r.belum_ada_nilai) + ' belum ada nilai');
        const note = node('p', followup.join(' \u00b7 ') || (r.peserta ? 'Seluruh nilai siap' : 'Belum ada peserta'), 'score-card-note');
        article.append(heading, numbers, readiness, progress, note);
        if (r.nilai_siap > 0 && r.nilai_siap < minimum) article.append(node('p', 'Nilai siap kurang dari ' + minimum, 'score-card-note'));
        if (r.tuntas !== null) {
            article.append(node('p', percentFmt.format(r.tuntas * 100 / r.nilai_siap) + '% mencapai KKM ' + r.kkm, 'score-kkm'));
        }
        return article;
    }

    function clearChart() {
        chart?.destroy(); chart = null; chartKey = '';
        $('score-chart').setAttribute('aria-label', 'Sebaran nilai CBT');
    }

    const labelsOnBars = {
        id: 'nusaScoreBarLabels',
        afterDatasetsDraw(chart) {
            const {ctx, data, width} = chart;
            ctx.save();
            ctx.fillStyle = '#17344e'; ctx.font = (width >= 1300 ? '700 14px ' : '650 11px ') + '"Instrument Sans", "Segoe UI", sans-serif';
            ctx.textAlign = 'center'; ctx.textBaseline = 'bottom';
            data.datasets.forEach((dataset, index) => {
                if (!chart.isDatasetVisible(index)) return;
                chart.getDatasetMeta(index).data.forEach((bar, i) => {
                    if (dataset.data[i] > 0) ctx.fillText(fmt.format(dataset.data[i]), bar.x, bar.y - 3);
                });
            });
            ctx.restore();
        },
    };

    function renderChart(rows, ranges) {
        const series = rows.filter(row => row.ringkasan.sebaran !== null);
        const disabled = !window.Chart || !series.length;
        $('score-chart-area').hidden = disabled;
        $('score-chart-empty').hidden = !disabled;
        if (disabled) {
            clearChart();
            $('score-chart-empty').textContent = window.Chart ? 'Belum ada sebaran nilai yang dapat ditampilkan.' : 'Grafik tidak dapat dimuat.';
            return;
        }
        const dataset = series.map(row => ({
            label: row.nama, data: ranges.map(range => row.ringkasan.sebaran[range.id]),
            backgroundColor: colors[row.tingkat] || colors[8],
            borderRadius: 3, maxBarThickness: 54, barPercentage: .92,
            categoryPercentage: innerWidth >= 1300 ? .34 : innerWidth >= 900 ? .55 : .8,
        }));
        const data = {labels: ranges.map(range => range.label), datasets: dataset};
        const key = JSON.stringify(data);
        if (key === chartKey) return;
        $('score-chart').setAttribute('aria-label', 'Jumlah peserta per rentang nilai. ' + dataset.map(row => row.label + ': ' +
            ranges.map((range, i) => range.label + ' ' + fmt.format(row.data[i])).join(', ')).join('. '));
        if (chart) {
            chart.data = data; chart.update('none');
        } else {
            chart = new Chart($('score-chart'), {type: 'bar', data, plugins: [labelsOnBars], options: {
                responsive: true, maintainAspectRatio: false, animation: false,
                plugins: {legend: {position: 'top', align: 'start', labels: {boxWidth: 10, boxHeight: 10, padding: 10}}},
                scales: {
                    x: {grid: {display: false}, ticks: {maxRotation: 0, autoSkip: false, font: {size: innerWidth < 450 ? 10 : 13}}},
                    y: {beginAtZero: true, grace: '20%', grid: {color: '#dce6ee'}, ticks: {precision: 0, maxTicksLimit: 5}},
                },
            }});
        }
        chartKey = key;
    }

    function render() {
        if (!snapshot?.ujian) return;
        const perKelas = mode === 'kelas';
        const levels = snapshot.tingkat.map(item => ({...item, jadwalId: item.id, nama: gradeName(item.tingkat)}));
        options(level, levels.map(row => ({id: row.id, label: row.nama})));
        const selected = levels.find(row => String(row.id) === level.value) || levels[0];
        if (selected) level.value = String(selected.id);
        const classes = (selected?.kelas ?? []).map(row => ({...row, tingkat: selected.tingkat, final: selected.final, jadwalId: selected.id, kelasId: row.id}));
        options(kelas, classes.map(row => ({id: row.id, label: row.nama})), 'Semua kelas');
        $('score-level-control').hidden = !perKelas || levels.length < 2;
        $('score-class-control').hidden = !perKelas || classes.length < 2;
        const grid = $('score-groups'), groups = perKelas ? classes : levels;
        grid.dataset.scoreGrid = mode;
        const key = JSON.stringify([snapshot.ujian.id, groups, snapshot.minimal_nilai]);
        if (key !== groupKey) {
            const focus = grid.contains(document.activeElement) ? document.activeElement.dataset : null;
            grid.replaceChildren(...(groups.length ? groups.map(row => card(row, snapshot.minimal_nilai)) : [node('p', 'Belum ada peserta pada kelompok ini.', 'empty')]));
            if (focus?.rankJadwal) [...grid.querySelectorAll('[data-rank-jadwal]')].find(button =>
                button.dataset.rankJadwal === focus.rankJadwal && button.dataset.rankKelas === focus.rankKelas)?.focus({preventScroll: true});
            groupKey = key;
            window.lucide?.createIcons();
        }
        window.NusaExamRanking?.sync(snapshot.ujian.id);
        const single = classes.find(row => String(row.id) === kelas.value) || selected;
        renderChart(perKelas ? (single ? [single] : []) : levels, snapshot.rentang);
    }

    function clear(message = 'Memuat statistik nilai...', revoked = false) {
        window.NusaExamRanking?.reset();
        snapshot = null; groupKey = '';
        $('score-content').hidden = true; $('score-filters').hidden = true;
        $('score-empty').hidden = false; $('score-empty').textContent = message;
        $('score-groups').replaceChildren();
        $('score-subject').textContent = ''; $('score-slot').textContent = '';
        clearChart();
        if (revoked) {
            for (const select of [exam, level, kelas]) { select.replaceChildren(); select.disabled = true; }
        }
    }

    modes.forEach(button => button.addEventListener('click', () => {
        mode = button.dataset.scoreMode;
        modes.forEach(item => item.setAttribute('aria-pressed', String(item.dataset.scoreMode === mode)));
        render();
    }));
    level.addEventListener('change', () => { kelas.value = ''; render(); });
    kelas.addEventListener('change', render);
    $('score-groups').addEventListener('click', event => {
        const button = event.target.closest('[data-rank-jadwal]');
        if (button && snapshot?.ujian) window.NusaExamRanking?.open(snapshot.ujian.id, snapshot.ujian.nama, button);
    });

    window.NusaExamScores = {
        clear,
        update(next) {
            if (scope !== next.ujian?.id) { level.value = ''; kelas.value = ''; }
            scope = next.ujian?.id;
            options(exam, next.pilihan_ujian, 'Otomatis: ujian terakhir');
            if (!next.ujian) {
                clear('Belum ada jadwal ujian yang berakhir pada kegiatan ini.');
                return;
            }
            snapshot = next;
            $('score-empty').hidden = true;
            $('score-filters').hidden = false; $('score-content').hidden = false;
            $('score-subject').textContent = next.ujian.nama;
            $('score-slot').textContent = next.ujian.tanggal + ' \u00b7 ' + next.ujian.jam + (next.zona_waktu === 'Asia/Jakarta' ? ' WIB' : '');
            render();
        },
    };
})();
