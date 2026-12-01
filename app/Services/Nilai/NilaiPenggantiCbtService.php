<?php

namespace App\Services\Nilai;

use App\Models\JadwalUjianCbt;
use App\Models\KomponenNilai;
use App\Models\NilaiSiswa;
use App\Models\Pengguna;
use App\Models\PesertaUjianCbt;
use App\Models\UjianCbt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class NilaiPenggantiCbtService
{
    public const SISWA_BELUM_TERKONFIRMASI = 'Ketidakhadiran pada CBT belum terkonfirmasi.';

    private const STATUS_ABSEN = ['sakit', 'izin', 'alfa'];

    public function konteks(KomponenNilai $komponen, Collection $anggotaKelas, bool $kunci = false): ?array
    {
        $tautan = $komponen->kelasUjianCbt()->with('ujianCbt')->orderBy('id')->get();
        $terkunci = fn (string $alasan) => ['alasan' => $alasan, 'per_siswa' => collect()];
        if (! $tautan->contains(fn ($item) => $item->ujianCbt?->alur === 'terpusat')) {
            return $komponen->dikelola_cbt_terpusat ? $terkunci(KomponenNilai::CBT_BELUM_TERTAUT) : null;
        }

        $komponen->loadMissing('guruMataPelajaran.mataPelajaran');
        $guru = $komponen->guruMataPelajaran;
        if (! $guru || $guru->mataPelajaran?->menggunakanPredikat()) {
            return $terkunci('Komponen ini tidak mendukung nilai pengganti CBT.');
        }

        $paketIds = $tautan->pluck('ujian_cbt_id')->unique();
        $jadwalPerPaket = JadwalUjianCbt::query()->whereIntegerInRaw('ujian_cbt_id', $paketIds)
            ->orderBy('id')->when($kunci, fn ($query) => $query->lockForUpdate())
            ->get()->groupBy('ujian_cbt_id');
        // A shared component stays locked until every linked exam has ended.
        foreach ($tautan as $item) {
            $paket = $item->ujianCbt;
            $jadwal = $jadwalPerPaket->get($item->ujian_cbt_id, collect())->whereIn('status', ['siap', 'selesai']);
            if (! $paket || $paket->alur !== 'terpusat' || (int) $item->kelas_id !== (int) $guru->kelas_id
                || (int) $paket->tahun_pelajaran_id !== (int) $guru->tahun_pelajaran_id
                || (int) $paket->mata_pelajaran_id !== (int) $guru->mata_pelajaran_id
                || $paket->semester !== $komponen->semester || $jadwal->isEmpty()) {
                return $terkunci('Jadwal dan komponen nilai CBT belum sesuai.');
            }
            if ($jadwal->contains(fn (JadwalUjianCbt $jadwal) => ! $this->jadwalBerakhir($jadwal, $paket))) {
                return $terkunci('Jadwal CBT belum berakhir.');
            }
        }

        $anggota = $anggotaKelas->where('tahun_pelajaran_id', $guru->tahun_pelajaran_id)->unique('siswa_id');
        $peserta = $this->denganBuktiPengerjaan(PesertaUjianCbt::query())
            ->whereIntegerInRaw('ujian_cbt_id', $paketIds)
            ->whereHas('anggotaKelas', fn ($query) => $query->whereIntegerInRaw('siswa_id', $anggota->pluck('siswa_id')))
            ->with(['anggotaKelas:id,siswa_id', 'sesiUjianCbt:id,waktu_selesai'])
            ->orderBy('id')->when($kunci, fn ($query) => $query->lockForUpdate())->get()
            ->groupBy(fn (PesertaUjianCbt $item) => $item->anggotaKelas->siswa_id);

        return ['alasan' => null, 'per_siswa' => $anggota->mapWithKeys(function ($anggota) use ($tautan, $peserta) {
            $riwayatPeserta = $peserta->get($anggota->siswa_id, collect());
            $alasan = null;
            $pesertaId = null;
            if ($riwayatPeserta->contains(fn (PesertaUjianCbt $item) => $this->pernahMengerjakan($item))) {
                $alasan = 'Siswa sudah mengerjakan CBT. Koreksi melalui Hasil Ujian CBT.';
            } elseif ($tautan->contains(fn ($item) => ! $riwayatPeserta->contains('kelas_ujian_cbt_id', $item->id))) {
                $alasan = self::SISWA_BELUM_TERKONFIRMASI;
            } else {
                foreach ($riwayatPeserta as $item) {
                    $alasan = $this->alasanPeserta($item);
                    if ($alasan !== null) {
                        break;
                    }
                    $pesertaId ??= $item->id;
                }
            }

            return [$anggota->siswa_id => ['alasan' => $alasan, 'peserta_id' => $pesertaId]];
        })];
    }

    public function alasanTerkunci(array $konteks, int $siswaId, ?NilaiSiswa $nilai = null): ?string
    {
        if (str_starts_with((string) $nilai?->catatan, 'Diterapkan dari CBT ')) {
            return 'Nilai hasil CBT tidak dapat ditimpa.';
        }
        if ($nilai?->nilai_remedial_sts !== null) {
            return 'Batalkan remedial STS aktif sebelum mengubah nilai awal.';
        }

        return $konteks['per_siswa']->has($siswaId)
            ? $konteks['per_siswa']->get($siswaId)['alasan']
            : ($konteks['alasan'] ?? self::SISWA_BELUM_TERKONFIRMASI);
    }

    public function simpan(Pengguna $pengguna, KomponenNilai $komponen, array $konteks, array $data): bool
    {
        if (filled($data['predikat'] ?? [])) {
            throw ValidationException::withMessages(['komponen_nilai_id' => 'Komponen CBT hanya menerima nilai angka.']);
        }

        $berubah = false;
        $catatan = $data['catatan'] ?? [];
        if (array_diff_key($catatan, $data['nilai'] ?? []) !== []) {
            throw ValidationException::withMessages(['nilai' => 'Kirim nilai dan alasannya untuk siswa yang sama.']);
        }
        foreach ($data['nilai'] ?? [] as $siswaId => $masukan) {
            if (! is_int($siswaId) || $siswaId < 1) {
                throw ValidationException::withMessages(['nilai' => 'Identitas siswa tidak valid.']);
            }
            $lama = NilaiSiswa::query()->where('komponen_nilai_id', $komponen->id)
                ->where('siswa_id', $siswaId)->lockForUpdate()->first();
            $alasanTerkunci = $this->alasanTerkunci($konteks, $siswaId, $lama);
            if ($alasanTerkunci !== null) {
                throw ValidationException::withMessages(["nilai.$siswaId" => $alasanTerkunci]);
            }

            $nilai = $masukan === null || $masukan === '' ? null : round((float) $masukan, 2);
            $alasan = trim((string) ($catatan[$siswaId] ?? ''));
            $nilaiLama = $lama?->nilai === null ? null : (float) $lama->nilai;

            if (($nilai === $nilaiLama && $alasan === trim((string) $lama?->catatan))
                || ($nilai === null && $nilaiLama === null && $alasan === '')) {
                continue;
            }

            if ($nilai === null && $nilaiLama === null) {
                throw ValidationException::withMessages(["nilai.$siswaId" => 'Isi nilai pengganti untuk menyimpan alasan.']);
            }

            if ($alasan === '') {
                throw ValidationException::withMessages(["catatan.$siswaId" => 'Isi alasan untuk perubahan nilai pengganti.']);
            }

            if ($nilai === null) {
                $lama->delete();
            } else {
                NilaiSiswa::query()->updateOrCreate(
                    ['komponen_nilai_id' => $komponen->id, 'siswa_id' => $siswaId],
                    ['nilai' => $nilai, 'predikat' => null, 'catatan' => $alasan],
                );
            }

            DB::table('riwayat_nilai_pengganti_cbt')->insert([
                'komponen_nilai_id' => $komponen->id,
                'siswa_id' => $siswaId,
                'peserta_ujian_cbt_id' => $konteks['per_siswa']->get($siswaId)['peserta_id'],
                'dicatat_oleh_pengguna_id' => $pengguna->id,
                'nilai_sebelum' => $nilaiLama,
                'nilai_sesudah' => $nilai,
                'alasan' => $alasan,
                'created_at' => now(),
            ]);
            $berubah = true;
        }

        return $berubah;
    }

    public function denganBuktiPengerjaan(Builder $peserta): Builder
    {
        return $peserta->withExists([
            'jawabanPesertaUjianCbt as memiliki_jawaban_nyata' => fn ($query) => $query->where(fn ($jawaban) => $jawaban
                ->whereNotNull('jawaban')->orWhereNotNull('waktu_dijawab')->orWhere('skor', '!=', 0)),
            'riwayatPembukaanSusulanCbt',
            'riwayatWaktuTambahanUjianCbt',
        ]);
    }

    public function jadwalBerakhir(JadwalUjianCbt $jadwal, UjianCbt $paket): bool
    {
        return $paket->alur === 'terpusat' && in_array($jadwal->status, ['siap', 'selesai'], true)
            && in_array($paket->status, ['terjadwal', 'berlangsung', 'selesai'], true)
            && filled($jadwal->tanggal) && filled($jadwal->waktu_selesai) && $paket->tanggal_selesai
            && $paket->tanggal_selesai->isPast()
            && Carbon::parse($jadwal->tanggal->toDateString().' '.$jadwal->waktu_selesai)->isPast();
    }

    public function dapatTetapkanTanpaSusulan(PesertaUjianCbt $peserta): bool
    {
        return in_array($peserta->status_susulan, [null, 'menunggu_jadwal', 'dibatalkan'], true)
            && $this->absenTanpaPengerjaan($peserta)
            && ! $this->waktuMasihAktif($peserta);
    }

    public function nilaiPenggantiSudahTerisi(PesertaUjianCbt $peserta): bool
    {
        $komponenId = $peserta->kelasUjianCbt?->komponen_nilai_id;
        $siswaId = $peserta->anggotaKelas?->siswa_id;

        return $komponenId && $siswaId && NilaiSiswa::query()
            ->where('komponen_nilai_id', $komponenId)->where('siswa_id', $siswaId)->whereNotNull('nilai')
            ->whereExists(fn ($query) => $query->from('riwayat_nilai_pengganti_cbt')
                ->where('komponen_nilai_id', $komponenId)->where('siswa_id', $siswaId)->whereNotNull('nilai_sesudah'))
            ->exists();
    }

    private function pernahMengerjakan(PesertaUjianCbt $peserta): bool
    {
        return in_array($peserta->status, ['sedang_mengerjakan', 'selesai'], true)
            || $peserta->status_susulan === 'selesai'
            || $peserta->waktu_mulai || $peserta->waktu_selesai || $peserta->cara_selesai
            || $peserta->selesai_otomatis_pada || $peserta->nilai_siswa_id || $peserta->nilai_diterapkan_pada
            || $peserta->memiliki_jawaban_nyata || $peserta->riwayat_pembukaan_susulan_cbt_exists
            || $peserta->riwayat_waktu_tambahan_ujian_cbt_exists;
    }

    private function absenTanpaPengerjaan(PesertaUjianCbt $peserta): bool
    {
        return in_array($peserta->status, ['aktif', 'nonaktif'], true)
            && in_array($peserta->status_kehadiran_ujian, self::STATUS_ABSEN, true)
            && ! $this->pernahMengerjakan($peserta);
    }

    private function waktuMasihAktif(PesertaUjianCbt $peserta): bool
    {
        return $peserta->sesiUjianCbt?->waktu_selesai?->gte(now()) || $peserta->waktu_tambahan_sampai?->gte(now());
    }

    private function alasanPeserta(PesertaUjianCbt $peserta): ?string
    {
        if ($this->waktuMasihAktif($peserta)) {
            return 'Waktu ujian siswa belum berakhir.';
        }
        if (! $this->absenTanpaPengerjaan($peserta)) {
            return self::SISWA_BELUM_TERKONFIRMASI;
        }

        return in_array($peserta->status_susulan, [null, PesertaUjianCbt::TANPA_SUSULAN_CBT], true)
            ? null : 'Keputusan ujian susulan siswa belum selesai.';
    }
}
