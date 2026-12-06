(() => {
    'use strict';
    const dialog = document.getElementById('hasil-nilai-dialog');
    const siswa = JSON.parse(document.getElementById('hasil-nilai-data').textContent);
    const format = new Intl.NumberFormat('id-ID', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const body = document.getElementById('hasil-nilai-rows');
    const angka = siswa.map(item => item.nilai);
    const batas = {tertinggi: Math.max(...angka), terendah: Math.min(...angka)};

    document.querySelectorAll('[data-nilai-detail]').forEach(button => button.addEventListener('click', () => {
        const filter = button.dataset.nilaiDetail;
        const baris = siswa.filter(item => filter in batas ? item.nilai === batas[filter] : item.rentang === filter)
            .sort((a, b) => b.nilai - a.nilai || a.nama.localeCompare(b.nama, 'id'));
        document.getElementById('hasil-nilai-title').textContent = button.dataset.label;
        document.getElementById('hasil-nilai-count').textContent = baris.length + ' peserta';
        body.replaceChildren(...baris.map(item => {
            const row = document.createElement('tr');
            for (const value of [item.nama, item.kelas, format.format(item.nilai), item.status]) {
                const cell = document.createElement('td');
                cell.textContent = value;
                row.append(cell);
            }
            return row;
        }));
        dialog.showModal();
    }));

    document.getElementById('hasil-nilai-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const box = dialog.getBoundingClientRect();
        if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) dialog.close();
    });
    dialog.addEventListener('close', () => { if (!dialog.open) body.replaceChildren(); });
})();
