<div class="field" data-status-masuk-manual hidden>
    <label>
        Status masuk
        <select name="status_masuk_manual" class="select" disabled>
            <option value="">Pilih status masuk</option>
            @foreach (\App\Models\AbsensiSiswa::STATUS_MASUK_MANUAL as $kode => $label)
                <option value="{{ $kode }}" @selected(old('status_masuk_manual', $absensi?->hadirManualTanpaJam() ? $absensi->status_masuk : null) === $kode)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <p class="help-text" data-info-poin-manual>
        @if (is_array($absensi?->aturan_poin_hadir_manual))
            Poin mengikuti aturan yang tersimpan untuk presensi ini.
        @else
            Tepat waktu: {{ $aturanHadirManual['poin'] }} poin &middot; Terlambat: {{ $aturanHadirManual['poin_terlambat'] }} poin.
        @endif
    </p>
    @error('status_masuk_manual')<p class="error-text">{{ $message }}</p>@enderror
</div>
