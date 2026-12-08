(() => {
    const filters = document.querySelector('[data-tf-batch-filter]');
    const surahCount = filters?.querySelector('[data-tf-surah-count]');
    if (filters && surahCount) {
        const choices = [...filters.querySelectorAll('input[name="surah[]"]')];
        const allSurah = filters.querySelector('[data-tf-surah-all]');
        const syncSurah = () => {
            const chosen = choices.filter(choice => choice.checked).length;
            surahCount.textContent = chosen + '/' + choices.length;
            if (allSurah) {
                allSurah.checked = choices.length > 0 && chosen === choices.length;
                allSurah.indeterminate = chosen > 0 && chosen < choices.length;
            }
        };
        if (allSurah && choices.length > 0) {
            allSurah.closest('[data-tf-surah-all-row]').hidden = false;
            allSurah.addEventListener('change', () => {
                choices.forEach(choice => { choice.checked = allSurah.checked; });
                syncSurah();
            });
        }
        filters.addEventListener('change', syncSurah);
        window.addEventListener('pageshow', syncSurah);
        syncSurah();
    }

    const form = document.querySelector('[data-tf-batch-form]');
    if (!form) return;
    const scroll = form.querySelector('.tf-kolektif-scroll');
    const corner = scroll.querySelector('thead th');
    if (window.ResizeObserver) {
        new ResizeObserver(() => {
            scroll.style.scrollPaddingBlockStart = `${corner.offsetHeight}px`;
            scroll.style.scrollPaddingInlineStart = `${corner.offsetWidth}px`;
        }).observe(corner);
    }
    const cells = [...form.querySelectorAll('[data-tf-batch-cell]')];
    const save = form.querySelector('[data-tf-batch-save]');
    const count = form.querySelector('[data-tf-batch-count]');
    const koreksi = form.dataset.tfMode === 'koreksi';
    let saving = false;

    function berubah(cell) {
        const raw = cell.value.trim().replace(',', '.');
        return raw !== '' && (!koreksi || Number(raw) !== Number(cell.dataset.tfNilaiAwal));
    }

    function refresh() {
        const filled = cells.filter(berubah).length;
        if (koreksi) cells.forEach(cell => cell.classList.toggle('is-edited', berubah(cell)));
        count.textContent = filled + (koreksi ? ' nilai diubah' : ' setoran baru');
        save.disabled = saving || filled === 0;
    }

    function validate(cell) {
        const raw = cell.value.trim().replace(',', '.');
        const valid = raw === '' || (/^\d{1,3}(?:\.\d{1,2})?$/.test(raw) && Number(raw) <= 100);
        cell.setCustomValidity(valid ? '' : 'Masukkan nilai 0-100 dengan maksimal dua angka desimal.');
    }

    form.addEventListener('input', event => {
        if (!event.target.matches('[data-tf-batch-cell]')) return;
        validate(event.target);
        refresh();
    });
    form.addEventListener('submit', event => {
        if (saving) {
            event.preventDefault();
            return;
        }
        cells.forEach(validate);
        if (!form.reportValidity() || !cells.some(berubah)) {
            event.preventDefault();
            return;
        }
        saving = true;
        save.disabled = true;
        count.textContent = koreksi ? 'Menyimpan koreksi...' : 'Menyimpan setoran...';
    });
    form.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.isComposing || !event.target.matches('[data-tf-batch-cell]')) return;
        event.preventDefault();
        const index = cells.indexOf(event.target);
        const target = cells[index + (event.shiftKey ? -1 : 1)];
        if (target) {
            target.focus();
            target.select();
        }
    });
    document.querySelector('[data-tf-meeting-close]')?.addEventListener('submit', event => {
        const filled = cells.find(berubah);
        if (filled) {
            event.preventDefault();
            event.stopImmediatePropagation();
            window.alert('Masih ada nilai yang belum disimpan. Simpan nilai terlebih dahulu.');
            filled.focus();
        }
    }, true);
    window.addEventListener('beforeunload', event => {
        if (!saving && cells.some(berubah)) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    window.addEventListener('pageshow', () => {
        saving = false;
        cells.forEach(validate);
        refresh();
    });
    cells.forEach(validate);
    refresh();
})();
