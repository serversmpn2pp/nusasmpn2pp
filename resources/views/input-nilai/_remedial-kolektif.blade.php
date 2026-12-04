@if ($baris->isEmpty())
    <div class="panel panel-pad empty-state">Belum ada siswa aktif di kelas ini.</div>
@else
    @php
        $bolehSimpan = $baris->contains('boleh', true);
        $tanggalLama = old('tanggal_remedial', now()->toDateString());
        $alasanLama = old('alasan');
    @endphp
    <section class="panel remedial-section" aria-label="Remedial kolektif">
    @if ($bolehSimpan)
    <form method="POST" action="{{ $tujuanKolektif }}" data-remedial-kolektif>
        @csrf
        <div class="panel-pad">
            <h2>Remedial kolektif</h2>
            <div class="remedial-batch-fields">
                <div class="field">
                    <label for="tanggal_remedial_kolektif">Tanggal remedial</label>
                    <input id="tanggal_remedial_kolektif" name="tanggal_remedial" type="date" class="input" required min="{{ $tanggalMinimal }}"
                        max="{{ now()->toDateString() }}" value="{{ is_string($tanggalLama) ? $tanggalLama : '' }}" data-remedial-tanggal="{{ $tanggalMinimal }}">
                </div>
                <div class="field">
                    <label for="alasan_remedial_kolektif">Alasan bersama</label>
                    <textarea id="alasan_remedial_kolektif" name="alasan" class="input" rows="2" maxlength="500" required>{{ is_string($alasanLama) ? $alasanLama : '' }}</textarea>
                </div>
            </div>
            @if ($kolomRemedial === 'nilai_remedial_sts')
                <p class="help-text">Hanya baris yang diisi akan disimpan. Baris kosong tidak menghapus remedial lama.</p>
            @endif
        </div>
    @endif

        <div class="table-wrap" role="region" aria-label="Tabel remedial kolektif" tabindex="0">
            <table class="employee-table placement-table remedial-table remedial-batch-table">
                <thead><tr><th scope="col">Siswa</th><th scope="col">{{ $labelNilaiAwal ?? 'Nilai awal' }}</th><th scope="col">Remedial tersimpan</th><th scope="col">Nilai remedial baru</th><th scope="col">{{ $labelNilaiDipakai }}</th></tr></thead>
                <tbody>
                    @foreach ($baris as $row)
                        @php
                            $anggotaId = $row['anggota']->id;
                            $nama = $row['anggota']->siswa->nama_lengkap;
                            $hasil = $row['nilai'];
                            $field = "siswa.{$anggotaId}.nilai_remedial";
                            $nilaiLama = old($field);
                            $sidikLama = old("siswa.{$anggotaId}.sidik");
                            $pesan = $errors->first($field) ?: $errors->first("siswa.{$anggotaId}.sidik");
                        @endphp
                        <tr>
                            <td data-label="Siswa"><strong>{{ $nama }}</strong></td>
                            <td data-label="{{ $labelNilaiAwal ?? 'Nilai awal' }}">
                                {{ $angka($hasil?->nilai) }}
                                @if ($hasil?->nilai !== null)<span class="remedial-sumber">{{ $labelSumber($row['sumber']) }}</span>@endif
                            </td>
                            <td data-label="Remedial tersimpan">
                                {{ $angka($hasil?->{$kolomRemedial}) }}
                                @if (isset($tautanRiwayat) && $row['ada_riwayat'])
                                    <a class="remedial-riwayat-link" href="{{ $tautanRiwayat($anggotaId) }}"
                                        aria-label="Riwayat remedial {{ $nama }}" title="Riwayat remedial">
                                        <i data-lucide="history" aria-hidden="true"></i> Riwayat
                                    </a>
                                @endif
                            </td>
                            <td data-label="Nilai remedial baru">
                                @if ($row['boleh'])
                                    <input type="hidden" name="siswa[{{ $anggotaId }}][sidik]"
                                        value="{{ filled($nilaiLama) && is_string($sidikLama) && preg_match('/\A[0-9a-f]{64}\z/', $sidikLama) ? $sidikLama : $row['sidik'] }}">
                                    <label class="remedial-batch-label" aria-hidden="true" for="nilai-remedial-{{ $anggotaId }}">Nilai baru</label>
                                    <input id="nilai-remedial-{{ $anggotaId }}" name="siswa[{{ $anggotaId }}][nilai_remedial]" type="text" inputmode="decimal" enterkeyhint="next"
                                        class="input input-sm @if ($pesan) is-invalid @endif" maxlength="6" autocomplete="off" value="{{ is_scalar($nilaiLama) ? $nilaiLama : '' }}"
                                        pattern="(?:100(?:[.,]0{1,2})?|[0-9]{1,2}(?:[.,][0-9]{1,2})?)" title="Nilai 0 sampai 100 dengan maksimal dua desimal"
                                        aria-label="Nilai remedial {{ $nama }}" @if ($pesan) aria-invalid="true" aria-describedby="error-remedial-{{ $anggotaId }}" @endif
                                        data-remedial-kolektif-nilai data-nilai-awal="{{ $hasil->nilai }}" data-tanggal-awal="{{ $row['tanggal_awal'] }}">
                                @else
                                    <span class="help-text">{{ $konteks['alasan'] === null ? $row['alasan'] : 'Terkunci' }}</span>
                                @endif
                                @if ($pesan)<p id="error-remedial-{{ $anggotaId }}" class="error-text remedial-batch-error">{{ $pesan }}</p>@endif
                            </td>
                            <td data-label="{{ $labelNilaiDipakai }}"><strong>
                                @if ($row['boleh'])
                                    <output for="nilai-remedial-{{ $anggotaId }}" aria-live="off" data-tersimpan="{{ $angka($hasil->nilaiAkademik()) }}">{{ $angka($hasil->nilaiAkademik()) }}</output>
                                @else
                                    {{ $angka($hasil?->nilaiAkademik()) }}
                                @endif
                            </strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @if ($bolehSimpan)
        <div class="panel-pad remedial-batch-footer">
            <span class="help-text" role="status" data-remedial-jumlah>0 siswa diisi</span>
            <div class="actions">
                @if ($errors->any())
                    <a href="{{ $tujuanMuatUlang }}" class="button button-muted">
                        <i data-lucide="refresh-cw" aria-hidden="true"></i> Muat ulang tabel
                    </a>
                @endif
                <button type="submit" class="button button-primary" data-remedial-simpan>
                    <i data-lucide="save" aria-hidden="true"></i> Simpan kolektif
                </button>
            </div>
        </div>
    </form>
    @endif
    </section>
@endif
