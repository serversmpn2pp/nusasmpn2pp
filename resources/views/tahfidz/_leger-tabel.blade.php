<div class="tf-leger-meta">
    <strong>Nilai tertinggi per surah Juz 30</strong>
    <div class="tf-leger-legend">
        <span><span class="tf-leger-swatch" aria-hidden="true"></span> Masuk rapor</span>
        <span><span aria-hidden="true">&ndash;</span> Belum disetor</span>
    </div>
</div>
<div class="tf-leger-scroll" tabindex="0" role="region" aria-label="Tabel leger nilai Tahfidz">
    <table class="tf-leger-table">
        <thead>
            <tr>
                <th scope="col" class="tf-leger-no">{{ $perTingkat ? 'Peringkat' : 'No.' }}</th>
                <th scope="col" class="tf-leger-nama">Nama siswa</th>
                <th scope="col" class="tf-leger-kelas">Kelas</th>
                @if ($perTingkat)
                    <th scope="col" class="tf-leger-kelompok">Kelompok Tahfidz</th>
                @endif
                <th scope="col" class="tf-leger-target">Target</th>
                <th scope="col" class="tf-leger-akhir">Nilai akhir</th>
                <th scope="col" class="tf-leger-predikat">Predikat / status</th>
                @foreach ($surah as $item)
                    <th scope="col" class="tf-leger-surah">{{ $item->nama }} <small>{{ $item->nomor }}</small></th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($baris as $item)
                <tr>
                    <td @class(['tf-leger-no', 'tf-leger-peringkat-pertama' => $perTingkat && $item['peringkat'] === 1])>
                        @if (! $perTingkat){{ $loop->iteration }}@elseif ($item['peringkat'] !== null){{ $item['peringkat'] }}@else &ndash; @endif
                    </td>
                    <th scope="row" class="tf-leger-nama">{{ $item['anggota']->siswa->nama_lengkap }}</th>
                    <td class="tf-leger-kelas">{{ $item['kelas']?->nama ?? '-' }}</td>
                    @if ($perTingkat)
                        <td class="tf-leger-kelompok">
                            {{ $item['anggota']->kelompok->nama }}
                            @unless ($item['anggota']->kelompok->aktif)<small>Nonaktif</small>@endunless
                        </td>
                    @endif
                    <td class="tf-leger-target">
                        @if ($item['target'])
                            <strong>{{ $item['target']->target }} surah</strong>
                            <small>{{ $item['target']->mode === 'tetap' ? 'Tetap' : 'Bebas' }} &middot; {{ $item['target']->tanggal_rapor->format('d/m/Y') }}</small>
                        @else
                            &ndash;
                        @endif
                    </td>
                    <td class="tf-leger-akhir">
                        @if ($item['nilai_akhir'] !== null)
                            <strong>{{ number_format($item['nilai_akhir'], 2, ',', '') }}</strong>
                        @else
                            &ndash;
                        @endif
                    </td>
                    <td @class(['tf-leger-predikat', 'tf-leger-muted' => $item['predikat'] === null])>{{ $item['label_hasil'] }}</td>
                    @foreach ($surah as $dataSurah)
                        @php($setoran = $item['setoran_terbaik']->get($dataSurah->nomor))
                        @php($dipakai = $item['surah_rapor']->has($dataSurah->nomor))
                        <td @class(['tf-leger-surah', 'tf-leger-dipakai' => $dipakai, 'tf-leger-muted' => ! $setoran])>
                            @if ($setoran)
                                {{ $setoran->labelNilai() }}
                            @else
                                <span aria-hidden="true">&ndash;</span><span class="tf-kolektif-label">Belum disetor</span>
                            @endif
                            @if ($dipakai)<span class="tf-kolektif-label">Masuk rapor</span>@endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
