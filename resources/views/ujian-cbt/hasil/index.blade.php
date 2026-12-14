@extends('layouts.app')
@section('admin-module', 'ujian-asesmen')

@section('title', 'Rekap Hasil CBT - NUSA')

@section('content')
    <style>
        .hasil-filter-grid {
            display: grid;
            grid-template-columns: minmax(170px, .8fr) minmax(170px, .8fr) minmax(190px, .8fr) auto;
            gap: 12px;
            align-items: end;
        }

        .hasil-score {
            display: grid;
            gap: 2px;
            min-width: 110px;
        }

        .hasil-score strong {
            color: var(--primary-dark);
            font-size: 1.35rem;
            font-weight: 950;
            line-height: 1;
        }

        .hasil-score span,
        .hasil-meta {
            color: var(--muted);
            font-size: .82rem;
            font-weight: 760;
        }

        .hasil-meta {
            display: grid;
            gap: 2px;
        }

        .hasil-progress {
            display: grid;
            gap: 6px;
            min-width: 150px;
        }

        .hasil-progress-track {
            height: 9px;
            overflow: hidden;
            border-radius: 999px;
            background: #e5e7eb;
        }

        .hasil-progress-fill {
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, var(--primary), #1f78b4);
        }

        .hasil-table td {
            vertical-align: top;
        }

        .hasil-export {
            display: flex;
            gap: 18px;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 24px;
            border-left: 4px solid var(--primary);
        }

        .hasil-export-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .hasil-live-alert {
            display: flex;
            gap: 18px;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 24px;
            padding: 16px 18px;
            border: 1px solid #e3bd35;
            border-left: 4px solid #d9a900;
            border-radius: 8px;
            background: #fff9df;
            color: #5f4b00;
        }

        .hasil-live-alert p {
            margin: 4px 0 0;
            color: #6b5a1b;
        }

        @media (max-width: 1100px) {
            .hasil-filter-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 680px) {
            .hasil-filter-grid {
                grid-template-columns: 1fr;
            }

            .hasil-export {
                align-items: stretch;
                flex-direction: column;
            }

            .hasil-live-alert {
                align-items: stretch;
                flex-direction: column;
            }

            .hasil-export-actions {
                display: grid;
                grid-template-columns: 1fr;
            }
        }
    </style>

    @php
        $statusLabel = [
            'semua' => 'Semua hasil',
            'tuntas' => 'Tuntas',
            'belum_tuntas' => 'Belum tuntas',
            'perlu_koreksi_otomatis' => 'Perlu koreksi otomatis',
            'perlu_koreksi_manual' => 'Perlu koreksi manual',
            'belum_mengikuti' => 'Belum mengikuti ujian',
            'belum_selesai' => 'Belum selesai',
        ];
        $formatAngka = fn ($nilai, $desimal = 2) => number_format((float) $nilai, $desimal, ',', '.');
        $kegiatanTerpusat = $ujianCbt->jadwalUjianCbt->first()?->kegiatanUjianCbt;
        $ringkasanNilai = $statistikNilai['ringkasan'] ?? null;
    @endphp

    <div class="page-header">
        <div>
            <p class="eyebrow">{{ $hasilTka ? 'Tes Kemampuan Akademik' : 'CBT' }}</p>
            <h1 class="page-title">Rekap hasil CBT</h1>
        </div>

        <div class="actions">
            <a href="{{ route('ujian-cbt.hasil.analisis-soal', $ujianCbt) }}" class="button button-muted">Analisis soal</a>
            @if ($ujianCbt->dapatDikelolaOleh(auth()->user()))
                @if (! $finalisasiHasil || $finalisasiHasil['status'] === 'draf')
                    <form action="{{ route('ujian-cbt.koreksi-otomatis.store', $ujianCbt) }}" method="POST" onsubmit="return confirm('Jalankan koreksi otomatis untuk jawaban objektif pada paket ini?')">
                        @csrf
                        <button type="submit" class="button button-dark">Koreksi otomatis</button>
                    </form>
                    <a href="{{ route('ujian-cbt.koreksi-manual.index', $ujianCbt) }}" class="button button-muted">Koreksi manual</a>
                @elseif ($finalisasiHasil['kesiapan']['perlu_koreksi_manual'] > 0)
                    <a href="{{ route('ujian-cbt.koreksi-manual.index', [$ujianCbt, 'status_koreksi' => 'belum_dikoreksi']) }}" class="button button-muted">Koreksi jawaban susulan</a>
                @endif
                @if ($finalisasiHasil)
                    @if ($finalisasiHasil['dapat_finalisasi'])
                        <form action="{{ route('ujian-cbt.hasil.finalisasi', $ujianCbt) }}" method="POST" onsubmit="return confirm('Finalisasi hanya mengunci hasil dan belum menampilkannya kepada siswa. Lanjutkan finalisasi? Peserta yang menunggu susulan tidak akan diberi nilai 0 dan tetap dapat mengikuti susulan.')">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="button button-dark">Finalisasi hasil</button>
                        </form>
                    @endif
                    @if ($finalisasiHasil['dapat_publikasi'])
                        <form action="{{ route('ujian-cbt.hasil.publikasi', $ujianCbt) }}" method="POST" onsubmit="return confirm('Publikasikan hasil agar dapat dilihat siswa?')">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="button button-primary">Publikasikan</button>
                        </form>
                    @endif
                    @if ($finalisasiHasil['dapat_batalkan_publikasi'])
                        <form action="{{ route('ujian-cbt.hasil.publikasi.destroy', $ujianCbt) }}" method="POST" onsubmit="return confirm('Sembunyikan kembali hasil dari siswa?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="button button-muted">Batalkan publikasi</button>
                        </form>
                    @endif
                    @if ($finalisasiHasil['dapat_batalkan_finalisasi'])
                        <form action="{{ route('ujian-cbt.hasil.finalisasi.destroy', $ujianCbt) }}" method="POST" onsubmit="return confirm('Buka kembali hasil agar skor dapat dikoreksi?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="button button-muted">Buka kembali</button>
                        </form>
                    @endif
                @endif
                @if (! $hasilTka && (! $finalisasiHasil || in_array($finalisasiHasil['status'], ['final', 'dipublikasikan'], true)))
                    <form action="{{ route('ujian-cbt.terapkan-nilai.store', $ujianCbt) }}" method="POST" onsubmit="return confirm('Terapkan nilai CBT ke nilai siswa? Koreksi otomatis akan dijalankan dahulu, dan peserta yang masih perlu koreksi manual akan dilewati.')">
                        @csrf
                        <button type="submit" class="button button-primary">Terapkan nilai</button>
                    </form>
                @endif
            @endif
            <a href="{{ route('ujian-cbt.monitoring.index', $ujianCbt) }}" class="button button-muted">Monitoring</a>
            @if ($kegiatanTerpusat)
                <a href="{{ route('ujian-terpusat.nilai-hasil.index', $kegiatanTerpusat) }}" class="button button-muted">Kembali ke Nilai & Hasil</a>
            @endif
        </div>
    </div>

    @if (session('berhasil'))
        <div class="alert">{{ session('berhasil') }}</div>
    @endif
    @if (session('gagal'))
        <div class="alert alert-danger">{{ session('gagal') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    @if ($ujianSedangBerlangsung)
        <section class="hasil-live-alert" role="alert">
            <div>
                <strong>Ujian masih berlangsung</strong>
                <p>Hasil pada halaman ini masih bersifat sementara dan dapat berubah sampai seluruh peserta selesai serta koreksi diselesaikan.</p>
            </div>
            <a href="{{ route('ujian-cbt.monitoring.index', $ujianCbt) }}" class="button button-muted">Buka monitoring</a>
        </section>
    @endif

    @if ($finalisasiHasil)
        @php
            $kesiapan = $finalisasiHasil['kesiapan'];
        @endphp
        <section class="panel panel-pad feature-section" style="margin-bottom: 24px;">
            <div style="display: flex; gap: 14px; align-items: flex-start; justify-content: space-between; flex-wrap: wrap;">
                <div>
                    <h2 class="panel-title">Finalisasi & publikasi</h2>
                    <p class="help-text" style="margin-top: 6px;">Finalisasi hanya mengunci hasil dan belum menampilkannya kepada siswa. Setelah finalisasi, tekan <strong>Publikasikan</strong> agar nilai terlihat di Ujian Saya. Peserta susulan tetap dapat mengerjakan dan nilainya akan menyusul tanpa menjadi 0.</p>
                </div>
                <span class="badge {{ $finalisasiHasil['status'] === 'dipublikasikan' ? 'badge-active' : ($finalisasiHasil['status'] === 'final' ? 'badge-warning' : 'badge-muted') }}">
                    {{ $finalisasiHasil['label_status'] }}
                </span>
            </div>
            <dl class="quick-facts" style="margin-top: 18px;">
                <div><dt>Peserta wajib selesai</dt><dd>{{ $kesiapan['peserta_selesai'] }} / {{ $kesiapan['peserta_wajib_selesai'] }}</dd></div>
                <div><dt>Tidak hadir</dt><dd>{{ $kesiapan['peserta_tidak_hadir'] }}</dd></div>
                <div><dt>Menunggu jadwal susulan</dt><dd>{{ $kesiapan['peserta_menunggu_susulan'] }}</dd></div>
                <div><dt>Susulan dijadwalkan</dt><dd>{{ $kesiapan['peserta_susulan_dijadwalkan'] }}</dd></div>
                <div><dt>Belum pernah mulai</dt><dd>{{ $kesiapan['peserta_belum_mulai'] }}</dd></div>
                <div><dt>Akan ditutup otomatis</dt><dd>{{ $kesiapan['peserta_dapat_diselesaikan_otomatis'] }}</dd></div>
                <div><dt>Uraian belum dikoreksi</dt><dd>{{ $kesiapan['perlu_koreksi_manual'] }}</dd></div>
                <div><dt>Jumlah soal</dt><dd>{{ $kesiapan['jumlah_soal'] }}</dd></div>
            </dl>
            @if ($finalisasiHasil['status'] === 'draf' && $kesiapan['peserta_dapat_diselesaikan_otomatis'] > 0)
                <p class="help-text" style="margin-top: 14px; color: #166534;">
                    <strong>{{ $kesiapan['peserta_dapat_diselesaikan_otomatis'] }} pengerjaan sudah melewati batas waktu.</strong>
                    Jawaban yang tersimpan dipertahankan. Saat waktu habis, pengerjaan ditutup dan jawaban objektif dikoreksi otomatis; finalisasi tetap digunakan untuk mengunci seluruh hasil.
                </p>
            @endif
            @if ($kesiapan['peserta_susulan_tertunda'] > 0)
                <div class="help-text" style="margin-top: 14px; color: #7a5700; display: grid; gap: 7px;">
                    <p>
                        <strong>{{ $kesiapan['peserta_susulan_tertunda'] }} peserta masih menunggu penyelesaian ujian susulan.</strong>
                        Mereka tidak menghambat finalisasi peserta lain, tidak diberi nilai 0, serta tidak dihitung dalam rata-rata, peringkat, dan analisis sampai hasilnya tersedia.
                    </p>
                    @if ($kegiatanTerpusat && auth()->user()->memilikiIzin(['cbt.panitia', 'cbt.kelola']))
                        <div class="actions">
                            <a class="button button-muted button-sm" href="{{ route('ujian-terpusat.pelaksanaan-nilai.index', $kegiatanTerpusat) }}">Kelola ujian susulan</a>
                        </div>
                    @elseif ($kegiatanTerpusat)
                        <p>Panitia ujian dapat mengatur jadwal susulan peserta tersebut.</p>
                    @endif
                </div>
            @endif
            @if ($finalisasiHasil['status'] === 'draf' && ! $finalisasiHasil['siap_difinalisasi'])
                <div class="help-text" style="margin-top: 14px; color: #9a7000; display: grid; gap: 7px;">
                    @if ($kesiapan['peserta_belum_mulai'] > 0)
                        <p>
                            <strong>{{ $kesiapan['peserta_belum_mulai'] }} peserta belum pernah memulai ujian.</strong>
                            Periksa kehadirannya. Jika memang tidak mengikuti, tetapkan sebagai Sakit, Izin, atau Alfa terlebih dahulu.
                        </p>
                        <div class="actions">
                            <a class="button button-muted button-sm" href="{{ route('ujian-cbt.hasil.index', [$ujianCbt, 'status_hasil' => 'belum_mengikuti']) }}">Lihat peserta</a>
                            @if (auth()->user()->memilikiIzin('cbt.kelola'))
                                <a class="button button-muted button-sm" href="{{ route('ujian-cbt.ruang.index', $ujianCbt) }}">Atur presensi peserta</a>
                            @endif
                        </div>
                    @endif
                    @if ($kesiapan['peserta_masih_aktif'] > 0)
                        <p><strong>{{ $kesiapan['peserta_masih_aktif'] }} peserta masih memiliki waktu atau status pengerjaan aktif.</strong> Hasil baru dapat difinalisasi setelah batas waktunya berakhir.</p>
                    @endif
                    @if ($kesiapan['perlu_koreksi_manual'] > 0)
                        <p><strong>{{ $kesiapan['perlu_koreksi_manual'] }} jawaban uraian belum dikoreksi.</strong> Selesaikan koreksi manual sebelum finalisasi.</p>
                    @endif
                </div>
            @endif
            @if ($finalisasiHasil['difinalisasi_pada'])
                <p class="help-text" style="margin-top: 12px;">Difinalisasi {{ \Illuminate\Support\Carbon::parse($finalisasiHasil['difinalisasi_pada'])->timezone(config('app.timezone'))->format('d-m-Y H:i') }}{{ $finalisasiHasil['difinalisasi_oleh'] ? ' oleh '.$finalisasiHasil['difinalisasi_oleh'] : '' }}.</p>
            @endif
            @if ($finalisasiHasil['dipublikasikan_pada'])
                <p class="help-text" style="margin-top: 4px;">Dipublikasikan {{ \Illuminate\Support\Carbon::parse($finalisasiHasil['dipublikasikan_pada'])->timezone(config('app.timezone'))->format('d-m-Y H:i') }}{{ $finalisasiHasil['dipublikasikan_oleh'] ? ' oleh '.$finalisasiHasil['dipublikasikan_oleh'] : '' }}.</p>
            @endif
        </section>
    @endif

    <section class="panel panel-pad feature-section" style="margin-bottom: 24px;">
        <div style="display: flex; gap: 14px; align-items: flex-start; justify-content: space-between; flex-wrap: wrap;">
            <div>
                <h2 class="panel-title">{{ $ujianCbt->nama }}</h2>
                <p class="help-text" style="margin-top: 6px;">
                    {{ $ujianCbt->kode }} - {{ $ujianCbt->mataPelajaran?->nama ?: '-' }} - {{ $ujianCbt->tahunPelajaran?->nama ?: '-' }}
                </p>
            </div>
            <span class="badge {{ $ujianCbt->kkm ? 'badge-active' : 'badge-warning' }}">
                KKM: {{ $ujianCbt->kkm ?: 'Belum diatur' }}
            </span>
        </div>

        <dl class="quick-facts" style="margin-top: 18px;">
            <div><dt>Jenis ujian</dt><dd>{{ $ujianCbt->jenisUjianCbt?->nama ?: '-' }}</dd></div>
            <div><dt>Jadwal paket</dt><dd>{{ $ujianCbt->labelWaktu() }}</dd></div>
            <div><dt>Soal tampil</dt><dd>{{ $jumlahSoalTampil }} soal</dd></div>
            <div><dt>Total skor maksimal</dt><dd>{{ $formatAngka($bobotTotal) }}</dd></div>
            <div><dt>Soal otomatis</dt><dd>{{ $jumlahSoalOtomatis }}</dd></div>
            <div><dt>Soal manual</dt><dd>{{ $jumlahSoalManual }}</dd></div>
        </dl>
    </section>

    <div class="stats-grid">
        <div class="panel stat">
            <p class="stat-label">Total peserta</p>
            <p class="stat-value">{{ $ringkasan['total_peserta'] }}</p>
        </div>
        <div class="panel stat active">
            <p class="stat-label">Rata-rata hasil</p>
            <p class="stat-value">{{ is_null($ringkasan['rata_rata']) ? '-' : $formatAngka($ringkasan['rata_rata']) }}</p>
        </div>
        @foreach (['tertinggi' => 'Tertinggi', 'terendah' => 'Terendah'] as $kode => $label)
            @php
                $angka = $ringkasanNilai === null ? $ringkasan['nilai_'.$kode] : $ringkasanNilai[$kode];
            @endphp
            @if ($ringkasanNilai !== null && $angka !== null)
                <button type="button" class="panel stat hasil-stat-trigger" data-nilai-detail="{{ $kode }}" data-label="Nilai {{ strtolower($label) }}" aria-haspopup="dialog" aria-controls="hasil-nilai-dialog">
                    <span class="stat-label">{{ $label }} <i data-lucide="chevron-right" aria-hidden="true"></i></span>
                    <span class="stat-value">{{ $formatAngka($angka) }}</span>
                </button>
            @else
                <div class="panel stat">
                    <p class="stat-label">{{ $label }}</p>
                    <p class="stat-value">{{ $angka === null ? '-' : $formatAngka($angka) }}</p>
                </div>
            @endif
        @endforeach
        <div class="panel stat">
            <p class="stat-label">Tuntas</p>
            <p class="stat-value">{{ $ringkasan['tuntas'] }}</p>
        </div>
        <div class="panel stat">
            <p class="stat-label">Belum mengikuti</p>
            <p class="stat-value">{{ $ringkasan['belum_mengikuti'] }}</p>
        </div>
    </div>

    <form action="{{ route('ujian-cbt.hasil.index', $ujianCbt) }}" method="GET" class="feature-filter panel panel-pad" style="margin-bottom: 24px;">
        <div class="hasil-filter-grid">
            <div class="field">
                <label for="kelas_id">Kelas</label>
                <select id="kelas_id" name="kelas_id" class="select">
                    <option value="">Semua kelas</option>
                    @foreach ($kelasPeserta as $kelasUjian)
                        <option value="{{ $kelasUjian->kelas_id }}" @selected((string) $kelasId === (string) $kelasUjian->kelas_id)>{{ $kelasUjian->kelas?->nama ?: '-' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="sesi_ujian_cbt_id">Sesi</label>
                <select id="sesi_ujian_cbt_id" name="sesi_ujian_cbt_id" class="select">
                    <option value="">Semua sesi</option>
                    @foreach ($sesiUjianCbt as $sesi)
                        <option value="{{ $sesi->id }}" @selected((string) $sesiUjianCbtId === (string) $sesi->id)>{{ $sesi->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="status_hasil">Status hasil</label>
                <select id="status_hasil" name="status_hasil" class="select">
                    @foreach ($statusLabel as $nilai => $label)
                        <option value="{{ $nilai }}" @selected($statusHasil === $nilai)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="actions">
                <button type="submit" class="button button-dark">Terapkan</button>
                <a href="{{ route('ujian-cbt.hasil.index', $ujianCbt) }}" class="button button-muted">Reset</a>
            </div>
        </div>
    </form>

    @if ($statistikNilai !== null)
        @include('ujian-cbt.hasil.statistik-nilai')
    @endif

    @if ($kelasDapatDiekspor->isNotEmpty())
        <section class="panel panel-pad hasil-export">
            <div>
                <h2 class="panel-title">Export hasil per kelas</h2>
                <p class="help-text" style="margin-top: 6px;">
                    File Excel memuat nilai, status kehadiran, rincian jawaban, waktu pengerjaan, dan ringkasan kelas.
                </p>
            </div>
            <div class="hasil-export-actions" aria-label="Pilihan kelas untuk export Excel">
                @foreach ($kelasDapatDiekspor as $kelasUjian)
                    <a
                        href="{{ route('ujian-cbt.hasil.export-excel', ['ujianCbt' => $ujianCbt, 'kelas_id' => $kelasUjian->kelas_id]) }}"
                        class="button button-dark"
                    >Excel {{ $kelasUjian->kelas?->nama ?: '-' }}</a>
                @endforeach
            </div>
        </section>
    @endif

    <section class="panel">
        <div class="desktop-only table-wrap">
            <table class="employee-table hasil-table">
                <thead>
                    <tr>
                        <th>Peserta</th>
                        <th>Kelas/Sesi</th>
                        <th>Nilai</th>
                        <th>Rincian</th>
                        <th>Status</th>
                        <th>Waktu</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rekapHasil as $item)
                        @php
                            $peserta = $item['peserta'];
                            $persenJawaban = $jumlahSoalTampil > 0 ? min(100, round(($item['jawaban_tersimpan'] / $jumlahSoalTampil) * 100)) : 0;
                            $nilaiSementara = in_array($item['kode_status_hasil'], ['perlu_koreksi_otomatis', 'perlu_koreksi_manual'], true);
                            $nilaiTersedia = $item['nilai_tersedia'];
                        @endphp
                        <tr>
                            <td>
                                <p class="person-name">{{ $peserta->anggotaKelas?->siswa?->nama_lengkap ?: '-' }}</p>
                                <div class="hasil-meta">
                                    <span>NISN {{ $peserta->anggotaKelas?->siswa?->nisn ?: '-' }}</span>
                                </div>
                            </td>
                            <td>
                                <p class="person-name">{{ $peserta->kelasUjianCbt?->kelas?->nama ?: '-' }}</p>
                                <div class="hasil-meta">
                                    <span>Absen {{ $peserta->anggotaKelas?->nomor_absen ?: '-' }}</span>
                                    <span>{{ $peserta->sesiUjianCbt?->nama ?: 'Tanpa sesi' }}</span>
                                </div>
                            </td>
                            <td>
                                <div class="hasil-score">
                                    <strong>{{ $nilaiTersedia ? $formatAngka($item['nilai']) : '-' }}</strong>
                                    <span>{{ ! $nilaiTersedia ? 'belum ada nilai' : ($nilaiSementara ? 'nilai sementara' : 'nilai akhir') }}</span>
                                    <span>{{ $nilaiTersedia ? 'Skor '.$formatAngka($item['skor_total']).' / '.$formatAngka($bobotTotal) : 'Tidak dihitung sebagai nilai 0' }}</span>
                                </div>
                            </td>
                            <td>
                                @if ($item['jawaban_tersimpan'] > 0 || $nilaiTersedia)
                                <div class="hasil-progress">
                                    <strong>{{ $item['jawaban_tersimpan'] }} / {{ $jumlahSoalTampil }} terjawab</strong>
                                    <div class="hasil-progress-track" aria-hidden="true">
                                        <div class="hasil-progress-fill" style="width: {{ $persenJawaban }}%;"></div>
                                    </div>
                                    <span class="hasil-meta">
                                        Benar {{ $item['benar'] }}, salah {{ $item['salah'] }}, kosong {{ $item['belum_jawab'] }}
                                    </span>
                                    @if ($item['belum_dikoreksi_otomatis'] > 0 || $item['perlu_koreksi_manual'] > 0)
                                        <span class="hasil-meta">
                                            Koreksi otomatis {{ $item['belum_dikoreksi_otomatis'] }}, manual {{ $item['perlu_koreksi_manual'] }}
                                        </span>
                                    @endif
                                </div>
                                @else
                                    <span class="hasil-meta">Belum ada jawaban ujian.</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $item['badge_status_hasil'] }}">{{ $item['label_status_hasil'] }}</span>
                                <div class="hasil-meta" style="margin-top: 8px;">
                                    <span>Status ujian: {{ $peserta->labelStatus() }}</span>
                                    <span>Presensi: {{ $peserta->labelStatusKehadiranUjian() }}</span>
                                    @unless ($hasilTka)
                                        @if ($peserta->nilai_diterapkan_pada)
                                            <span>Nilai diterapkan: {{ $peserta->nilai_diterapkan_pada->format('d-m-Y H:i') }}</span>
                                        @else
                                            <span>Nilai belum diterapkan</span>
                                        @endif
                                    @endunless
                                </div>
                            </td>
                            <td>
                                <div class="hasil-meta">
                                    <span>Mulai: <strong>{{ $peserta->waktu_mulai?->format('H:i:s') ?: '-' }}</strong></span>
                                    <span>Selesai: <strong>{{ $peserta->waktu_selesai?->format('H:i:s') ?: '-' }}</strong></span>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="empty-state">Belum ada hasil CBT yang sesuai filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mobile-only mobile-list">
            @forelse ($rekapHasil as $item)
                @php
                    $peserta = $item['peserta'];
                    $nilaiSementara = in_array($item['kode_status_hasil'], ['perlu_koreksi_otomatis', 'perlu_koreksi_manual'], true);
                    $nilaiTersedia = $item['nilai_tersedia'];
                @endphp
                <article class="mobile-card">
                    <div class="mobile-card-head">
                        <div>
                            <p class="person-name">{{ $peserta->anggotaKelas?->siswa?->nama_lengkap ?: '-' }}</p>
                            <p class="person-meta">{{ $peserta->kelasUjianCbt?->kelas?->nama ?: '-' }} - {{ $peserta->sesiUjianCbt?->nama ?: 'Tanpa sesi' }}</p>
                        </div>
                        <span class="badge {{ $item['badge_status_hasil'] }}">{{ $item['label_status_hasil'] }}</span>
                    </div>
                    <dl class="quick-facts">
                        <div><dt>Nilai</dt><dd>{{ $nilaiTersedia ? $formatAngka($item['nilai']).($nilaiSementara ? ' sementara' : '') : 'Belum ada nilai' }}</dd></div>
                        <div><dt>Skor</dt><dd>{{ $nilaiTersedia ? $formatAngka($item['skor_total']).' / '.$formatAngka($bobotTotal) : '-' }}</dd></div>
                        <div><dt>Presensi</dt><dd>{{ $peserta->labelStatusKehadiranUjian() }}</dd></div>
                        <div><dt>Jawaban</dt><dd>{{ $item['jawaban_tersimpan'] > 0 || $nilaiTersedia ? $item['jawaban_tersimpan'].' / '.$jumlahSoalTampil : 'Belum ada' }}</dd></div>
                        <div><dt>Status ujian</dt><dd>{{ $peserta->labelStatus() }}</dd></div>
                        @unless ($hasilTka)
                            <div><dt>Diterapkan</dt><dd>{{ $peserta->nilai_diterapkan_pada ? $peserta->nilai_diterapkan_pada->format('d-m-Y H:i') : 'Belum' }}</dd></div>
                        @endunless
                    </dl>
                </article>
            @empty
                <div class="empty-state">Belum ada hasil CBT yang sesuai filter.</div>
            @endforelse
        </div>
    </section>
@endsection
