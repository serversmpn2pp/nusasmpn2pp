<?php

namespace App\Services\Nilai;

use App\Models\AnggotaKelas;
use App\Models\KomponenNilai;
use App\Models\NilaiSiswa;
use App\Models\Pengguna;
use App\Models\PesertaUjianCbt;
use App\Models\RiwayatRemedialSts;
use App\Models\UjianCbt;
use App\Services\Cbt\TerapkanNilaiCbtService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RemedialStsService
{
    public function __construct(
        private readonly InputNilaiService $inputNilai,
        private readonly NilaiPenggantiCbtService $kebijakanCbt,
        private readonly TerapkanNilaiCbtService $nilaiCbt,
        private readonly PublikasiNilaiService $publikasi,
    ) {}

    public function konteks(KomponenNilai $komponen, bool $kunci = false): ?array
    {
        if ($komponen->jenis_komponen !== 'sts') {
            return null;
        }

        $tautan = $komponen->kelasUjianCbt()->with('ujianCbt.jenisUjianCbt')->get();
        $tautanSts = $tautan->first(fn ($item) => $item->ujianCbt?->alur === 'terpusat' && $item->ujianCbt->jenisUjianCbt?->kode === 'STS');
        if (! $tautanSts) {
            return null;
        }

        $komponen->loadMissing('guruMataPelajaran.mataPelajaran');
        $guru = $komponen->guruMataPelajaran;
        $terkunci = fn (string $alasan) => ['alasan' => $alasan];
        $ujian = $tautanSts->ujianCbt;
        if ($tautan->count() !== 1 || ! $komponen->aktif || ! $guru?->aktif || $guru->mataPelajaran?->menggunakanPredikat()
            || (int) $tautanSts->kelas_id !== (int) $guru->kelas_id) {
            return $terkunci('Komponen harus terhubung ke satu paket STS CBT yang sesuai dengan kelas, mapel, dan semester ini.');
        }

        $jadwal = $ujian->jadwalUjianCbt()->where('status', '!=', 'dibatalkan')
            ->whereHas('kelas', fn ($query) => $query->whereKey($guru->kelas_id))
            ->orderBy('id')->when($kunci, fn ($query) => $query->lockForUpdate())->get();
        if ($kunci) {
            $ujian = UjianCbt::query()->with('jenisUjianCbt')->lockForUpdate()->findOrFail($ujian->id);
            if (! $tautanSts->newQuery()->whereKey($tautanSts->id)->where('komponen_nilai_id', $komponen->id)
                ->where('ujian_cbt_id', $ujian->id)->where('kelas_id', $guru->kelas_id)->exists()) {
                return $terkunci('Paket STS CBT telah berubah. Muat ulang halaman.');
            }
        }
        if ($ujian->jenisUjianCbt?->kode !== 'STS' || (int) $ujian->tahun_pelajaran_id !== (int) $guru->tahun_pelajaran_id
            || (int) $ujian->mata_pelajaran_id !== (int) $guru->mata_pelajaran_id || $ujian->semester !== $komponen->semester) {
            return $terkunci('Paket STS CBT tidak sesuai dengan tahun pelajaran, mapel, atau semester komponen ini.');
        }
        $jadwal = $jadwal->count() === 1 ? $jadwal->first() : null;
        $alasan = match (true) {
            $jadwal === null || ! $this->kebijakanCbt->jadwalBerakhir($jadwal, $ujian) => 'Jadwal STS CBT belum berakhir atau tidak sesuai dengan kelas ini.',
            ! $ujian->hasil_difinalisasi_pada => 'Finalisasikan hasil STS CBT terlebih dahulu.',
            default => null,
        };

        return ['alasan' => $alasan, 'tautan' => $tautanSts->setRelation('ujianCbt', $ujian), 'jadwal' => $jadwal];
    }

    public function daftar(KomponenNilai $komponen, array $konteks, bool $denganSidik = false): Collection
    {
        $anggota = $this->anggotaAktif($komponen)->with('siswa')->orderByRaw('nomor_absen IS NULL')
            ->orderBy('nomor_absen')->orderBy('id')->get();

        return $this->susunBaris($komponen, $konteks, $anggota, $denganSidik);
    }

    private function susunBaris(KomponenNilai $komponen, array $konteks, Collection $anggota, bool $denganSidik, bool $kunci = false): Collection
    {
        $peserta = $this->peserta($konteks)->whereIntegerInRaw('anggota_kelas_id', $anggota->pluck('id'))
            ->orderBy('id')->when($kunci, fn ($query) => $query->lockForUpdate())->get()->keyBy('anggota_kelas_id');
        $nilai = $komponen->nilaiSiswa()->whereIntegerInRaw('siswa_id', $anggota->pluck('siswa_id'))
            ->orderBy('id')->when($kunci, fn ($query) => $query->lockForUpdate())->get()->keyBy('siswa_id');
        $jumlahRujukan = PesertaUjianCbt::query()->whereIntegerInRaw('nilai_siswa_id', $nilai->pluck('id'))
            ->select('nilai_siswa_id')->selectRaw('count(*) as jumlah')->groupBy('nilai_siswa_id')->pluck('jumlah', 'nilai_siswa_id');
        $riwayat = $denganSidik ? RiwayatRemedialSts::query()->whereIntegerInRaw('nilai_siswa_id', $nilai->pluck('id'))
            ->select('nilai_siswa_id')->selectRaw('max(id) as terakhir')->groupBy('nilai_siswa_id')->pluck('terakhir', 'nilai_siswa_id') : collect();

        $baris = $anggota->map(function (AnggotaKelas $item) use ($peserta, $nilai, $jumlahRujukan) {
            $hasil = $nilai->get($item->siswa_id);
            $p = $peserta->get($item->id);
            $rujukan = (int) $jumlahRujukan->get($hasil?->id);

            return ['anggota' => $item, 'peserta' => $p, 'nilai' => $hasil,
                'cbt_terhubung' => $rujukan === 1 && $p?->nilai_diterapkan_pada && (int) $p->nilai_siswa_id === (int) $hasil->id,
                'calon_pengganti' => $hasil?->nilai !== null && $rujukan === 0
                    && ! str_starts_with((string) $hasil->catatan, 'Diterapkan dari CBT ')];
        });

        $perluCekCbt = $baris->filter(fn ($row) => $row['cbt_terhubung'] && $row['nilai']->nilai !== null
            && $row['nilai']->updated_at?->gt($row['peserta']->nilai_diterapkan_pada));
        $hasilUjian = $this->nilaiCbt->nilaiJawabanTersimpan($konteks['tautan']->ujianCbt, $perluCekCbt->pluck('peserta.id'));
        $calonPengganti = $baris->where('calon_pengganti', true)->pluck('anggota');
        $statusPengganti = $calonPengganti->isEmpty() ? collect()
            : ($this->kebijakanCbt->konteks($komponen, $calonPengganti, kunci: $kunci)['per_siswa'] ?? collect());
        $riwayatPengganti = $calonPengganti->isEmpty() ? collect() : $this->riwayatPengganti($komponen, $calonPengganti);

        return $baris->map(function (array $row) use ($konteks, $hasilUjian, $statusPengganti, $riwayatPengganti, $riwayat, $denganSidik) {
            $hasil = $row['nilai'];
            $p = $row['peserta'];
            $siswaId = $row['anggota']->siswa_id;
            $angka = $hasil?->nilai;
            $valid = $angka !== null && (float) $angka >= 0 && (float) $angka <= 100;
            // A later row timestamp alone does not prove that the applied score changed.
            $cbt = $valid && $row['cbt_terhubung'] && (! $hasil->updated_at?->gt($p->nilai_diterapkan_pada)
                || $this->nilaiSama($angka, $hasilUjian->get($p->id)));
            $pengganti = $riwayatPengganti->get($siswaId);
            $status = $statusPengganti->get($siswaId);
            $cocokRiwayat = $row['calon_pengganti'] && $p && (int) $pengganti?->peserta_ujian_cbt_id === (int) $p->id
                && $this->nilaiSama($angka, $pengganti?->nilai_sesudah);
            $tanpaCbt = $p && (int) ($status['peserta_id'] ?? 0) === (int) $p->id && $status['alasan'] === null;

            $sumber = match (true) {
                $cbt => 'cbt',
                $row['calon_pengganti'] && ($cocokRiwayat || $tanpaCbt) => 'pengganti_manual',
                default => null,
            };
            $alasan = $konteks['alasan'] ?? match (true) {
                $angka === null => 'Nilai STS belum tersedia.',
                ! $valid => 'Nilai awal di luar rentang 0 sampai 100.',
                $p?->menungguPenyelesaianSusulan() => 'Menunggu penyelesaian susulan CBT.',
                $cbt && $p->status === 'selesai' => null,
                $tanpaCbt && $cocokRiwayat => null,
                $row['cbt_terhubung'] && $hasilUjian->get($p->id) !== null && ! $cbt => 'Nilai awal berbeda dari hasil CBT. Perlu verifikasi.',
                $sumber === 'pengganti_manual' => 'Nilai pengganti atau status ujian perlu diverifikasi.',
                default => 'Sumber nilai belum terverifikasi.',
            };
            $boleh = $alasan === null;
            $tanggalAwal = $boleh && $denganSidik ? max(
                $konteks['jadwal']->tanggal->toDateString(),
                $p->waktu_selesai?->toDateString() ?? '',
            ) : null;
            $sidik = $boleh && $denganSidik ? hash('sha256', json_encode([
                $p->id, $p->nilai_diterapkan_pada?->toISOString(), $sumber, $tanggalAwal,
                $hasil->id, $angka, $hasil->updated_at?->toISOString(), $hasil->nilai_remedial_sts,
                $pengganti?->id, $riwayat->get($hasil->id),
            ], JSON_THROW_ON_ERROR)) : null;

            return [...$row, 'sumber' => $sumber, 'alasan' => $alasan, 'boleh' => $boleh, 'tanggal_awal' => $tanggalAwal, 'sidik' => $sidik];
        });
    }

    private function riwayatPengganti(KomponenNilai $komponen, Collection $anggota): Collection
    {
        $terakhir = DB::table('riwayat_nilai_pengganti_cbt')->where('komponen_nilai_id', $komponen->id)
            ->whereIntegerInRaw('siswa_id', $anggota->pluck('siswa_id'))->selectRaw('max(id)')->groupBy('siswa_id');

        return DB::table('riwayat_nilai_pengganti_cbt')->whereIn('id', $terakhir)
            ->get(['id', 'siswa_id', 'peserta_ujian_cbt_id', 'nilai_sesudah'])->keyBy('siswa_id');
    }

    private function nilaiSama(string $nilai, mixed $pembanding): bool
    {
        return $pembanding !== null && (float) $nilai === (float) $pembanding;
    }

    public function simpan(Pengguna $pengguna, int $komponenId, int $anggotaId, array $data): array
    {
        $hasil = $this->simpanPerubahan($pengguna, $komponenId, [$anggotaId => $data]);

        return ['nilai_dipakai' => $hasil['nilai_dipakai'][$anggotaId], 'kembali_draf' => $hasil['kembali_draf']];
    }

    public function simpanKolektif(Pengguna $pengguna, int $komponenId, array $perSiswa, string $tanggal, string $alasan): array
    {
        if ($perSiswa === []) {
            $this->tolak('Isi nilai remedial minimal untuk satu siswa.');
        }
        $perubahan = array_map(fn ($row) => [...$row, 'aksi' => 'simpan', 'tanggal_remedial' => $tanggal, 'alasan' => $alasan], $perSiswa);

        return $this->simpanPerubahan($pengguna, $komponenId, $perubahan, kolektif: true);
    }

    private function simpanPerubahan(Pengguna $pengguna, int $komponenId, array $perubahan, bool $kolektif = false): array
    {
        return DB::transaction(function () use ($pengguna, $komponenId, $perubahan, $kolektif) {
            $komponen = $this->inputNilai->queryKomponenDalamCakupan($pengguna)
                ->where('aktif', true)->lockForUpdate()->findOrFail($komponenId);
            $konteks = $this->konteks($komponen, kunci: true);
            abort_unless($konteks !== null, 404);
            if ($konteks['alasan']) {
                $this->tolak($konteks['alasan']);
            }

            $anggota = $this->anggotaAktif($komponen)->whereKey(array_keys($perubahan))->orderBy('id')->lockForUpdate()->get();
            abort_unless($anggota->count() === count($perubahan), 404);
            $baris = $this->susunBaris($komponen, $konteks, $anggota, denganSidik: true, kunci: true)->keyBy('anggota.id');

            $kesalahan = [];
            foreach ($perubahan as $id => $data) {
                $row = $baris->get($id);
                $kolom = $kolektif ? "siswa.{$id}.nilai_remedial" : 'remedial';
                if (! $row['boleh']) {
                    $kesalahan[$kolom] = $row['alasan'];
                } elseif (! hash_equals($row['sidik'], $data['sidik'])) {
                    $kesalahan[$kolom] = 'Nilai atau remedial sudah berubah. Muat ulang halaman sebelum menyimpan.';
                } elseif ($data['aksi'] === 'batalkan') {
                    if ($row['nilai']->nilai_remedial_sts === null) {
                        $kesalahan[$kolom] = 'Belum ada remedial aktif yang dapat dibatalkan.';
                    }
                } elseif ($data['tanggal_remedial'] < $row['tanggal_awal']) {
                    $kesalahan[$kolektif ? $kolom : 'tanggal_remedial'] = 'Tanggal remedial tidak boleh sebelum tanggal ujian atau penyelesaian STS.';
                }
            }
            if ($kesalahan !== []) {
                throw ValidationException::withMessages($kesalahan);
            }

            $nilaiDipakai = [];
            $jumlahBerubah = 0;
            foreach ($perubahan as $id => $data) {
                $row = $baris->get($id);
                $nilaiLama = $row['nilai']->nilaiAkademik();
                $nilaiDipakai[$id] = $this->catat($row['nilai'], $row['peserta'], $row['sumber'], $pengguna, $data);
                if ($nilaiDipakai[$id] !== $nilaiLama) {
                    $jumlahBerubah++;
                }
            }

            return [
                'jumlah' => count($perubahan),
                'jumlah_berubah' => $jumlahBerubah,
                'nilai_dipakai' => $nilaiDipakai,
                'kembali_draf' => $jumlahBerubah > 0 && $this->publikasi->tandaiDraf($komponen->guru_mata_pelajaran_id, $komponen->semester),
            ];
        }, 3);
    }

    private function catat(NilaiSiswa $nilai, PesertaUjianCbt $peserta, string $sumber, Pengguna $pengguna, array $data): string
    {
        $batal = $data['aksi'] === 'batalkan';
        $sebelum = $nilai->nilai_remedial_sts;
        // Keep the original assessment grade and its timestamp intact.
        NilaiSiswa::withoutTimestamps(fn () => $nilai->forceFill([
            'nilai_remedial_sts' => $batal ? null : $data['nilai_remedial'],
        ])->save());
        $nilaiDipakai = $nilai->nilaiAkademik();
        RiwayatRemedialSts::create([
            'nilai_siswa_id' => $nilai->id,
            'komponen_nilai_id' => $nilai->komponen_nilai_id,
            'siswa_id' => $nilai->siswa_id,
            'peserta_ujian_cbt_id' => $peserta->id,
            'dicatat_oleh_pengguna_id' => $pengguna->id,
            'nilai_awal' => $nilai->nilai,
            'sumber_nilai_awal' => $sumber,
            'nilai_remedial_sebelum' => $sebelum,
            'nilai_remedial' => $nilai->nilai_remedial_sts,
            'nilai_dipakai' => $nilaiDipakai,
            'tanggal_remedial' => $batal ? null : $data['tanggal_remedial'],
            'alasan' => $data['alasan'],
        ]);

        return $nilaiDipakai;
    }

    private function anggotaAktif(KomponenNilai $komponen): Builder
    {
        $guru = $komponen->guruMataPelajaran;

        return AnggotaKelas::query()->where('kelas_id', $guru->kelas_id)
            ->where('tahun_pelajaran_id', $guru->tahun_pelajaran_id)->where('status_keanggotaan', 'aktif');
    }

    private function peserta(array $konteks): Builder
    {
        $tautan = $konteks['tautan'];

        return PesertaUjianCbt::query()->where('ujian_cbt_id', $tautan->ujian_cbt_id)->where('kelas_ujian_cbt_id', $tautan->id);
    }

    private function tolak(string $pesan): never
    {
        throw ValidationException::withMessages(['remedial' => $pesan]);
    }
}
