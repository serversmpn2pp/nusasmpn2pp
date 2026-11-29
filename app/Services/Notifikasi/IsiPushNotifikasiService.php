<?php

namespace App\Services\Notifikasi;

use App\Models\AbsensiSiswa;
use App\Models\NotifikasiPengguna;
use Illuminate\Support\Str;

/** Teks layar kunci tidak sama dengan detail yang tersedia dalam sesi NUSA. */
class IsiPushNotifikasiService
{
    public function untuk(NotifikasiPengguna $notifikasi): array
    {
        $path = '/'.trim((string) parse_url((string) $notifikasi->tautan, PHP_URL_PATH), '/');
        $kunci = (string) $notifikasi->kunci_unik;

        // Periksa kategori sensitif lebih dahulu, termasuk notifikasi/job lama.
        if (str_contains($path, 'berhalangan') || str_contains($kunci, 'berhalangan')) {
            return $this->pesan('Pembaruan ibadah privat', 'Ada pembaruan catatan ibadah privat. Buka NUSA untuk melihat detail.');
        }
        foreach (['sanksi', 'pembinaan', 'pelanggaran', 'peringatan-dini', 'progress-kasus', 'pengurangan-poin', 'pendampingan', 'laporan-siswa', 'laporan-saya', 'pemeriksaan-pengesahan'] as $kategori) {
            if (str_contains($path, $kategori) || str_contains($kunci, $kategori)) {
                return $this->pesan('Pembaruan Kesiswaan & BK', 'Ada pembaruan pembinaan siswa. Buka NUSA untuk melihat detail.');
            }
        }

        if (preg_match('/^presensi-penugasan:[1-9][0-9]*:[1-9][0-9]*:(aktif|batal)$/', $kunci, $penugasan)
            && in_array($path, ['/presensi-anak', '/kehadiran-anak-saya', '/notifikasi', '/kehadiran-saya'], true)) {
            $orangTua = in_array($path, ['/presensi-anak', '/kehadiran-anak-saya'], true);
            $subjek = $orangTua ? 'Anak Anda' : 'Anda';
            $data = $notifikasi->data_tambahan ?? [];
            $tanggal = static function ($nilai): ?string {
                if (! is_string($nilai) || ! preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $nilai)) {
                    return null;
                }
                $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $nilai);

                return $d && $d->format('Y-m-d') === $nilai ? $d->format('d/m/Y') : null;
            };
            $mulai = $tanggal($data['tanggal_mulai'] ?? null);
            $selesai = $tanggal($data['tanggal_selesai'] ?? null);
            $rentang = $mulai && $selesai ? ' pada '.$mulai.($mulai === $selesai ? '' : ' s.d. '.$selesai) : '';
            if ($penugasan[1] === 'aktif' && ($data['koreksi_kehadiran'] ?? false) === true) {
                return $this->pesan('Koreksi kehadiran: tugas sekolah', 'Kehadiran '.($orangTua ? 'anak Anda' : 'Anda')
                    .' dikoreksi menjadi Hadir — Tugas sekolah'.$rentang.'. Buka NUSA untuk melihat penjelasannya.');
            }

