<?php

namespace App\Services\Mobile;

use App\Models\Pengguna;
use App\Services\Cbt\DaftarUjianSiswaService;
use App\Services\Cbt\RingkasanPusatCbtService;

class PusatCbtMobileService
{
    private const IZIN_PENGELOLAAN = [
        'cbt.lihat',
        'cbt.kelola',
        'cbt.soal_kelola',
        'cbt.presensi',
        'cbt.asesmen_kelola',
        'cbt.panitia',
        'cbt.terpusat_lihat',
    ];

    public function __construct(
        private DaftarUjianSiswaService $daftarUjianSiswa,
        private RingkasanPusatCbtService $ringkasanPusatCbt,
        private TugasPengawasUjianMobileService $tugasPengawas,
    ) {}

    public function siapkan(Pengguna $pengguna): array
    {
        $pengguna->loadMissing('daftarPeran.izin', 'siswa');

        $akunStaf = ! $pengguna->akunSiswa() && ! $pengguna->akunOrangTua();
        $dapatMengelola = $akunStaf && $pengguna->memilikiIzin(self::IZIN_PENGELOLAAN);
        $tugas = $akunStaf && $pengguna->pegawai_id ? $this->tugasPengawas->daftar($pengguna) : null;
        $memilikiTugasPengawas = ($tugas['ringkasan']['jumlah'] ?? 0) > 0;
        $akunSiswa = $pengguna->akunSiswa() && $pengguna->siswa;

        abort_unless($dapatMengelola || $memilikiTugasPengawas || $akunSiswa, 403);

        return [
            'dihasilkan_pada' => now()->toISOString(),
            'akses' => [
                'dapat_mengelola' => $dapatMengelola,
                'memiliki_tugas_pengawas' => $memilikiTugasPengawas,
                'akun_siswa' => (bool) $akunSiswa,
            ],
            'pengelolaan' => $dapatMengelola ? $this->pengelolaan($pengguna) : null,
            'pengawas' => $memilikiTugasPengawas ? [...$tugas, 'operasional_native' => true] : null,
            'siswa' => $akunSiswa ? $this->ringkasUjianSiswa($pengguna) : null,
        ];
    }

    private function pengelolaan(Pengguna $pengguna): array
    {
        $alat = collect(config('cbt_mobile', []))
            ->filter(fn (array $item) => $pengguna->memilikiIzin($item['izin']))
            ->map(fn (array $item) => [
                'kode' => $item['kode'],
                'label' => $item['label'],
                'deskripsi' => $item['deskripsi'],
                'kelompok' => $item['kelompok'],
                'status' => $item['status'],
                'rute' => $item['rute'],
                'api' => $item['api'],
            ])->values();

        $langkah = function (array $kode) use ($alat): array {
            $tersedia = $alat->keyBy('kode');

            return collect($kode)->map(fn (string $item, int $index) => $tersedia->has($item)
                ? ['nomor' => $index + 1, ...$tersedia->get($item)]
                : null)->filter()->values()->all();
        };

        return [
            'ringkasan' => $this->ringkasanPusatCbt->untuk($pengguna),
            'alur' => collect([
                [
                    'kode' => 'ujian-terpusat',
                    'judul' => 'Ujian Terpusat',
                    'deskripsi' => 'Persiapan, pelaksanaan, hingga pengolahan hasil ujian sekolah.',
                    'warna' => 'kuning',
                    'langkah' => $langkah(['ujian-terpusat', 'pelaksanaan-ujian-terpusat', 'hasil-ujian-terpusat']),
                ],
                [
                    'kode' => 'asesmen-kelas',
                    'judul' => 'Asesmen Kelas',
                    'deskripsi' => 'Bank soal dan asesmen harian untuk kelas yang Anda ajar.',
                    'warna' => 'biru',
                    'langkah' => $langkah(['bank-soal', 'asesmen-kelas']),
                ],
            ])->filter(fn (array $alur) => count($alur['langkah']) > 0)->values(),
            'alat' => $alat,
        ];
    }

    private function ringkasUjianSiswa(Pengguna $pengguna): array
    {
        $data = $this->daftarUjianSiswa->siapkan($pengguna->siswa);

        return [
            'ringkasan' => [
                'aktif' => (int) $data['ringkasanUjian']['aktif'],
                'akan_datang' => (int) $data['ringkasanUjian']['akan_datang'],
                'selesai' => (int) $data['ringkasanUjian']['selesai'],
                'total' => (int) $data['ringkasanUjian']['total'],
            ],
            'items' => collect($data['daftarUjian'])->map(function (array $item) {
                $peserta = $item['peserta'];
                $ujian = $item['ujian'];
                $jadwal = $item['jadwal'];

                return [
                    'id' => (int) $peserta->id,
                    'ujian_id' => (int) $ujian->id,
                    'nama' => $ujian->nama,
                    'kode' => $ujian->kode,
                    'jenis_ujian' => $ujian->jenisUjianCbt?->nama,
                    'mata_pelajaran' => $ujian->mataPelajaran?->nama ?? 'Mata pelajaran belum ditentukan',
                    'kelompok' => $item['kelompok'],
                    'label_status' => $item['label_status'],
                    'nada_status' => $item['nada_status'],
                    'status_pengerjaan' => $peserta->status,
                    'waktu_mulai' => $item['waktu_mulai']?->toISOString(),
                    'waktu_selesai' => $item['waktu_selesai']?->toISOString(),
                    'waktu' => $jadwal?->labelWaktu(),
                    'tanggal' => $jadwal?->tanggal?->toDateString(),
                    'durasi_menit' => (int) $ujian->durasi_menit,
                    'nomor_peserta' => $peserta->nomor_peserta,
                    'memerlukan_token' => (bool) $ujian->jenisUjianCbt?->memerlukan_token
                        && $peserta->status !== 'sedang_mengerjakan',
                    'dapat_dibuka' => in_array($peserta->status, ['aktif', 'sedang_mengerjakan', 'selesai'], true),
                ];
            })->values(),
            'pengerjaan_native' => true,
        ];
    }
}
