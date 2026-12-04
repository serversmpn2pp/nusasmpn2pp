@push('scripts')
    <script>
        (() => {
            const format = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const previewNilai = (field, cadangan) => {
                const isi = field.value.trim();
                if (isi === '') return cadangan;
                const nilai = Number(isi.replace(',', '.'));
                if (!field.validity.valid || !Number.isFinite(nilai) || nilai < 0 || nilai > 100) return '-';
                return format.format(Math.max(Number(field.dataset.nilaiAwal), nilai));
            };
            const input = document.querySelector('#nilai_remedial');
            const preview = document.querySelector('[data-remedial-preview]');
            if (input && preview) {
                const refresh = () => preview.value = previewNilai(input, format.format(Number(input.dataset.nilaiAwal)));
                input.addEventListener('input', refresh);
                refresh();
            }

            const kolektif = document.querySelector('[data-remedial-kolektif]');
            if (!kolektif) return;
            const tanggal = kolektif.querySelector('[data-remedial-tanggal]');
            const aksi = kolektif.querySelector('[data-remedial-simpan]');
            const status = kolektif.querySelector('[data-remedial-jumlah]');
            const kolom = [...kolektif.querySelectorAll('[data-remedial-kolektif-nilai]')].map(field => ({
                field, output: field.closest('tr').querySelector('output'),
            }));
            let jumlah = 0;
            let mengirim = false;
            const refresh = () => {
                let palingAwal = tanggal.dataset.remedialTanggal;
                jumlah = 0;
                for (const { field, output } of kolom) {
                    output.value = previewNilai(field, output.dataset.tersimpan);
                    if (field.value.trim() !== '') {
                        jumlah++;
                        if (field.dataset.tanggalAwal > palingAwal) palingAwal = field.dataset.tanggalAwal;
                    }
                }
                tanggal.min = palingAwal;
                status.textContent = `${jumlah} siswa diisi`;
                aksi.disabled = jumlah === 0;
            };
            kolom.forEach(({ field }, i) => {
                field.addEventListener('input', refresh);
                field.addEventListener('keydown', (event) => {
                    if (event.key !== 'Enter' || event.isComposing) return;
                    event.preventDefault();
                    kolom[i + (event.shiftKey ? -1 : 1)]?.field.focus();
                });
            });
            kolektif.addEventListener('submit', () => { mengirim = true; });
            window.addEventListener('beforeunload', (event) => {
                if (mengirim || jumlah === 0) return;
                event.preventDefault();
                event.returnValue = '';
            });
            window.addEventListener('pageshow', () => { mengirim = false; refresh(); });
            refresh();
        })();
    </script>
@endpush
