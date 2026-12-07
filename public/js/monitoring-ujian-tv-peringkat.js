(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    const dialog = $('score-rank-dialog'), grid = $('score-groups');
    const table = $('score-rank-table'), footer = $('score-rank-footer');
    const fmt = new Intl.NumberFormat('id-ID');
    const scoreFmt = new Intl.NumberFormat('id-ID', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    let context = null, pending = null;

    function buttonForContext() {
        return context && [...grid.querySelectorAll('[data-rank-jadwal]')].find(button =>
            button.dataset.rankJadwal === context.jadwal && button.dataset.rankKelas === context.kelas && !button.disabled);
    }

    function clearRows() {
        table.hidden = true;
        footer.hidden = true;
        $('score-rank-top').replaceChildren();
        $('score-rank-bottom').replaceChildren();
        $('score-rank-gap').hidden = true;
        $('score-rank-gap-label').textContent = '';
        $('score-rank-ready').textContent = '';
        $('score-rank-status').textContent = '';
    }

    function state(message, {login = false, retry = false} = {}) {
        $('score-rank-state').hidden = false;
        $('score-rank-message').textContent = message;
        $('score-rank-sign-in').hidden = !login;
        $('score-rank-retry').hidden = !retry;
    }

    function reset() {
        pending?.abort();
        pending = null;
        context = null;
        clearRows();
        state('');
        $('score-rank-context').textContent = '';
        if (dialog.open) dialog.close();
        document.body.classList.remove('score-ranking-open');
    }

    function close() {
        const button = buttonForContext();
        reset();
        button?.focus({preventScroll: true});
    }

    function group(id, entries, label) {
        const section = $(id);
        section.hidden = !entries.length;
        if (!entries.length) return;
        const header = document.createElement('th');
        header.scope = 'rowgroup';
        header.colSpan = 4;
        header.className = 'score-rank-band';
        header.textContent = fmt.format(entries.length) + ' ' + label;
        section.insertRow().append(header);
        for (const entry of entries) {
            const row = section.insertRow();
            row.dataset.rankRow = '';
            row.insertCell().textContent = fmt.format(entry.urutan);
            const person = row.insertCell();
            person.className = 'score-rank-student';
            person.textContent = entry.nama;
            const inlineClass = document.createElement('span');
            inlineClass.className = 'score-rank-class-inline';
            inlineClass.textContent = entry.kelas;
            person.append(inlineClass);
            const kelas = row.insertCell();
            kelas.className = 'score-rank-class';
            kelas.textContent = entry.kelas;
            const score = row.insertCell();
            score.className = 'score-rank-value';
            score.textContent = scoreFmt.format(entry.nilai);
            if (entry.seri) {
                const tie = document.createElement('span');
                tie.className = 'score-rank-tie';
                tie.textContent = 'Seri';
                score.append(tie);
            }
        }
    }

    function render(data) {
        if (!data.teratas.length) {
            state('Peringkat belum tersedia. Diperlukan minimal ' + fmt.format(data.minimal_nilai) + ' nilai siap.');
            return;
        }
        $('score-rank-state').hidden = true;
        group('score-rank-top', data.teratas, 'teratas');
        group('score-rank-bottom', data.terbawah, 'terbawah');
        $('score-rank-gap').hidden = data.dilewati === 0;
        if (data.dilewati) $('score-rank-gap-label').textContent = fmt.format(data.dilewati) + ' siswa di tengah tidak ditampilkan';
        const summary = [fmt.format(data.nilai_siap) + ' nilai siap'];
        if (data.menunggu_koreksi) summary.push(fmt.format(data.menunggu_koreksi) + ' menunggu koreksi');
        if (data.menunggu_susulan) summary.push(fmt.format(data.menunggu_susulan) + ' menunggu susulan');
        $('score-rank-ready').textContent = summary.join(' \u00b7 ');
        $('score-rank-status').textContent = data.final ? 'Final' : 'Sementara';
        $('score-rank-status').className = 'tag ' + (data.final ? 'teal-tag' : 'yellow-tag');
        table.hidden = false;
        footer.hidden = false;
    }

    async function load() {
        if (!context || !dialog.open || pending) return;
        clearRows();
        state('Memuat peringkat nilai...');
        const request = new AbortController();
        pending = request;
        const url = new URL(dialog.dataset.endpoint, location.href);
        url.searchParams.set('ujian_nilai', context.slot);
        url.searchParams.set('jadwal_id', context.jadwal);
        if (context.kelas) url.searchParams.set('kelas_id', context.kelas);
        const timeout = setTimeout(() => request.abort(), 8000);
        try {
            const response = await fetch(url, {
                headers: {Accept: 'application/json'}, credentials: 'same-origin', cache: 'no-store',
                redirect: 'manual', signal: request.signal,
            });
            if (pending !== request || !dialog.open) return;
            if (response.type === 'opaqueredirect') {
                state('Periksa sesi akun NUSA, lalu coba lagi.', {login: true, retry: true});
                return;
            }
            if (response.status === 401) {
                const error = await response.json();
                if (pending !== request || !dialog.open) return;
                if (error.pesan) state(error.pesan);
                else state('Masuk dengan akun yang berizin untuk melihat peringkat.', {login: true, retry: true});
                return;
            }
            if (response.status === 403) {
                state('Akun ini tidak berizin melihat peringkat pada cakupan yang dipilih.');
                return;
            }
            if (response.status === 404 || response.status === 422) {
                state('Peringkat tidak tersedia untuk jadwal ini.');
                return;
            }
            if (!response.ok) throw new Error('Peringkat tidak dapat dimuat');
            const data = await response.json();
            if (pending !== request || !dialog.open) return;
            if (!Array.isArray(data.teratas) || !Array.isArray(data.terbawah)) throw new Error('Data peringkat tidak valid');
            render(data);
        } catch (_) {
            if (pending === request && dialog.open) {
                state('Peringkat belum dapat dimuat. Periksa koneksi dan coba lagi.', {retry: true});
            }
        } finally {
            clearTimeout(timeout);
            if (pending === request) pending = null;
        }
    }

    $('score-rank-close').addEventListener('click', close);
    $('score-rank-retry').addEventListener('click', load);
    dialog.addEventListener('cancel', event => { event.preventDefault(); close(); });
    dialog.addEventListener('close', () => { if (!dialog.open && context) close(); });
    dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const box = dialog.getBoundingClientRect();
        if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) close();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && (pending || !table.hidden)) reset();
    });
    window.addEventListener('pagehide', reset);
    window.addEventListener('offline', reset);

    window.NusaExamRanking = {
        reset,
        sync(slot) {
            if (context && (context.slot !== slot || !buttonForContext())) reset();
        },
        open(slot, subject, button) {
            if (dialog.open || button.disabled) return;
            context = {slot, jadwal: button.dataset.rankJadwal, kelas: button.dataset.rankKelas};
            $('score-rank-context').textContent = subject + ' \u00b7 ' + button.dataset.rankLabel;
            dialog.showModal();
            document.body.classList.add('score-ranking-open');
            load();
        },
    };
})();
