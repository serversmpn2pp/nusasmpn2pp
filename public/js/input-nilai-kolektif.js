(() => {
    const context = document.querySelector('[data-bulk-context]');
    context?.addEventListener('change', event => {
        const name = event.target.name;
        if (name === 'tahun_pelajaran_id') context.elements.kelas_id.value = '';
        if (name === 'tahun_pelajaran_id' || name === 'kelas_id') context.elements.guru_mata_pelajaran_id.value = '';
        const lewati = name === 'urut_tanggal' ? [] : [...context.querySelectorAll('[data-bulk-selected]'), context.elements.urut_tanggal];
        lewati.forEach(input => { input.disabled = true; });
        context.requestSubmit();
        lewati.forEach(input => { input.disabled = false; });
    });

    const form = document.querySelector('[data-bulk-form]');
    if (!form) return;
    pasangLayarPenuh(form.closest('[data-bulk-workspace]'));
    const scroll = form.querySelector('.bulk-grade-scroll');
    const corner = scroll.querySelector('thead th');
    if (window.ResizeObserver) {
        new ResizeObserver(() => {
            scroll.style.scrollPaddingBlockStart = `${corner.offsetHeight}px`;
            scroll.style.scrollPaddingInlineStart = `${corner.offsetWidth}px`;
        }).observe(corner);
    }

    const save = form.querySelector('[data-bulk-save]');
    const status = form.querySelector('[data-bulk-status]');
    const error = form.querySelector('[data-bulk-error]');
    const publication = document.querySelector('[data-bulk-publication]');
    const numeric = form.dataset.skala === 'angka';
    const dirty = new Set();
    let saving = false;
    let success = '';

    function canonical(raw) {
        const text = raw.trim();
        if (!text) return '';
        if (!numeric) return text;
        const number = text.replace(',', '.');
        return /^\d{1,3}(?:\.\d{1,2})?$/.test(number) && Number(number) <= 100
            ? Number(number).toFixed(2)
            : text;
    }

    const reasonFor = cell => cell.dataset.asesmenKelas
        ? cell.closest('td').querySelector('[data-bulk-manual-reason]') : null;

    function track(cell) {
        const reason = reasonFor(cell);
        const changed = canonical(cell.value) !== cell.dataset.nilaiAwal
            || (reason && reason.value.trim() !== reason.dataset.catatanAwal.trim());
        if (changed) dirty.add(cell);
        else dirty.delete(cell);
        cell.toggleAttribute('data-changed', changed);
    }

    function refresh() {
        save.disabled = saving || dirty.size === 0;
        form.toggleAttribute('data-bulk-values-pending', saving || dirty.size > 0);
        status.textContent = [
            saving ? 'Menyimpan...' : success,
            dirty.size ? `${dirty.size} nilai belum disimpan.` : '',
        ].filter(Boolean).join(' ');
    }

    function markError(cell, message = '') {
        const label = document.getElementById(cell.getAttribute('aria-describedby'));
        label.textContent = message;
        label.hidden = !message;
        if (message) cell.setAttribute('aria-invalid', 'true');
        else cell.removeAttribute('aria-invalid');
        cell.classList.toggle('is-invalid', Boolean(message));
    }

    function showError(message) {
        error.textContent = message;
        error.hidden = !message;
    }

    form.addEventListener('input', event => {
        const cell = event.target.closest('[data-bulk-cell]')
            ?? event.target.closest('[data-bulk-manual-reason]')?.closest('td').querySelector('[data-bulk-cell]');
        if (!cell) return;
        track(cell);
        markError(cell);
        if (!saving) success = '';
        refresh();
    });
    form.addEventListener('keydown', event => {
        const cell = event.target.closest('input[data-bulk-cell]');
        if (!cell || event.key !== 'Enter' || event.isComposing) return;
        event.preventDefault();
        const row = cell.closest('tr');
        const direction = event.shiftKey ? 'previousElementSibling' : 'nextElementSibling';
        for (let next = row[direction]; next; next = next[direction]) {
            const target = next.querySelector(`[data-komponen="${cell.dataset.komponen}"]`);
            if (target) { target.focus(); break; }
        }
    });
    window.addEventListener('beforeunload', event => {
        if (!dirty.size && !saving) return;
        event.preventDefault();
        event.returnValue = '';
    });
    document.querySelector('[data-bulk-export]')?.addEventListener('click', event => {
        if ((dirty.size || saving) && !window.confirm('Ada perubahan yang belum tersimpan. Ekspor hanya nilai yang sudah tersimpan?')) {
            event.preventDefault();
        }
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!dirty.size || saving) return;
        const batch = [...dirty].map(cell => {
            const reason = reasonFor(cell);
            return { cell, value: cell.value.trim(), reason, note: reason?.value.trim() };
        });
        batch.forEach(({ cell }) => markError(cell));
        showError('');
        const withoutReason = batch.find(({ cell, value, reason, note }) => reason && !note && (value || cell.dataset.nilaiAwal));
        if (withoutReason) {
            markError(withoutReason.cell, 'Isi alasan ujian manual untuk siswa ini.');
            showError('Belum ada nilai disimpan. Periksa sel yang ditandai.');
            withoutReason.reason.focus();
            return;
        }
        saving = true;
        success = '';
        refresh();
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.elements._token.value,
                },
                body: JSON.stringify({
                    guru_mata_pelajaran_id: form.dataset.penugasan,
                    semester: form.dataset.semester,
                    perubahan: batch.map(({ cell, value, reason, note }) => ({
                        komponen_nilai_id: cell.dataset.komponen,
                        siswa_id: cell.dataset.siswa,
                        nilai: value === '' ? null : value,
                        nilai_awal: cell.dataset.nilaiAwal === '' ? null : cell.dataset.nilaiAwal,
                        ...(reason ? {
                            asesmen_kelas_id: cell.dataset.asesmenKelas,
                            alasan_ujian_manual: note || null,
                            alasan_ujian_manual_awal: reason.dataset.catatanAwal || null,
                        } : {}),
                    })),
                }),
            });
            if (response.status === 419 || response.redirected) {
                showError('Sesi telah berakhir. Masuk kembali sebelum menyimpan.');
                return;
            }
            const payload = await response.json();
            if (!response.ok) {
                let first;
                let otherMessage;
                Object.entries(payload.errors ?? {}).forEach(([key, messages]) => {
                    const index = key.match(/^(?:sel|perubahan)\.(\d+)(?:\.|$)/)?.[1];
                    const cell = batch[index]?.cell;
                    if (cell) {
                        markError(cell, messages[0]);
                        first ??= cell;
                    } else {
                        otherMessage ??= messages[0];
                    }
                });
                showError(otherMessage || (first ? 'Belum ada nilai disimpan. Periksa sel yang ditandai.' : 'Nilai tidak dapat disimpan.'));
                first?.focus();
                return;
            }
            batch.forEach(({ cell, value, reason, note }) => {
                const saved = canonical(value);
                if (cell.value.trim() === value) cell.value = numeric ? saved.replace('.', ',') : saved;
                cell.dataset.nilaiAwal = saved;
                if (reason) {
                    const savedNote = saved === '' ? '' : note;
                    if (reason.value.trim() === note) reason.value = savedNote;
                    reason.dataset.catatanAwal = savedNote;
                }
                track(cell);
            });
            if (payload.jumlah > 0) {
                publication.textContent = 'Draf';
                publication.classList.replace('badge-active', 'badge-warning');
            }
            success = payload.message;
        } catch {
            showError('Penyimpanan tidak dapat dikonfirmasi. Periksa koneksi sebelum mencoba lagi.');
        } finally {
            saving = false;
            refresh();
        }
    });

    function pasangLayarPenuh(workspace) {
        const toggle = workspace.querySelector('[data-bulk-fullscreen-toggle]');
        const buka = toggle.querySelector('[data-bulk-expand-label]');
        const tutup = toggle.querySelector('[data-bulk-exit-label]');
        const konten = workspace.closest('.app-content');
        const latar = [];
        let posisi;
        let berpindah = false;

        function tampilkan(mode) {
            if (workspace.dataset.bulkFullscreen === mode) return;
            if (mode) {
                // Keep the original table in place; make controls outside it unfocusable.
                for (let bagian = workspace; bagian !== document.body; bagian = bagian.parentElement) {
                    for (const saudara of bagian.parentElement.children) {
                        if (saudara !== bagian && !saudara.inert) {
                            saudara.inert = true;
                            latar.push(saudara);
                        }
                    }
                }
                workspace.dataset.bulkFullscreen = mode;
                workspace.setAttribute('role', 'dialog');
                workspace.setAttribute('aria-modal', 'true');
            } else {
                delete workspace.dataset.bulkFullscreen;
                workspace.removeAttribute('role');
                workspace.removeAttribute('aria-modal');
                latar.splice(0).forEach(element => { element.inert = false; });
                if (posisi) {
                    if (konten) konten.scrollTop = posisi.konten;
                    window.scrollTo(0, posisi.halaman);
                    posisi = null;
                }
            }
            buka.hidden = !!mode;
            tutup.hidden = !mode;
            toggle.title = mode ? 'Keluar layar penuh' : 'Layar penuh';
            toggle.focus({preventScroll: true});
        }

        toggle.hidden = false;
        toggle.addEventListener('click', async () => {
            if (berpindah) return;
            berpindah = true;
            try {
                if (document.fullscreenElement === workspace) {
                    await document.exitFullscreen().catch(() => {});
                } else if (workspace.dataset.bulkFullscreen) {
                    tampilkan(undefined);
                } else {
                    posisi = {konten: konten?.scrollTop, halaman: window.scrollY};
                    if (document.fullscreenEnabled && workspace.requestFullscreen) {
                        try {
                            await workspace.requestFullscreen();
                            return;
                        } catch {
                            // Embedded or restricted browsers can still fill the current viewport.
                        }
                    }
                    tampilkan('viewport');
                }
            } finally {
                berpindah = false;
            }
        });
        document.addEventListener('fullscreenchange', () => {
            if (document.fullscreenElement === workspace) tampilkan('native');
            else if (workspace.dataset.bulkFullscreen === 'native') tampilkan(undefined);
        });
        workspace.addEventListener('keydown', event => {
            if (!workspace.dataset.bulkFullscreen) return;
            event.stopPropagation();
            if (event.key === 'Escape' && !event.defaultPrevented) {
                event.preventDefault();
                toggle.click();
            }
        });
    }
})();