            return $penugasan[1] === 'aktif'
                ? $this->pesan($orangTua ? 'Penugasan sekolah anak Anda' : 'Penugasan sekolah Anda', $subjek.' mendapat tugas sekolah'.$rentang.'. Buka NUSA untuk melihat kegiatan dan alasannya.')
                : $this->pesan('Penugasan sekolah dibatalkan', 'Penugasan sekolah '.($orangTua ? 'anak Anda' : 'Anda').$rentang.' dibatalkan. Buka NUSA untuk melihat alasannya.');
        }

        if (preg_match('/^presensi-manual-(siswa|orang-tua):[1-9][0-9]*:[0-9a-f]{20}$/', $kunci, $manual)
            && in_array($path, $manual[1] === 'orang-tua' ? ['/presensi-anak', '/kehadiran-anak-saya'] : ['/notifikasi', '/kehadiran-saya'], true)) {
            $data = $notifikasi->data_tambahan ?? [];
            $kodeAlasan = $data['alasan_hadir_manual'] ?? '';
            $alasan = AbsensiSiswa::ALASAN_HADIR_MANUAL[$kodeAlasan]
                ?? ($kodeAlasan === 'input_manual_petugas' ? 'Kehadiran dicatat manual tanpa scan kartu' : null);
            $poin = $data['poin_keterlambatan'] ?? null;
            $menit = $data['menit_terlambat'] ?? null;
            $statusManual = $data['status_masuk_manual'] ?? null;
            $jenis = $data['pelanggaran_hadir_manual'] ?? null;
            $jenis = is_string($jenis) ? mb_substr(preg_replace('/[\r\n]+/', ' ', $jenis), 0, 100) : null;
            if (is_string($kodeAlasan) && isset(AbsensiSiswa::ALASAN_HADIR_TANPA_KARTU[$kodeAlasan])
                && is_string($statusManual) && isset(AbsensiSiswa::STATUS_MASUK_MANUAL[$statusManual])
                && is_int($poin) && $poin >= 0) {
                $kehadiran = mb_strtolower(AbsensiSiswa::STATUS_MASUK_MANUAL[$statusManual]);
                $dasar = ($data['poin_manual_mengikuti_keterlambatan'] ?? false) === true ? 'sesuai aturan keterlambatan' : 'pelanggaran kartu';
                $poinKartu = $poin > 0 ? "Tercatat {$poin} poin {$dasar}." : 'Tidak ada poin pelanggaran kartu yang diterapkan.';

                return $this->pesan('Kehadiran dicatat manual',
                    ($manual[1] === 'orang-tua' ? 'Anak Anda' : 'Anda').' dicatat '.$kehadiran.'. '.$alasan.'. '.$poinKartu.($jenis ? ' Pelanggaran: '.$jenis.'.' : ''));
            }
            if ($alasan && is_int($poin) && $poin >= 0 && is_int($menit) && $menit >= 5) {

                return $this->pesan('Kehadiran dicatat manual',
                    ($manual[1] === 'orang-tua' ? 'Anak Anda' : 'Anda').' hadir tanpa scan: '.$alasan
                    .'. Terlambat tercatat '.$menit.' menit; '.$poin.' poin'.($jenis ? ' untuk '.$jenis : ' keterlambatan').'. Segera hubungi admin untuk mendapatkan atau mengganti kartu pelajar.');
            }
        }

        if (preg_match('/^presensi-masuk-(siswa|orang-tua):[1-9][0-9]*$/', $kunci, $cocok)
            && in_array($path, $cocok[1] === 'orang-tua'
                ? ['/kehadiran-anak-saya', '/presensi-anak'] : ['/kehadiran-saya', '/notifikasi'], true)) {
            $data = $notifikasi->data_tambahan ?? [];
            $jam = $data['jam_masuk'] ?? null;
            $menit = $data['menit_terlambat'] ?? null;
            if (is_string($jam) && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $jam)
                && is_int($menit) && $menit >= 0) {
                $subjek = $cocok[1] === 'orang-tua' ? 'Anak Anda' : 'Anda';
                if (($data['penugasan_sekolah'] ?? false) === true) {
                    return $this->pesan('Kehadiran tugas sekolah tercatat', $subjek.' melakukan scan pukul '.str_replace(':', '.', $jam).' WIB dalam penugasan sekolah, tanpa sanksi keterlambatan.');
                }
                $status = $menit > 0 ? "terlambat {$menit} menit" : 'tepat waktu';

                return $this->pesan('Presensi masuk tercatat', "{$subjek} tercatat hadir {$status} pukul ".str_replace(':', '.', $jam).' WIB.');
            }
        }

        // Hanya jenis rutin yang diketahui aman yang boleh memakai pesan asli.
        if (($path === '/nilai-saya' && str_starts_with($kunci, 'nilai-dipublikasikan:'))
            || ($path === '/akademik-anak' && str_starts_with($kunci, 'nilai-anak-dipublikasikan:'))
            || ($path === '/ujian-saya' && str_starts_with($kunci, 'hasil-ujian-dipublikasikan:'))
            || ($path === '/ujian-anak-saya' && str_starts_with($kunci, 'hasil-ujian-anak-dipublikasikan:'))
            || ($path === '/hasil-survei-saya' && str_starts_with($kunci, 'hasil-survei-terbuka:'))) {
            return $this->pesan($notifikasi->judul, $notifikasi->pesan);
        }

        if (in_array($path, ['/notifikasi', '/tahfidz-saya', '/tahfidz-anak'], true)
            && preg_match('/^tahfidz-(pertemuan|rapor|sertifikat):[1-9][0-9]*:[1-9][0-9]*$/', $kunci, $tahfidz)) {
            $siswa = $path !== '/tahfidz-anak';
            [$judul, $pesan] = match ($tahfidz[1]) {
                'pertemuan' => ['Perkembangan Tahfidz', $siswa
                    ? 'Setoran Tahfidz Anda telah dikonfirmasi pembimbing. Buka NUSA untuk melihat perkembangan.'
                    : 'Setoran Tahfidz anak Anda telah dikonfirmasi pembimbing. Buka NUSA untuk melihat perkembangan.'],
                'rapor' => [$siswa ? 'Rapor Tahfidz dibagikan' : 'Rapor Tahfidz tersedia', $siswa
                    ? 'Rapor Tahfidz Anda telah dibagikan kepada orang tua/wali. Buka NUSA untuk melihat perkembangan.'
                    : 'Sekolah telah membagikan rapor Tahfidz anak Anda. Buka NUSA untuk melihat rapor.'],
                'sertifikat' => [$siswa ? 'Sertifikat Tahfidz dibagikan' : 'Sertifikat Tahfidz tersedia', $siswa
                    ? 'Sertifikat Tahfidz Anda telah dibagikan kepada orang tua/wali. Buka NUSA untuk melihat perkembangan.'
                    : 'Sekolah telah membagikan sertifikat Tahfidz anak Anda. Buka NUSA untuk melihat sertifikat.'],
            };

            return $this->pesan($judul, $pesan);
        }

        // Modul dengan catatan bebas mendapat ringkasan, bukan salinan catatannya.
        foreach ([
            '/tahfidz-saya' => ['Pembaruan Tahfidz', 'Ada pembaruan Tahfidz Anda. Buka NUSA untuk melihat detail.'],
            '/tahfidz-anak' => ['Pembaruan Tahfidz', 'Ada pembaruan Tahfidz anak Anda. Buka NUSA untuk melihat detail.'],
            '/persuratan' => ['Pembaruan persuratan sekolah', 'Ada surat atau keputusan yang perlu Anda periksa di NUSA.'],
            '/surat-saya' => ['Pembaruan surat tugas Anda', 'Ada penugasan atau pembatalan surat tugas Anda. Periksa di NUSA.'],
            '/tindak-lanjut-surat' => ['Pembaruan tindak lanjut surat', 'Ada disposisi, laporan, atau tenggat surat yang perlu Anda periksa di NUSA.'],
            '/tugas-pengawas-ujian' => ['Pembaruan tugas pengawas', 'Ada pembaruan tugas atau bukti pelaksanaan ujian Anda. Periksa di NUSA.'],
            '/perangkat-ajar-saya' => ['Pemeriksaan perangkat ajar', 'Perangkat ajar Anda telah diperiksa. Buka NUSA untuk melihat hasil pemeriksaan.'],
            '/pemeriksaan-perangkat-ajar' => ['Perangkat ajar menunggu pemeriksaan', 'Ada pembaruan perangkat ajar yang perlu Anda periksa di NUSA.'],
            '/pengajuan-barang-saya' => ['Pembaruan pengajuan barang Anda', 'Status pengajuan barang Anda telah diperbarui. Periksa di NUSA.'],
            '/pengajuan-barang' => ['Pembaruan pengajuan barang', 'Ada pengajuan barang yang perlu Anda periksa di NUSA.'],
            '/agenda-humas' => ['Agenda sekolah', 'Ada pengingat agenda atau tindak lanjut pertemuan sekolah. Periksa jadwalnya di NUSA.'],
            '/pertemuan-saya' => ['Pertemuan sekolah', 'Ada pembaruan pertemuan sekolah Anda. Periksa jadwalnya di NUSA.'],
            '/pengaduan-humas' => ['Pembaruan layanan Humas', 'Ada pembaruan tiket layanan Humas yang perlu Anda periksa di NUSA.'],
            '/pengaduan-saya' => ['Pembaruan laporan Anda', 'Ada balasan atau pembaruan status laporan Anda. Buka NUSA untuk melihatnya.'],
            '/umpan-balik-saya' => ['Evaluasi orang tua', 'Ada formulir evaluasi sekolah untuk Anda. Silakan isi melalui NUSA.'],
            '/dokumen-humas' => ['Pembaruan dokumen Humas', 'Ada dokumen Humas yang perlu Anda periksa di NUSA.'],
            '/kemitraan-humas' => ['Masa berlaku kerja sama sekolah', 'Ada kerja sama sekolah yang mendekati atau melewati batas berlaku. Periksa di NUSA.'],
            '/publikasi-humas' => ['Pembaruan publikasi sekolah', 'Ada pengajuan atau hasil pemeriksaan konten sekolah. Periksa di NUSA.'],
            '/umpan-balik-humas' => ['Pembaruan evaluasi orang tua', 'Ada pembaruan evaluasi orang tua yang dapat Anda periksa di NUSA.'],
        ] as $awal => [$judul, $pesan]) {
            if ($path === $awal || str_starts_with($path, $awal.'/')) {
                return $this->pesan($judul, $pesan);
            }
        }

        // Jenis baru/tidak dikenal tetap aman sampai kebijakan eksplisit ditambahkan.
        return $this->pesan('NUSA', 'Ada pembaruan di NUSA. Buka aplikasi untuk melihat detail.');
    }

    private function pesan(?string $judul, ?string $pesan): array
    {
        return [
            'title' => $this->teks($judul, 100) ?: 'NUSA',
            'body' => $this->teks($pesan, 300) ?: 'Buka NUSA untuk melihat detail.',
        ];
    }

    private function teks(?string $nilai, int $batas): string
    {
        $nilai = strip_tags(html_entity_decode((string) $nilai, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $nilai = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $nilai);

        return Str::limit(Str::squish($nilai), $batas);
    }
}
