(() => {
    const buka = document.querySelector('[data-bulk-order-open]');
    const dialog = document.querySelector('[data-bulk-order-dialog]');
    if (!buka || !dialog || typeof dialog.showModal !== 'function') return;

    const form = dialog.querySelector('[data-bulk-order-form]');
    const simpan = form.querySelector('[data-bulk-order-save]');
    const status = form.querySelector('[data-bulk-order-status]');
    const daftar = [...form.querySelectorAll('[data-bulk-order-list]')];
    const awal = daftar.map(grup => [...grup.children]);
    const sidik = () => [...form.querySelectorAll('input[name="urutan[]"]')].map(input => input.value).join(',');
    const urutanAwal = sidik();
    let mengirim = false;
    let diseret;
    let ditandai;

    function refresh() {
        daftar.forEach(grup => [...grup.children].forEach((item, index) => {
            item.querySelector('[data-bulk-order-move="kiri"]').disabled = index === 0;
            item.querySelector('[data-bulk-order-move="kanan"]').disabled = index === grup.children.length - 1;
        }));
        simpan.disabled = mengirim || sidik() === urutanAwal;
    }

    function selesaiGeser(item, tombol) {
        refresh();
        const posisi = [...item.parentElement.children].indexOf(item) + 1;
        status.textContent = `${item.querySelector('[data-bulk-order-name]').textContent} di posisi ${posisi}.`;
        item.scrollIntoView({block: 'nearest', inline: 'nearest'});
        if (tombol) {
            const fokus = tombol.disabled ? item.querySelector('[data-bulk-order-move]:not(:disabled)') : tombol;
            fokus?.focus({preventScroll: true});
        }
    }

    function hapusTanda() {
        ditandai?.classList.remove('is-before', 'is-after');
        ditandai = null;
    }

    function berhentiSeret() {
        hapusTanda();
        diseret?.classList.remove('is-dragging');
        diseret = null;
    }

    buka.hidden = false;
    buka.addEventListener('click', () => {
        if (document.querySelector('[data-bulk-values-pending]')) {
            window.alert('Masih ada nilai yang belum disimpan. Simpan nilai sebelum mengatur urutan.');
            return;
        }
        dialog.showModal();
    });
    dialog.addEventListener('click', event => {
        if (mengirim) return;
        if (event.target.closest('[data-bulk-order-close]')) {
            dialog.close();
            return;
        }
        const tombol = event.target.closest('[data-bulk-order-move]');
        if (!tombol) return;
        const item = tombol.closest('[data-bulk-order-item]');
        if (tombol.dataset.bulkOrderMove === 'kiri') item.previousElementSibling?.before(item);
        else item.nextElementSibling?.after(item);
        selesaiGeser(item, tombol);
    });
    dialog.addEventListener('dragstart', event => {
        const grip = event.target.closest('[data-bulk-order-grip]');
        if (!grip || mengirim) return;
        diseret = grip.closest('[data-bulk-order-item]');
        diseret.classList.add('is-dragging');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', diseret.querySelector('input').value);
    });
    dialog.addEventListener('dragover', event => {
        if (!diseret) return;
        hapusTanda();
        const target = event.target.closest('[data-bulk-order-item]');
        if (!target || target === diseret || target.parentElement !== diseret.parentElement) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        const batas = target.getBoundingClientRect();
        target.classList.add(event.clientX < batas.left + batas.width / 2 ? 'is-before' : 'is-after');
        ditandai = target;
    });
    dialog.addEventListener('drop', event => {
        if (!diseret || !ditandai || !ditandai.contains(event.target)) return;
        event.preventDefault();
        const item = diseret;
        if (ditandai.classList.contains('is-before')) ditandai.before(item);
        else ditandai.after(item);
        berhentiSeret();
        selesaiGeser(item);
    });
    dialog.addEventListener('dragend', berhentiSeret);
    dialog.addEventListener('cancel', event => { if (mengirim) event.preventDefault(); });
    dialog.addEventListener('close', () => {
        awal.forEach((items, index) => daftar[index].append(...items));
        berhentiSeret();
        status.textContent = '';
        refresh();
        buka.focus();
    });
    form.addEventListener('submit', event => {
        if (mengirim || sidik() === urutanAwal) {
            event.preventDefault();
            return;
        }
        mengirim = true;
        refresh();
    });
    window.addEventListener('beforeunload', event => {
        if (!dialog.open || mengirim || sidik() === urutanAwal) return;
        event.preventDefault();
        event.returnValue = '';
    });
    window.addEventListener('pageshow', () => { mengirim = false; refresh(); });
    refresh();
})();
