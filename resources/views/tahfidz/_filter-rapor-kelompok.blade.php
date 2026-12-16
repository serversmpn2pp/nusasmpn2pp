<form method="GET" action="{{ $aksi }}" class="feature-filter tf-filters tf-filter-kelompok-rapor">
    <div class="field">
        <label for="tf-rapor-kelompok">Kelompok Tahfidz</label>
        <select id="tf-rapor-kelompok" name="kelompok" class="select">
            @foreach ($kelompokList->groupBy('tahun_pelajaran_id') as $items)
                <optgroup label="{{ $items->first()->tahunPelajaran->nama }}">
                    @foreach ($items as $item)
                        <option value="{{ $item->id }}" @selected($kelompok->id === $item->id)>{{ $item->nama }}{{ $item->aktif ? '' : ' (nonaktif)' }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
    </div>
    <button class="button button-muted" type="submit">Tampilkan</button>
</form>
