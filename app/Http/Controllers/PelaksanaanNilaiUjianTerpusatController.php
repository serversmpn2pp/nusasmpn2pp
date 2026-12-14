<?php

namespace App\Http\Controllers;

use App\Models\BuktiRuangUjianCbt;
use App\Models\JadwalUjianCbt;
use App\Models\JawabanPesertaUjianCbt;
use App\Models\JenisUjianCbt;
use App\Models\KegiatanUjianCbt;
use App\Models\Pegawai;
use App\Models\PengawasRuangUjianTerpusat;
use App\Models\Pengguna;
use App\Models\PesertaUjianCbt;
use App\Models\RiwayatPembukaanSusulanCbt;
use App\Models\RiwayatPergantianPengawasUjian;
use App\Models\RuangKegiatanUjianCbt;
use App\Models\RuangUjianCbt;
use App\Models\UjianCbt;
use App\Services\Cbt\BukaSusulanPesertaCbtService;
use App\Services\Cbt\FinalisasiHasilUjianTerpusatService;
use App\Services\Cbt\KoreksiOtomatisCbtService;
use App\Services\Cbt\NotifikasiUjianTerpusatService;
use App\Services\Cbt\PemeriksaBentrokUjianSusulan;
use App\Services\Cbt\SelesaikanPengerjaanKedaluwarsaCbtService;
use App\Services\Cbt\SinkronkanPelaksanaanUjianTerpusat;
use App\Services\Nilai\NilaiPenggantiCbtService;
use App\Services\Notifikasi\NotifikasiPenggunaService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PelaksanaanNilaiUjianTerpusatController extends Controller
{
    public function index(
        Request $request,
        KegiatanUjianCbt $kegiatanUjianCbt,
        SinkronkanPelaksanaanUjianTerpusat $sinkronisasi,
        FinalisasiHasilUjianTerpusatService $finalisasiHasil,
        SelesaikanPengerjaanKedaluwarsaCbtService $penyelesaianKedaluwarsa,
    ) {
        return $this->tampilkan($request, $kegiatanUjianCbt, $sinkronisasi, $finalisasiHasil, $penyelesaianKedaluwarsa, 'pelaksanaan');
    }

    public function hasil(
        Request $request,
        KegiatanUjianCbt $kegiatanUjianCbt,
        SinkronkanPelaksanaanUjianTerpusat $sinkronisasi,
        FinalisasiHasilUjianTerpusatService $finalisasiHasil,
        SelesaikanPengerjaanKedaluwarsaCbtService $penyelesaianKedaluwarsa,
    ) {
        return $this->tampilkan($request, $kegiatanUjianCbt, $sinkronisasi, $finalisasiHasil, $penyelesaianKedaluwarsa, 'hasil');
    }

    private function tampilkan(
        Request $request,
        KegiatanUjianCbt $kegiatanUjianCbt,
        SinkronkanPelaksanaanUjianTerpusat $sinkronisasi,
        FinalisasiHasilUjianTerpusatService $finalisasiHasil,
        SelesaikanPengerjaanKedaluwarsaCbtService $penyelesaianKedaluwarsa,
        string $mode,
    ) {
        $aksesPenuh = $kegiatanUjianCbt->dapatDiaksesOleh($request->user());
        $jadwalCakupan = $kegiatanUjianCbt->jadwalUjianCbt()
            ->with('ujianCbt')
            ->get()
            ->filter(fn (JadwalUjianCbt $jadwal) => $aksesPenuh || $jadwal->ujianCbt?->dapatDikelolaOleh($request->user()));

        abort_if(! $aksesPenuh && $jadwalCakupan->isEmpty(), 403);
        $sinkronisasi->sinkronkanKegiatan($kegiatanUjianCbt, $request->user());
        $jadwalCakupan->pluck('ujianCbt')
            ->filter()
            ->each(function ($ujian) use ($request, $finalisasiHasil, $penyelesaianKedaluwarsa) {
                $penyelesaianKedaluwarsa->selesaikanUjian($ujian);
                $finalisasiHasil->sinkronkanAlfaOtomatis($request->user(), $ujian);
            });

        $kegiatanUjianCbt->load([
            'jenisUjianCbt',
            'tahunPelajaran',
            'panitiaUjianCbt',
            'sesiKegiatanUjianCbt',
            'ruangKegiatanUjianCbt',
            'kelompokPesertaKegiatanUjianCbt.ruangKegiatanUjianCbt',
            'kelompokPesertaKegiatanUjianCbt' => fn ($query) => $query->withCount('penempatanPesertaUjianCbt'),
            'jadwalUjianCbt' => fn ($query) => $query
                ->with([
                    'sesiKegiatanUjianCbt',
                    'mataPelajaran',
                    'kelas',
                    'pengawasRuangUjianTerpusat.pengawasUtama',
                    'pengawasRuangUjianTerpusat.pengawasPendamping',
                    'pengawasRuangUjianTerpusat.riwayatPergantian' => fn ($query) => $query
                        ->with(['pegawaiLama', 'pegawaiBaru', 'digantiOleh']),
                    'ujianCbt' => fn ($query) => $query->withCount([
                        'soalUjianCbt',
                        'pesertaUjianCbt',
                        'pesertaUjianCbt as peserta_sedang_count' => fn ($query) => $query->where('status', 'sedang_mengerjakan'),
                        'pesertaUjianCbt as peserta_selesai_count' => fn ($query) => $query->where('status', 'selesai'),
                        'pesertaUjianCbt as nilai_diterapkan_count' => fn ($query) => $query->whereNotNull('nilai_siswa_id'),
                        'pesertaUjianCbt as peserta_tidak_hadir_count' => fn ($query) => $query->whereIn('status_kehadiran_ujian', ['sakit', 'izin', 'alfa']),
                        'pesertaUjianCbt as peserta_susulan_dijadwalkan_count' => fn ($query) => $query->where('status_susulan', 'dijadwalkan'),
                        'pesertaUjianCbt as peserta_susulan_selesai_count' => fn ($query) => $query->where('status_susulan', 'selesai'),
                    ]),
                ])
                ->orderBy('tanggal')
                ->orderBy('waktu_mulai')
                ->orderBy('tingkat'),
        ]);

        $jadwal = $kegiatanUjianCbt->jadwalUjianCbt
            ->filter(fn (JadwalUjianCbt $item) => $aksesPenuh || $item->ujianCbt?->dapatDikelolaOleh($request->user()))
            ->values();
        $kelompokPerTingkat = $kegiatanUjianCbt->kelompokPesertaKegiatanUjianCbt->keyBy('tingkat');
        $bolehAturPengawas = $mode === 'pelaksanaan'
            && $aksesPenuh
            && $request->user()->memilikiIzin(['cbt.panitia', 'cbt.kelola']);
        $bolehAturSusulan = $bolehAturPengawas;
        $pengganti = app(NilaiPenggantiCbtService::class);
        $paketTka = UjianCbt::query()->whereKey($jadwal->pluck('ujian_cbt_id')->filter()->all())->tka()->pluck('id')->flip();

        $jadwal->each(function (JadwalUjianCbt $item) use ($kelompokPerTingkat, $request, $aksesPenuh, $bolehAturSusulan, $pengganti, $paketTka) {
            $paket = $item->ujianCbt;
            $hasilTka = $paketTka->has($item->ujian_cbt_id);
            $kelompok = $kelompokPerTingkat->get($item->tingkat);
            $item->setRelation('ruangPelaksanaan', $kelompok?->ruangKegiatanUjianCbt ?? collect());
            $item->setRelation('ruangOperasional', $paket
                ? $paket->ruangUjianCbt()
                    ->where('jadwal_ujian_cbt_id', $item->id)
                    ->withCount([
                        'buktiRuangUjianCbt as bukti_daftar_hadir_count' => fn ($query) => $query->where('jenis', BuktiRuangUjianCbt::JENIS_DAFTAR_HADIR),
                        'buktiRuangUjianCbt as bukti_berita_acara_count' => fn ($query) => $query->where('jenis', BuktiRuangUjianCbt::JENIS_BERITA_ACARA),
                    ])
                    ->get()
                    ->keyBy('ruang_kegiatan_ujian_cbt_id')
                : collect());
            $item->setAttribute('boleh_kelola_nilai', $paket?->dapatDikelolaOleh($request->user()) ?? false);
            $item->setAttribute('hasil_tka', $hasilTka);
            $item->setAttribute('perlu_koreksi_manual', $paket ? $this->jumlahPerluKoreksiManual($paket->id) : 0);
            $bolehTetapkanTanpaSusulan = $bolehAturSusulan && $paket && ! $hasilTka && $pengganti->jadwalBerakhir($item, $paket);
            $item->setRelation('pesertaSusulan', $paket
                ? $paket->pesertaUjianCbt()
                    ->when($bolehTetapkanTanpaSusulan, fn ($query) => $pengganti->denganBuktiPengerjaan($query)
                        ->with('sesiUjianCbt:id,waktu_selesai'))
                    ->with([
                        'anggotaKelas.siswa',
                        'kelasUjianCbt.kelas',
                        'pengawasSusulan:id,nama_lengkap,nip',
                    ])
                    ->withCount(['jawabanPesertaUjianCbt', 'jawabanPesertaUjianCbt as jawaban_nyata_count' => fn ($query) => $query
                        ->where(fn ($query) => $query->whereNotNull('jawaban')->orWhereNotNull('waktu_dijawab'))])
                    ->where(function ($query) {
                        $query->whereIn('status_kehadiran_ujian', ['sakit', 'izin', 'alfa'])
                            ->orWhereNotNull('status_susulan');
                    })
                    ->get()
                    ->sortBy(fn (PesertaUjianCbt $peserta) => sprintf(
                        '%s|%s',
                        $peserta->kelasUjianCbt?->kelas?->nama ?? '',
                        $peserta->anggotaKelas?->siswa?->nama_lengkap ?? '',
                    ))
                    ->values()
                : collect());
            $item->setRelation('calonNilaiPengganti', $bolehTetapkanTanpaSusulan
                ? $item->pesertaSusulan->filter(fn (PesertaUjianCbt $peserta) => $peserta->kelasUjianCbt?->komponen_nilai_id
                    && $pengganti->dapatTetapkanTanpaSusulan($peserta))->values()
                : collect());
            $item->setRelation('pesertaCalonSusulanManual', $paket
                ? $paket->pesertaUjianCbt()
                    ->with([
                        'anggotaKelas.siswa',
                        'kelasUjianCbt.kelas',
                    ])
                    ->withCount('jawabanPesertaUjianCbt')
                    ->whereNull('nilai_siswa_id')
                    ->where(function ($query) {
                        $query->whereNull('status_kehadiran_ujian')
                            ->orWhereNotIn('status_kehadiran_ujian', ['sakit', 'izin', 'alfa']);
                    })
                    ->where(function ($query) {
                        $query->whereNull('status_susulan')
                            ->orWhere('status_susulan', 'dibatalkan');
                    })
                    ->where(function ($query) {
                        $query->where(function ($belumMulai) {
                            $belumMulai->where('status', 'aktif')
                                ->whereNull('waktu_mulai')
                                ->whereDoesntHave('jawabanPesertaUjianCbt', function ($jawaban) {
                                    $jawaban->whereNotNull('jawaban')
                                        ->orWhereNotNull('waktu_dijawab');
                                });
                        })->orWhere(function ($waktuHabis) {
                            $waktuHabis->where('status', 'selesai')
                                ->where('cara_selesai', 'waktu_habis');
                        });
                    })
                    ->get()
                    ->sortBy(fn (PesertaUjianCbt $peserta) => sprintf(
                        '%s|%s',
                        $peserta->kelasUjianCbt?->kelas?->nama ?? '',
                        $peserta->anggotaKelas?->siswa?->nama_lengkap ?? '',
                    ))
                    ->values()
                : collect());
            $item->setRelation('pesertaBukaSusulan', $paket && ! $hasilTka && $aksesPenuh && $request->user()->memilikiIzin(['cbt.panitia', 'cbt.kelola'])
                ? $paket->pesertaUjianCbt()
                    ->with(['anggotaKelas.siswa', 'kelasUjianCbt.kelas', 'nilaiSiswa'])
                    ->where('status', 'selesai')->whereNotNull('nilai_siswa_id')
                    ->where(fn ($query) => $query->whereNull('status_susulan')
                        ->orWhere('status_susulan', '!=', 'dijadwalkan'))
                    ->get()->sortBy(fn ($peserta) => ($peserta->kelasUjianCbt?->kelas?->nama ?? '').'|'.($peserta->anggotaKelas?->siswa?->nama_lengkap ?? ''))->values()
                : collect());
            $item->setRelation('riwayatPembukaanSusulan', $paket && $aksesPenuh && $request->user()->memilikiIzin(['cbt.panitia', 'cbt.kelola'])
                ? RiwayatPembukaanSusulanCbt::query()
                    ->whereHas('pesertaUjianCbt', fn ($query) => $query->where('ujian_cbt_id', $paket->id))
                    ->with(['pesertaUjianCbt.anggotaKelas.siswa', 'dibukaOleh'])->latest()->get()
                : collect());
        });

        $paket = $jadwal->pluck('ujianCbt')->filter();
        $ruangOperasional = $jadwal->flatMap(fn (JadwalUjianCbt $item) => $item->ruangOperasional);
        return view('ujian-terpusat.pelaksanaan-nilai.index', [
            'kegiatan' => $kegiatanUjianCbt,
            'jadwal' => $jadwal,
            'hasilTka' => $kegiatanUjianCbt->jenisUjianCbt?->kode === JenisUjianCbt::KODE_TKA
                || ($paket->isNotEmpty() && $paket->every(fn (UjianCbt $ujian) => $paketTka->has($ujian->id))),
            'mode' => $mode,
            'tahapAktif' => $mode === 'hasil' ? 10 : 9,
            'bolehAturPengawas' => $bolehAturPengawas,
            'bolehAturSusulan' => $bolehAturSusulan,
            'bolehCetakDokumen' => $mode === 'pelaksanaan' && $aksesPenuh,
            'pegawai' => $bolehAturPengawas || $bolehAturSusulan
                ? Pegawai::query()->where('aktif', true)->orderBy('nama_lengkap')->get(['id', 'nama_lengkap', 'nip'])
                : collect(),
            'ringkasan' => [
                'paket_siap' => $paket->filter(fn ($item) => in_array($item->status, ['terjadwal', 'berlangsung', 'selesai'], true))->count(),
                'peserta' => $paket->sum('peserta_ujian_cbt_count'),
                'sedang' => $paket->sum('peserta_sedang_count'),
                'selesai' => $paket->sum('peserta_selesai_count'),
                'belum_mulai' => max(0, $paket->sum('peserta_ujian_cbt_count') - $paket->sum('peserta_sedang_count') - $paket->sum('peserta_selesai_count')),
                'nilai_diterapkan' => $paket->sum('nilai_diterapkan_count'),
                'paket_terbit' => $paket->unique('id')->filter(fn (UjianCbt $ujian) => $ujian->tampilkan_hasil && $ujian->hasil_difinalisasi_pada)->count(),
                'perlu_manual' => $jadwal->sum('perlu_koreksi_manual'),
                'bukti_ruang' => $ruangOperasional->count(),
                'bukti_valid' => $ruangOperasional->where('status_bukti', 'valid')->count(),
                'bukti_menunggu' => $ruangOperasional->where('status_bukti', 'menunggu_pemeriksaan')->count(),
                'bukti_belum_lengkap' => $ruangOperasional->whereIn('status_bukti', [
                    'belum_diunggah',
                    'sebagian',
                    'siap_dikirim',
                    'perlu_diulang',
                ])->count(),
            ],
        ]);
    }

    public function cetakDokumenRuang(
        Request $request,
        KegiatanUjianCbt $kegiatanUjianCbt,
        JadwalUjianCbt $jadwalUjianCbt,
        RuangKegiatanUjianCbt $ruangKegiatanUjianCbt,
        SinkronkanPelaksanaanUjianTerpusat $sinkronisasi,
    ) {
        abort_unless($kegiatanUjianCbt->dapatDiaksesOleh($request->user()), 403);
        abort_unless((int) $jadwalUjianCbt->kegiatan_ujian_cbt_id === (int) $kegiatanUjianCbt->id, 404);
        abort_unless((int) $ruangKegiatanUjianCbt->kegiatan_ujian_cbt_id === (int) $kegiatanUjianCbt->id, 404);

        $ruangDipakai = $kegiatanUjianCbt->kelompokPesertaKegiatanUjianCbt()
            ->where('tingkat', $jadwalUjianCbt->tingkat)
            ->whereHas('ruangKegiatanUjianCbt', fn ($query) => $query->whereKey($ruangKegiatanUjianCbt->id))
            ->exists();
        abort_unless($ruangDipakai, 404);

        $sinkronisasi->sinkronkanJadwal($jadwalUjianCbt->fresh(), $request->user());
        $jadwalUjianCbt->loadMissing('ujianCbt');
        $paket = $jadwalUjianCbt->ujianCbt;
        abort_unless($paket, 404, 'Paket soal untuk jadwal ini belum diterbitkan.');

        $paket->load(['jenisUjianCbt', 'tahunPelajaran', 'mataPelajaran']);
        $ruang = RuangUjianCbt::query()
            ->where('ujian_cbt_id', $paket->id)
            ->where('jadwal_ujian_cbt_id', $jadwalUjianCbt->id)
            ->where('ruang_kegiatan_ujian_cbt_id', $ruangKegiatanUjianCbt->id)
            ->with([
                'sesiUjianCbt',
                'jadwalUjianCbt.kegiatanUjianCbt',
                'jadwalUjianCbt.mataPelajaran',
                'pengawasUtama',
                'pengawasPendamping',
                'pesertaUjianCbt.sesiUjianCbt',
                'pesertaUjianCbt.kelasUjianCbt.kelas',
                'pesertaUjianCbt.anggotaKelas.siswa',
            ])
            ->firstOrFail();

        abort_unless($ruang->pengawas_utama_pegawai_id, 422, 'Tentukan pengawas utama sebelum mencetak dokumen ruang.');
        $ruang->setRelation('pesertaUjianCbt', $ruang->pesertaUjianCbt
            ->sortBy(fn ($peserta) => sprintf(
                '%05d|%s|%05d|%s',
                $peserta->nomor_meja ?? 999,
                $peserta->kelasUjianCbt?->kelas?->nama ?? '',
                $peserta->anggotaKelas?->nomor_absen ?? 999,
                $peserta->anggotaKelas?->siswa?->nama_lengkap ?? '',
            ))
            ->values());

        return view('ujian-cbt.ruang.cetak', [
            'ujianCbt' => $paket,
            'ruangUjianCbt' => collect([$ruang]),
            'sesiUjianCbtId' => $ruang->sesi_ujian_cbt_id,
            'jadwalUjianCbtId' => $jadwalUjianCbt->id,
            'ruangUjianCbtId' => $ruang->id,
            'daftarStatusKehadiran' => PesertaUjianCbt::DAFTAR_STATUS_KEHADIRAN,
            'routeKembali' => route('ujian-terpusat.pelaksanaan-nilai.index', $kegiatanUjianCbt),
        ]);
    }

    public function bukaUntukSusulan(
        Request $request,
        KegiatanUjianCbt $kegiatanUjianCbt,
        JadwalUjianCbt $jadwalUjianCbt,
        BukaSusulanPesertaCbtService $service,
    ) {
        $data = $request->validate([
            'peserta_buka_id' => ['required', 'integer', 'exists:peserta_ujian_cbt,id'],
            'alasan' => ['required', 'string', 'min:10', 'max:1000'],
            'konfirmasi' => ['accepted'],
        ]);
        $pesertaUjianCbt = PesertaUjianCbt::query()->findOrFail($data['peserta_buka_id']);
        $hasil = $service->buka($request->user(), $kegiatanUjianCbt, $jadwalUjianCbt, $pesertaUjianCbt, $data['alasan']);

        return back()->with('berhasil', $hasil['pesan']);
    }

    public function tambahkanCalonSusulanManual(
        Request $request,
        KegiatanUjianCbt $kegiatanUjianCbt,
        JadwalUjianCbt $jadwalUjianCbt,
        NilaiPenggantiCbtService $pengganti,
    ) {
        $this->pastikanBolehAturSusulan($request, $kegiatanUjianCbt, $jadwalUjianCbt);

        $data = $request->validate([
            'peserta_manual_ids' => ['required', 'array', 'min:1'],
            'peserta_manual_ids.*' => ['required', 'integer', 'distinct'],
            'alasan_manual' => ['required', Rule::in(['sakit', 'izin', 'alfa', 'gangguan_perangkat', 'gangguan_jaringan', 'lainnya'])],
            'catatan_manual' => ['nullable', 'string', 'max:1000'],
        ], [
            'peserta_manual_ids.required' => 'Pilih minimal satu siswa yang akan ditambahkan ke calon ujian susulan.',
            'alasan_manual.required' => 'Pilih alasan siswa mengikuti ujian susulan.',
            'alasan_manual.in' => 'Alasan ujian susulan tidak dikenali.',
        ]);

        $pesertaIds = collect($data['peserta_manual_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $peserta = DB::transaction(function () use ($data, $jadwalUjianCbt, $pesertaIds, $request, $pengganti) {
            $daftar = PesertaUjianCbt::query()
                ->where('ujian_cbt_id', $jadwalUjianCbt->ujian_cbt_id)
                ->whereIn('id', $pesertaIds)
                ->with(['anggotaKelas.siswa', 'kelasUjianCbt'])
                ->lockForUpdate()
                ->get();

            if ($daftar->count() !== $pesertaIds->count()) {
                throw ValidationException::withMessages([
                    'peserta_manual_ids' => 'Ada siswa yang tidak termasuk dalam paket ujian ini.',
                ]);
            }

            foreach ($daftar as $item) {
                $nama = $item->anggotaKelas?->siswa?->nama_lengkap ?: 'Siswa';
                $memilikiJawabanNyata = $item->jawabanPesertaUjianCbt()
                    ->where(function ($query) {
                        $query->whereNotNull('jawaban')
                            ->orWhereNotNull('waktu_dijawab');
                    })
                    ->exists();
                $belumPernahMulai = $item->status === 'aktif'
                    && ! $item->waktu_mulai
                    && ! $memilikiJawabanNyata;
                $selesaiKarenaWaktu = $item->status === 'selesai'
                    && $item->cara_selesai === 'waktu_habis';

                if (! $belumPernahMulai && ! $selesaiKarenaWaktu) {
                    throw ValidationException::withMessages([
                        'peserta_manual_ids' => "{$nama} tidak dapat dimasukkan ke susulan manual. Pastikan siswa belum pernah mulai atau selesai otomatis karena waktu habis.",
                    ]);
                }

                if ($item->nilai_siswa_id) {
                    throw ValidationException::withMessages([
                        'peserta_manual_ids' => "Nilai {$nama} sudah diterapkan dan tidak dapat dimasukkan ke ujian susulan.",
                    ]);
                }

                if ($item->status_susulan === 'dijadwalkan') {
                    throw ValidationException::withMessages([
                        'peserta_manual_ids' => "{$nama} sudah memiliki jadwal ujian susulan.",
                    ]);
                }
                if ($item->status_susulan === PesertaUjianCbt::TANPA_SUSULAN_CBT || $pengganti->nilaiPenggantiSudahTerisi($item)) {
                    throw ValidationException::withMessages([
                        'peserta_manual_ids' => "{$nama} sudah ditetapkan tanpa susulan atau memiliki nilai pada komponen CBT.",
                    ]);
                }
            }

            foreach ($daftar as $item) {
                $labelAlasan = match ($data['alasan_manual']) {
                    'sakit' => 'Sakit',
                    'izin' => 'Izin',
                    'alfa' => 'Alfa',
                    'gangguan_perangkat' => 'Gangguan perangkat',
                    'gangguan_jaringan' => 'Gangguan jaringan',
                    default => 'Lainnya',
                };
                $catatan = collect([
                    trim((string) $item->catatan_kehadiran_ujian),
                    trim((string) ($data['catatan_manual'] ?? '')),
                    "Alasan penambahan manual: {$labelAlasan}.",
                    'Ditambahkan manual ke calon ujian susulan oleh '.($request->user()->nama ?: 'panitia').' pada '.now()->format('d-m-Y H:i').'.',
                ])->filter()->join(' ');

                $perubahan = [
                    'status_susulan' => 'menunggu_jadwal',
                    'catatan_kehadiran_ujian' => $catatan,
                ];

                if ($item->status === 'aktif' && ! $item->waktu_mulai) {
                    $perubahan['status_kehadiran_ujian'] = in_array($data['alasan_manual'], ['sakit', 'izin', 'alfa'], true)
                        ? $data['alasan_manual']
                        : 'izin';
                }

                $item->update($perubahan);
            }

            return $daftar;
        });

        return back()->with(
            'berhasil',
            $peserta->count().' siswa ditambahkan ke calon ujian susulan. Silakan tentukan jadwal, ruang, dan pengawasnya.',
        );
    }

    public function tetapkanTanpaSusulan(
        Request $request,
        KegiatanUjianCbt $kegiatanUjianCbt,
        JadwalUjianCbt $jadwalUjianCbt,
        NilaiPenggantiCbtService $pengganti,
    ) {
        $this->pastikanBolehAturSusulan($request, $kegiatanUjianCbt, $jadwalUjianCbt);
        $data = $request->validate([
            'peserta_tanpa_susulan_id' => ['required', 'integer', 'min:1'],
            'alasan_tanpa_susulan' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        DB::transaction(function () use ($data, $request, $jadwalUjianCbt, $pengganti) {
            $jadwal = JadwalUjianCbt::query()->lockForUpdate()->findOrFail($jadwalUjianCbt->id);
            $paket = $jadwal->ujianCbt()->firstOrFail();
            if ($paket->merupakanTka()) {
                throw ValidationException::withMessages(['peserta_tanpa_susulan_id' => UjianCbt::HASIL_TKA_MANDIRI]);
            }
            $peserta = $pengganti->denganBuktiPengerjaan($paket->pesertaUjianCbt()->getQuery())
                ->with(['kelasUjianCbt', 'sesiUjianCbt'])->lockForUpdate()->findOrFail($data['peserta_tanpa_susulan_id']);
            if (! $pengganti->jadwalBerakhir($jadwal, $paket) || ! $pengganti->dapatTetapkanTanpaSusulan($peserta)
                || ! $peserta->kelasUjianCbt?->komponen_nilai_id) {
                throw ValidationException::withMessages([
                    'peserta_tanpa_susulan_id' => 'Keputusan hanya untuk siswa yang tidak mengikuti CBT setelah jadwal utama berakhir dan tidak memiliki jadwal susulan aktif.',
                ]);
            }

            $peserta->update([
                'status_susulan' => PesertaUjianCbt::TANPA_SUSULAN_CBT,
                'catatan_susulan' => $data['alasan_tanpa_susulan'],
                'susulan_ditetapkan_pada' => now(),
                'susulan_ditetapkan_oleh_pengguna_id' => $request->user()->id,
                'token_susulan' => null,
            ]);
        }, 3);

        return back()->with('berhasil', 'Siswa ditetapkan tanpa susulan CBT. Guru mapel dapat mengisi nilai pengganti melalui Input Nilai.');
    }

    public function jadwalkanSusulan(
        Request $request,
        KegiatanUjianCbt $kegiatanUjianCbt,
        JadwalUjianCbt $jadwalUjianCbt,
        NotifikasiPenggunaService $notifikasi,
        PemeriksaBentrokUjianSusulan $pemeriksaBentrok,
        NilaiPenggantiCbtService $pengganti,
    ) {
        $this->pastikanBolehAturSusulan($request, $kegiatanUjianCbt, $jadwalUjianCbt);

        $data = $request->validate([
            'peserta_ids' => ['required', 'array', 'min:1'],
            'peserta_ids.*' => ['required', 'integer', 'distinct'],
            'susulan_mulai' => ['required', 'date'],
            'susulan_selesai' => ['required', 'date', 'after:susulan_mulai', 'after:now'],
            'ruang_susulan_kegiatan_ujian_cbt_id' => [
                'required',
                'integer',
                Rule::exists('ruang_kegiatan_ujian_cbt', 'id')->where(fn ($query) => $query
                    ->where('kegiatan_ujian_cbt_id', $kegiatanUjianCbt->id)
                    ->where('aktif', true)),
            ],
            'pengawas_susulan_pegawai_id' => ['required', 'integer', Rule::exists('pegawai', 'id')->where('aktif', true)],
            'catatan_susulan' => ['nullable', 'string', 'max:1000'],
        ], [
            'peserta_ids.required' => 'Pilih minimal satu siswa yang akan mengikuti ujian susulan.',
            'susulan_mulai.required' => 'Tentukan waktu mulai ujian susulan.',
            'susulan_selesai.after' => 'Waktu selesai harus setelah waktu mulai.',
            'susulan_selesai.after_now' => 'Waktu selesai ujian susulan harus belum berlalu.',
            'ruang_susulan_kegiatan_ujian_cbt_id.required' => 'Pilih ruang resmi untuk ujian susulan.',
            'ruang_susulan_kegiatan_ujian_cbt_id.exists' => 'Ruang ujian susulan tidak tersedia pada kegiatan ini.',
            'pengawas_susulan_pegawai_id.required' => 'Pilih pengawas ujian susulan.',
        ]);

        $mulai = Carbon::parse($data['susulan_mulai']);
        $selesai = Carbon::parse($data['susulan_selesai']);
        if (! $mulai->isSameDay($selesai)) {
            throw ValidationException::withMessages([
                'susulan_selesai' => 'Ujian susulan harus dimulai dan selesai pada tanggal yang sama.',
            ]);
        }

        $ruangSusulan = RuangKegiatanUjianCbt::query()
            ->where('kegiatan_ujian_cbt_id', $kegiatanUjianCbt->id)
            ->where('aktif', true)
            ->findOrFail($data['ruang_susulan_kegiatan_ujian_cbt_id']);
        $pesertaIds = collect($data['peserta_ids'])->map(fn ($id) => (int) $id)->unique()->values();
        $token = $this->buatTokenSusulan();
        $kelompokSusulan = (string) Str::uuid();

        $peserta = DB::transaction(function () use (
            $data,
            $kegiatanUjianCbt,
            $jadwalUjianCbt,
            $pesertaIds,
            $request,
            $token,
            $kelompokSusulan,
            $ruangSusulan,
            $mulai,
            $selesai,
            $pemeriksaBentrok,
            $pengganti,
        ) {
            KegiatanUjianCbt::query()->whereKey($kegiatanUjianCbt->id)->lockForUpdate()->firstOrFail();
            $pemeriksaBentrok->pastikanTidakBentrok(
                $ruangSusulan,
                (int) $data['pengawas_susulan_pegawai_id'],
                $mulai,
                $selesai,
            );

            $daftar = PesertaUjianCbt::query()
                ->where('ujian_cbt_id', $jadwalUjianCbt->ujian_cbt_id)
                ->whereIn('id', $pesertaIds)
                ->with(['anggotaKelas.siswa', 'kelasUjianCbt', 'ujianCbt.mataPelajaran'])
                ->lockForUpdate()
                ->get();

            if ($daftar->count() !== $pesertaIds->count()) {
                throw ValidationException::withMessages([
                    'peserta_ids' => 'Ada peserta yang tidak termasuk dalam paket ujian ini.',
                ]);
            }

            foreach ($daftar as $item) {
                $lanjutanWaktuHabis = $item->susulanLanjutanMenungguJadwal();

                if ($item->status_susulan === PesertaUjianCbt::TANPA_SUSULAN_CBT || $pengganti->nilaiPenggantiSudahTerisi($item)) {
                    throw ValidationException::withMessages([
                        'peserta_ids' => "{$item->anggotaKelas?->siswa?->nama_lengkap} sudah ditetapkan tanpa susulan atau memiliki nilai pada komponen CBT.",
                    ]);
                }

                if (! $lanjutanWaktuHabis && ! in_array($item->status_kehadiran_ujian, ['sakit', 'izin', 'alfa'], true)) {
                    throw ValidationException::withMessages([
                        'peserta_ids' => "{$item->anggotaKelas?->siswa?->nama_lengkap} tidak tercatat Sakit, Izin, atau Alfa.",
                    ]);
                }

                $memilikiJawabanNyata = $item->jawabanPesertaUjianCbt()
                    ->where(function ($query) {
                        $query->whereNotNull('jawaban')
                            ->orWhereNotNull('waktu_dijawab');
                    })
                    ->exists();

                if ($item->nilai_siswa_id) {
                    throw ValidationException::withMessages([
                        'peserta_ids' => "Nilai {$item->anggotaKelas?->siswa?->nama_lengkap} sudah diterapkan.",
                    ]);
                }

                if (! $lanjutanWaktuHabis && (in_array($item->status, ['sedang_mengerjakan', 'selesai'], true) || $memilikiJawabanNyata)) {
                    throw ValidationException::withMessages([
                        'peserta_ids' => "{$item->anggotaKelas?->siswa?->nama_lengkap} sudah mulai atau sudah menyelesaikan ujian.",
                    ]);
                }
            }

            foreach ($daftar as $item) {
                $lanjutanWaktuHabis = $item->susulanLanjutanMenungguJadwal();

                if ($lanjutanWaktuHabis) {
                    $item->jawabanPesertaUjianCbt()->update([
                        'skor' => null,
                        'benar' => null,
                    ]);
                } else {
                    $item->jawabanPesertaUjianCbt()
                        ->whereNull('jawaban')
                        ->whereNull('waktu_dijawab')
                        ->delete();
                }

                $item->update([
                    'status' => 'aktif',
                    'status_susulan' => 'dijadwalkan',
                    'kelompok_susulan' => $kelompokSusulan,
                    'susulan_mulai' => $data['susulan_mulai'],
                    'susulan_selesai' => $data['susulan_selesai'],
                    'token_susulan' => $token,
                    'ruang_susulan' => $ruangSusulan->nama,
                    'ruang_susulan_kegiatan_ujian_cbt_id' => $ruangSusulan->id,
                    'pengawas_susulan_pegawai_id' => $data['pengawas_susulan_pegawai_id'],
                    'catatan_susulan' => $data['catatan_susulan'] ?? null,
                    'susulan_ditetapkan_pada' => now(),
                    'susulan_ditetapkan_oleh_pengguna_id' => $request->user()->id,
                    'waktu_mulai' => null,
                    'waktu_selesai' => null,
                    'menit_tersisa' => $item->ujianCbt?->durasi_menit,
                    'waktu_tambahan_sampai' => null,
                    'selesai_otomatis_pada' => null,
                    'cara_selesai' => null,
                ]);
            }

            return $daftar;
        });

        $jadwalUjianCbt->loadMissing(['kegiatanUjianCbt', 'mataPelajaran']);
        $namaUjian = $jadwalUjianCbt->kegiatanUjianCbt?->nama ?? 'ujian terpusat';
        $namaMapel = $jadwalUjianCbt->mataPelajaran?->nama ?? 'mata pelajaran';

        $akunSiswa = Pengguna::query()
            ->whereIn('siswa_id', $peserta->pluck('anggotaKelas.siswa_id')->filter())
            ->where('aktif', true)
            ->get();
        $notifikasi->kirimKeBanyak(
            $akunSiswa,
            'penting',
            'Jadwal ujian susulan',
            "Ujian susulan {$namaUjian} - {$namaMapel} dijadwalkan {$mulai->locale('id')->translatedFormat('l, d F Y')} pukul {$mulai->format('H:i')}-{$selesai->format('H:i')} di {$ruangSusulan->nama}. Token diberikan pengawas saat ujian dimulai.",
            route('ujian-saya.index'),
            null,
            ['jadwal_ujian_cbt_id' => $jadwalUjianCbt->id, 'jenis' => 'ujian_susulan'],
        );

        $notifikasi->kirimKeBanyak(
            $notifikasi->penggunaUntukPegawai((int) $data['pengawas_susulan_pegawai_id']),
            'penting',
            'Tugas pengawas ujian susulan',
            "Anda ditugaskan mengawasi ujian susulan {$namaUjian} - {$namaMapel} pada {$mulai->format('d-m-Y')} pukul {$mulai->format('H:i')}-{$selesai->format('H:i')} di {$ruangSusulan->nama}. Token: {$token}.",
            route('tugas-pengawas-ujian.susulan.show', $kelompokSusulan),
            null,
            ['jadwal_ujian_cbt_id' => $jadwalUjianCbt->id, 'jenis' => 'pengawas_ujian_susulan'],
        );

        return back()->with('berhasil', $peserta->count().' siswa berhasil dijadwalkan mengikuti ujian susulan.');
    }

    public function batalkanSusulan(
        Request $request,
        KegiatanUjianCbt $kegiatanUjianCbt,
        JadwalUjianCbt $jadwalUjianCbt,
        PesertaUjianCbt $pesertaUjianCbt,
        NotifikasiPenggunaService $notifikasi,
    ) {
        $this->pastikanBolehAturSusulan($request, $kegiatanUjianCbt, $jadwalUjianCbt);
        abort_unless((int) $pesertaUjianCbt->ujian_cbt_id === (int) $jadwalUjianCbt->ujian_cbt_id, 404);

        if ($pesertaUjianCbt->status_susulan !== 'dijadwalkan') {
            throw ValidationException::withMessages([
                'susulan' => 'Peserta ini tidak memiliki jadwal susulan yang aktif.',
            ]);
        }

        if ($pesertaUjianCbt->status === 'sedang_mengerjakan' || $pesertaUjianCbt->jawabanPesertaUjianCbt()->exists()) {
            throw ValidationException::withMessages([
                'susulan' => 'Ujian susulan tidak dapat dibatalkan karena siswa sudah mulai mengerjakan.',
            ]);
        }

        $pesertaUjianCbt->loadMissing('anggotaKelas.siswa');
        $kelompokSusulan = $pesertaUjianCbt->kelompok_susulan;
        $pengawasSusulanId = $pesertaUjianCbt->pengawas_susulan_pegawai_id;
        $namaSiswa = $pesertaUjianCbt->anggotaKelas?->siswa?->nama_lengkap ?: 'Seorang peserta';

        $pesertaUjianCbt->update([
            'status_susulan' => 'dibatalkan',
            'token_susulan' => null,
        ]);

        $akunSiswa = Pengguna::query()
            ->where('siswa_id', $pesertaUjianCbt->anggotaKelas()->value('siswa_id'))
            ->where('aktif', true)
            ->get();
        $notifikasi->kirimKeBanyak(
            $akunSiswa,
            'peringatan',
            'Jadwal ujian susulan dibatalkan',
            'Jadwal ujian susulan Anda dibatalkan oleh panitia. Silakan menunggu jadwal pengganti dari sekolah.',
            route('ujian-saya.index'),
            null,
            ['jadwal_ujian_cbt_id' => $jadwalUjianCbt->id, 'jenis' => 'ujian_susulan_dibatalkan'],
        );

        if ($pengawasSusulanId) {
            $sisaPeserta = $kelompokSusulan
                ? PesertaUjianCbt::query()
                    ->where('kelompok_susulan', $kelompokSusulan)
                    ->whereIn('status_susulan', ['dijadwalkan', 'selesai'])
                    ->count()
                : 0;
            $masihAdaTugas = $kelompokSusulan && $sisaPeserta > 0;

            $notifikasi->kirimKeBanyak(
                $notifikasi->penggunaUntukPegawai((int) $pengawasSusulanId),
                'peringatan',
                $masihAdaTugas ? 'Perubahan peserta ujian susulan' : 'Jadwal pengawasan susulan dibatalkan',
                $masihAdaTugas
                    ? "{$namaSiswa} dikeluarkan dari jadwal susulan oleh panitia. Masih ada {$sisaPeserta} peserta dalam tugas ini."
                    : 'Seluruh peserta telah dikeluarkan dari jadwal susulan oleh panitia. Tugas pengawasan ini dibatalkan.',
                $masihAdaTugas
                    ? route('tugas-pengawas-ujian.susulan.show', $kelompokSusulan)
                    : route('tugas-pengawas-ujian.index'),
                null,
                ['jadwal_ujian_cbt_id' => $jadwalUjianCbt->id, 'jenis' => 'pengawas_ujian_susulan_dibatalkan'],
            );
        }

        return back()->with('berhasil', 'Jadwal ujian susulan siswa berhasil dibatalkan.');
    }

    public function updatePengawas(
        Request $request,
        KegiatanUjianCbt $kegiatanUjianCbt,
        JadwalUjianCbt $jadwalUjianCbt,
        RuangKegiatanUjianCbt $ruangKegiatanUjianCbt,
        SinkronkanPelaksanaanUjianTerpusat $sinkronisasi,
        NotifikasiUjianTerpusatService $notifikasi,
    ) {
        abort_unless($kegiatanUjianCbt->dapatDiaksesOleh($request->user()), 403);
        abort_unless((int) $jadwalUjianCbt->kegiatan_ujian_cbt_id === (int) $kegiatanUjianCbt->id, 404);
        abort_unless((int) $ruangKegiatanUjianCbt->kegiatan_ujian_cbt_id === (int) $kegiatanUjianCbt->id, 404);

        $ruangDipakai = $kegiatanUjianCbt->kelompokPesertaKegiatanUjianCbt()
            ->where('tingkat', $jadwalUjianCbt->tingkat)
            ->whereHas('ruangKegiatanUjianCbt', fn ($query) => $query->whereKey($ruangKegiatanUjianCbt->id))
            ->exists();
        abort_unless($ruangDipakai, 404);

        $data = $request->validate([
            'pengawas_utama_pegawai_id' => ['nullable', 'integer', Rule::exists('pegawai', 'id')->where('aktif', true)],
            'pengawas_pendamping_pegawai_id' => ['nullable', 'integer', Rule::exists('pegawai', 'id')->where('aktif', true)],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);

        if (filled($data['pengawas_utama_pegawai_id'] ?? null)
            && (int) $data['pengawas_utama_pegawai_id'] === (int) ($data['pengawas_pendamping_pegawai_id'] ?? 0)) {
            throw ValidationException::withMessages([
                'pengawas_pendamping_pegawai_id' => 'Pengawas utama dan pendamping harus orang yang berbeda.',
            ]);
        }

        $nilai = [
            'pengawas_utama_pegawai_id' => $data['pengawas_utama_pegawai_id'] ?? null,
            'pengawas_pendamping_pegawai_id' => $data['pengawas_pendamping_pegawai_id'] ?? null,
            'catatan' => filled($data['catatan'] ?? null) ? trim($data['catatan']) : null,
        ];
        $penugasanLama = PengawasRuangUjianTerpusat::query()
            ->where('jadwal_ujian_cbt_id', $jadwalUjianCbt->id)
            ->where('ruang_kegiatan_ujian_cbt_id', $ruangKegiatanUjianCbt->id)
            ->first();

        foreach ([
            'pengawas_utama_pegawai_id',
            'pengawas_pendamping_pegawai_id',
        ] as $kolom) {
            $pegawaiLamaId = (int) ($penugasanLama?->{$kolom} ?? 0);
            $pegawaiBaruId = (int) ($nilai[$kolom] ?? 0);

            if ($pegawaiLamaId > 0 && $pegawaiBaruId !== $pegawaiLamaId) {
                throw ValidationException::withMessages([
                    $kolom => 'Pengawas yang sudah ditugaskan harus diubah melalui Ganti pengawas mendadak agar riwayatnya tercatat.',
                ]);
            }
        }

        $this->pastikanPengawasTidakBentrok(
            $jadwalUjianCbt,
            $ruangKegiatanUjianCbt,
            [
                $nilai['pengawas_utama_pegawai_id'],
                $nilai['pengawas_pendamping_pegawai_id'],
            ],
        );

        if (collect($nilai)->filter()->isEmpty()) {
            PengawasRuangUjianTerpusat::query()
                ->where('jadwal_ujian_cbt_id', $jadwalUjianCbt->id)
                ->where('ruang_kegiatan_ujian_cbt_id', $ruangKegiatanUjianCbt->id)
                ->delete();
        } else {
            PengawasRuangUjianTerpusat::query()->updateOrCreate(
                [
                    'jadwal_ujian_cbt_id' => $jadwalUjianCbt->id,
                    'ruang_kegiatan_ujian_cbt_id' => $ruangKegiatanUjianCbt->id,
                ],
                [
                    ...$nilai,
                    'ditugaskan_oleh_pengguna_id' => $request->user()?->id,
                ],
            );
        }

        $sinkronisasi->sinkronkanJadwal($jadwalUjianCbt->fresh(), $request->user());

        foreach ([
            'utama' => 'pengawas_utama_pegawai_id',
            'pendamping' => 'pengawas_pendamping_pegawai_id',
        ] as $peran => $kolom) {
            $pegawaiBaruId = (int) ($nilai[$kolom] ?? 0);
            $pegawaiLamaId = (int) ($penugasanLama?->{$kolom} ?? 0);

            if ($pegawaiBaruId > 0 && $pegawaiBaruId !== $pegawaiLamaId) {
                $notifikasi->kirimTugasPengawas(
                    $jadwalUjianCbt,
                    $ruangKegiatanUjianCbt,
                    $pegawaiBaruId,
                    $peran,
                );
            }
        }

        return back()->with('berhasil', "Pengawas {$ruangKegiatanUjianCbt->nama} berhasil diperbarui.");
    }

    public function updatePengawasMassal(
        Request $request,
        KegiatanUjianCbt $kegiatanUjianCbt,
        JadwalUjianCbt $jadwalUjianCbt,
        SinkronkanPelaksanaanUjianTerpusat $sinkronisasi,
        NotifikasiUjianTerpusatService $notifikasi,
    ) {
        abort_unless($kegiatanUjianCbt->dapatDiaksesOleh($request->user()), 403);
        abort_unless((int) $jadwalUjianCbt->kegiatan_ujian_cbt_id === (int) $kegiatanUjianCbt->id, 404);

        $kelompok = $kegiatanUjianCbt->kelompokPesertaKegiatanUjianCbt()
            ->where('tingkat', $jadwalUjianCbt->tingkat)
            ->with('ruangKegiatanUjianCbt')
            ->firstOrFail();
        $daftarRuang = $kelompok->ruangKegiatanUjianCbt->keyBy('id');

        $data = $request->validate([
            'jadwal_form_id' => ['required', 'integer', Rule::in([$jadwalUjianCbt->id])],
            'ruang' => ['required', 'array', 'min:1'],
            'ruang.*' => ['required', 'array'],
            'ruang.*.pengawas_utama_pegawai_id' => ['nullable', 'integer', Rule::exists('pegawai', 'id')->where('aktif', true)],
            'ruang.*.pengawas_pendamping_pegawai_id' => ['nullable', 'integer', Rule::exists('pegawai', 'id')->where('aktif', true)],
            'ruang.*.catatan' => ['nullable', 'string', 'max:500'],
            'only_room' => ['nullable', 'integer'],
        ], [
            'ruang.required' => 'Daftar ruang pengawas tidak ditemukan.',
            'ruang.*.pengawas_utama_pegawai_id.exists' => 'Pengawas utama yang dipilih tidak aktif.',
            'ruang.*.pengawas_pendamping_pegawai_id.exists' => 'Pengawas pendamping yang dipilih tidak aktif.',
        ]);

        $inputRuang = collect($data['ruang'])
            ->mapWithKeys(fn ($nilai, $ruangId) => [(int) $ruangId => $nilai]);
        $ruangTidakValid = $inputRuang->keys()->diff($daftarRuang->keys());
        if ($ruangTidakValid->isNotEmpty()) {
            throw ValidationException::withMessages([
                'ruang' => 'Ada ruang yang tidak termasuk dalam jadwal tingkat ini.',
            ]);
        }

        $hanyaRuangId = filled($data['only_room'] ?? null) ? (int) $data['only_room'] : null;
        if ($hanyaRuangId && (! $daftarRuang->has($hanyaRuangId) || ! $inputRuang->has($hanyaRuangId))) {
            throw ValidationException::withMessages([
                'only_room' => 'Ruang yang akan disimpan tidak ditemukan.',
            ]);
        }

        $inputDiproses = $hanyaRuangId
            ? $inputRuang->only([$hanyaRuangId])
            : $inputRuang;
        $nilaiPerRuang = $inputDiproses->map(function (array $nilai, int $ruangId) {
            $utama = filled($nilai['pengawas_utama_pegawai_id'] ?? null)
                ? (int) $nilai['pengawas_utama_pegawai_id']
                : null;
            $pendamping = filled($nilai['pengawas_pendamping_pegawai_id'] ?? null)
                ? (int) $nilai['pengawas_pendamping_pegawai_id']
                : null;

            if ($utama && $utama === $pendamping) {
                throw ValidationException::withMessages([
                    "ruang.{$ruangId}.pengawas_pendamping_pegawai_id" => 'Pengawas utama dan pendamping harus orang yang berbeda.',
                ]);
            }

            return [
                'pengawas_utama_pegawai_id' => $utama,
                'pengawas_pendamping_pegawai_id' => $pendamping,
                'catatan' => filled($nilai['catatan'] ?? null) ? trim($nilai['catatan']) : null,
            ];
        });

        $this->pastikanPilihanPengawasMassalTidakBerulang($nilaiPerRuang, $daftarRuang);

        $perubahanNotifikasi = DB::transaction(function () use (
            $jadwalUjianCbt,
            $nilaiPerRuang,
            $daftarRuang,
            $request,
        ) {
            JadwalUjianCbt::query()->whereKey($jadwalUjianCbt->id)->lockForUpdate()->firstOrFail();
            $penugasanLama = PengawasRuangUjianTerpusat::query()
                ->where('jadwal_ujian_cbt_id', $jadwalUjianCbt->id)
                ->whereIn('ruang_kegiatan_ujian_cbt_id', $nilaiPerRuang->keys())
                ->lockForUpdate()
                ->get()
                ->keyBy('ruang_kegiatan_ujian_cbt_id');
            $perubahan = collect();

            foreach ($nilaiPerRuang as $ruangId => $nilai) {
                $ruang = $daftarRuang->get($ruangId);
                $lama = $penugasanLama->get($ruangId);

                foreach (['pengawas_utama_pegawai_id', 'pengawas_pendamping_pegawai_id'] as $kolom) {
                    $pegawaiLamaId = (int) ($lama?->{$kolom} ?? 0);
                    $pegawaiBaruId = (int) ($nilai[$kolom] ?? 0);

                    if ($pegawaiLamaId > 0 && $pegawaiBaruId !== $pegawaiLamaId) {
                        throw ValidationException::withMessages([
                            "ruang.{$ruangId}.{$kolom}" => 'Pengawas yang sudah ditugaskan harus diubah melalui Ganti pengawas mendadak agar riwayatnya tercatat.',
                        ]);
                    }

                    if ($pegawaiBaruId > 0 && $pegawaiBaruId !== $pegawaiLamaId) {
                        $perubahan->push([
                            'ruang' => $ruang,
                            'pegawai_id' => $pegawaiBaruId,
                            'peran' => $kolom === 'pengawas_utama_pegawai_id' ? 'utama' : 'pendamping',
                        ]);
                    }
                }

                $this->pastikanPengawasTidakBentrok(
                    $jadwalUjianCbt,
                    $ruang,
                    [$nilai['pengawas_utama_pegawai_id']],
                    "ruang.{$ruangId}.pengawas_utama_pegawai_id",
                );
                $this->pastikanPengawasTidakBentrok(
                    $jadwalUjianCbt,
                    $ruang,
                    [$nilai['pengawas_pendamping_pegawai_id']],
                    "ruang.{$ruangId}.pengawas_pendamping_pegawai_id",
                );

                if (collect($nilai)->filter()->isEmpty()) {
                    PengawasRuangUjianTerpusat::query()
                        ->where('jadwal_ujian_cbt_id', $jadwalUjianCbt->id)
                        ->where('ruang_kegiatan_ujian_cbt_id', $ruangId)
                        ->delete();
                } else {
                    PengawasRuangUjianTerpusat::query()->updateOrCreate(
                        [
                            'jadwal_ujian_cbt_id' => $jadwalUjianCbt->id,
                            'ruang_kegiatan_ujian_cbt_id' => $ruangId,
                        ],
                        [
                            ...$nilai,
                            'ditugaskan_oleh_pengguna_id' => $request->user()?->id,
                        ],
                    );
                }
            }

            return $perubahan;
        });

        $sinkronisasi->sinkronkanJadwal($jadwalUjianCbt->fresh(), $request->user());
        foreach ($perubahanNotifikasi as $perubahan) {
            $notifikasi->kirimTugasPengawas(
                $jadwalUjianCbt,
                $perubahan['ruang'],
                $perubahan['pegawai_id'],
                $perubahan['peran'],
            );
        }

        $jumlah = $nilaiPerRuang->count();
        $tujuan = route('ujian-terpusat.pelaksanaan-nilai.index', $kegiatanUjianCbt)
            .'#pengawas-jadwal-'.$jadwalUjianCbt->id;

        return redirect($tujuan)
            ->with('pengawas_jadwal_terbuka', $jadwalUjianCbt->id)
            ->with('berhasil', $hanyaRuangId
                ? 'Penugasan satu ruang berhasil diperbarui.'
                : "Penugasan {$jumlah} ruang berhasil diperbarui sekaligus.");
    }

    public function gantiPengawas(
        Request $request,
        KegiatanUjianCbt $kegiatanUjianCbt,
        JadwalUjianCbt $jadwalUjianCbt,
        RuangKegiatanUjianCbt $ruangKegiatanUjianCbt,
        SinkronkanPelaksanaanUjianTerpusat $sinkronisasi,
        NotifikasiUjianTerpusatService $notifikasi,
    ) {
        abort_unless($kegiatanUjianCbt->dapatDiaksesOleh($request->user()), 403);
        abort_unless((int) $jadwalUjianCbt->kegiatan_ujian_cbt_id === (int) $kegiatanUjianCbt->id, 404);
        abort_unless((int) $ruangKegiatanUjianCbt->kegiatan_ujian_cbt_id === (int) $kegiatanUjianCbt->id, 404);

        $ruangDipakai = $kegiatanUjianCbt->kelompokPesertaKegiatanUjianCbt()
            ->where('tingkat', $jadwalUjianCbt->tingkat)
            ->whereHas('ruangKegiatanUjianCbt', fn ($query) => $query->whereKey($ruangKegiatanUjianCbt->id))
            ->exists();
        abort_unless($ruangDipakai, 404);

        $data = $request->validate([
            'peran_pengawas' => ['required', Rule::in(['utama', 'pendamping'])],
            'pegawai_pengganti_id' => ['required', 'integer', Rule::exists('pegawai', 'id')->where('aktif', true)],
            'alasan' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'pegawai_pengganti_id.required' => 'Pilih pegawai yang menjadi pengawas pengganti.',
            'alasan.required' => 'Alasan penggantian wajib ditulis agar riwayat tugas jelas.',
            'alasan.min' => 'Alasan penggantian perlu ditulis sedikit lebih jelas.',
        ]);

        [$pengawasLama, $pengawasBaru] = DB::transaction(function () use (
            $data,
            $jadwalUjianCbt,
            $ruangKegiatanUjianCbt,
            $request,
        ) {
            $penugasan = PengawasRuangUjianTerpusat::query()
                ->where('jadwal_ujian_cbt_id', $jadwalUjianCbt->id)
                ->where('ruang_kegiatan_ujian_cbt_id', $ruangKegiatanUjianCbt->id)
                ->lockForUpdate()
                ->firstOrFail();
            $kolomDiganti = $data['peran_pengawas'] === 'utama'
                ? 'pengawas_utama_pegawai_id'
                : 'pengawas_pendamping_pegawai_id';
            $kolomLain = $data['peran_pengawas'] === 'utama'
                ? 'pengawas_pendamping_pegawai_id'
                : 'pengawas_utama_pegawai_id';
            $pegawaiLamaId = (int) ($penugasan->{$kolomDiganti} ?? 0);
            $pegawaiBaruId = (int) $data['pegawai_pengganti_id'];

            if ($pegawaiLamaId < 1) {
                throw ValidationException::withMessages([
                    'peran_pengawas' => 'Posisi tersebut belum memiliki pengawas. Gunakan form penugasan biasa untuk mengisinya.',
                ]);
            }

            if ($pegawaiLamaId === $pegawaiBaruId) {
                throw ValidationException::withMessages([
                    'pegawai_pengganti_id' => 'Pengawas pengganti harus berbeda dari pengawas sebelumnya.',
                ]);
            }

            if ((int) ($penugasan->{$kolomLain} ?? 0) === $pegawaiBaruId) {
                throw ValidationException::withMessages([
                    'pegawai_pengganti_id' => 'Pegawai ini sudah bertugas pada posisi pengawas lainnya di ruang yang sama.',
                ]);
            }

            $this->pastikanPengawasTidakBentrok(
                $jadwalUjianCbt,
                $ruangKegiatanUjianCbt,
                [$pegawaiBaruId],
                'pegawai_pengganti_id',
            );

            $pengawasLama = Pegawai::query()->findOrFail($pegawaiLamaId);
            $pengawasBaru = Pegawai::query()->findOrFail($pegawaiBaruId);

            RiwayatPergantianPengawasUjian::query()->create([
                'pengawas_ruang_ujian_terpusat_id' => $penugasan->id,
                'jadwal_ujian_cbt_id' => $jadwalUjianCbt->id,
                'ruang_kegiatan_ujian_cbt_id' => $ruangKegiatanUjianCbt->id,
                'peran_pengawas' => $data['peran_pengawas'],
                'pegawai_lama_id' => $pengawasLama->id,
                'pegawai_baru_id' => $pengawasBaru->id,
                'alasan' => trim($data['alasan']),
                'diganti_oleh_pengguna_id' => $request->user()?->id,
                'diganti_pada' => now(),
            ]);

            $penugasan->update([
                $kolomDiganti => $pengawasBaru->id,
                'ditugaskan_oleh_pengguna_id' => $request->user()?->id,
            ]);

            return [$pengawasLama, $pengawasBaru];
        });

        $sinkronisasi->sinkronkanJadwal($jadwalUjianCbt->fresh(), $request->user());
        $notifikasi->kirimPenggantianPengawas(
            $jadwalUjianCbt,
            $ruangKegiatanUjianCbt,
            $pengawasLama,
            $pengawasBaru,
            $data['peran_pengawas'],
            trim($data['alasan']),
        );

        return back()->with(
            'berhasil',
            "Pengawas {$ruangKegiatanUjianCbt->nama} berhasil diganti dari {$pengawasLama->nama_lengkap} menjadi {$pengawasBaru->nama_lengkap}.",
        );
    }

    private function jumlahPerluKoreksiManual(int $ujianId): int
    {
        return JawabanPesertaUjianCbt::query()
            ->whereNotNull('jawaban')
            ->whereNull('skor')
            ->whereHas('pesertaUjianCbt', fn ($query) => $query->where('ujian_cbt_id', $ujianId))
            ->whereHas('soalCbt', fn ($query) => $query->whereNotIn('jenis_soal', KoreksiOtomatisCbtService::JENIS_OTOMATIS))
            ->count();
    }

    private function pastikanBolehAturSusulan(
        Request $request,
        KegiatanUjianCbt $kegiatanUjianCbt,
        JadwalUjianCbt $jadwalUjianCbt,
    ): void {
        abort_unless($kegiatanUjianCbt->dapatDiaksesOleh($request->user()), 403);
        abort_unless($request->user()->memilikiIzin(['cbt.panitia', 'cbt.kelola']), 403);
        abort_unless((int) $jadwalUjianCbt->kegiatan_ujian_cbt_id === (int) $kegiatanUjianCbt->id, 404);
        abort_unless($jadwalUjianCbt->ujian_cbt_id, 422, 'Paket soal untuk jadwal ini belum diterbitkan.');

        $jadwalUjianCbt->ujianCbt()->firstOrFail();
    }

    private function buatTokenSusulan(): string
    {
        do {
            $token = (string) random_int(100000, 999999);
        } while (PesertaUjianCbt::query()
            ->where('status_susulan', 'dijadwalkan')
            ->where('token_susulan', $token)
            ->exists());

        return $token;
    }

    private function pastikanPilihanPengawasMassalTidakBerulang(
        Collection $nilaiPerRuang,
        Collection $daftarRuang,
    ): void {
        $pemakaian = [];

        foreach ($nilaiPerRuang as $ruangId => $nilai) {
            foreach (['pengawas_utama_pegawai_id', 'pengawas_pendamping_pegawai_id'] as $kolom) {
                $pegawaiId = (int) ($nilai[$kolom] ?? 0);
                if ($pegawaiId === 0) {
                    continue;
                }

                if (isset($pemakaian[$pegawaiId])) {
                    throw ValidationException::withMessages([
                        "ruang.{$ruangId}.{$kolom}" => 'Pengawas yang sama sudah dipilih untuk '
                            .$pemakaian[$pegawaiId].' pada jadwal ini.',
                    ]);
                }

                $pemakaian[$pegawaiId] = $daftarRuang->get($ruangId)?->nama ?: 'ruang lain';
            }
        }
    }

    private function pastikanPengawasTidakBentrok(
        JadwalUjianCbt $jadwal,
        RuangKegiatanUjianCbt $ruang,
        array $pegawaiIds,
        string $kunciValidasi = 'pengawas_utama_pegawai_id',
    ): void {
        $pegawaiIds = collect($pegawaiIds)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($pegawaiIds->isEmpty()) {
            return;
        }

        $bentrok = PengawasRuangUjianTerpusat::query()
            ->where(function ($query) use ($jadwal, $ruang) {
                $query->where('jadwal_ujian_cbt_id', '!=', $jadwal->id)
                    ->orWhere('ruang_kegiatan_ujian_cbt_id', '!=', $ruang->id);
            })
            ->where(function ($query) use ($pegawaiIds) {
                $query->whereIn('pengawas_utama_pegawai_id', $pegawaiIds)
                    ->orWhereIn('pengawas_pendamping_pegawai_id', $pegawaiIds);
            })
            ->whereHas('jadwalUjianCbt', fn ($query) => $query
                ->whereDate('tanggal', $jadwal->tanggal)
                ->where('waktu_mulai', '<', $jadwal->waktu_selesai)
                ->where('waktu_selesai', '>', $jadwal->waktu_mulai))
            ->with(['jadwalUjianCbt.mataPelajaran', 'ruangKegiatanUjianCbt'])
            ->first();

        if ($bentrok) {
            throw ValidationException::withMessages([
                $kunciValidasi => 'Pengawas sudah bertugas pada '
                    .($bentrok->jadwalUjianCbt?->mataPelajaran?->nama ?: 'mata pelajaran lain')
                    .' di '.($bentrok->ruangKegiatanUjianCbt?->nama ?: 'ruang lain')
                    .' pukul '.($bentrok->jadwalUjianCbt?->labelWaktu() ?: '-').'.',
            ]);
        }

        $mulai = Carbon::parse($jadwal->tanggal?->toDateString().' '.$jadwal->waktu_mulai);
        $selesai = Carbon::parse($jadwal->tanggal?->toDateString().' '.$jadwal->waktu_selesai);
        $susulanBentrok = PesertaUjianCbt::query()
            ->where('status_susulan', 'dijadwalkan')
            ->whereIn('pengawas_susulan_pegawai_id', $pegawaiIds)
            ->where('susulan_mulai', '<', $selesai)
            ->where('susulan_selesai', '>', $mulai)
            ->with('ujianCbt.mataPelajaran')
            ->first();

        if ($susulanBentrok) {
            throw ValidationException::withMessages([
                $kunciValidasi => 'Pengawas sudah bertugas pada ujian susulan '
                    .($susulanBentrok->ujianCbt?->mataPelajaran?->nama ?: 'lainnya')
                    .' di '.($susulanBentrok->ruang_susulan ?: 'ruang lain')
                    .' pukul '.$susulanBentrok->susulan_mulai?->format('H:i').'-'.$susulanBentrok->susulan_selesai?->format('H:i').'.',
            ]);
        }
    }
}
