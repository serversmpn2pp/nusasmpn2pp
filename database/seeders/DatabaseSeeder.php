<?php

namespace Database\Seeders;

use App\Models\Izin;
use App\Models\JenisUjianCbt;
use App\Models\PengaturanInventaris;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\SumberPerolehanBarang;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $administrator = Pengguna::firstOrNew([
            'username' => 'administrator',
        ]);

        $administrator->fill([
            'nama' => 'Administrator NUSA',
            'peran' => 'administrator',
            'aktif' => true,
            'akun_sistem' => true,
        ]);

        if (! $administrator->exists) {
            $administrator->kata_sandi = Hash::make('administrator');
        }

        $administrator->save();

        $this->isiPeranBawaan();
        $this->isiIzinBawaan();
        $this->isiJenisUjianCbtBawaan();
        $this->isiPengaturanInventarisBawaan();
        $this->hubungkanIzinPeranBawaan();
        $this->call(SupervisiAwalSeeder::class);

        $administrator->daftarPeran()->syncWithoutDetaching([
            Peran::where('kode', 'administrator')->value('id'),
        ]);
        Pengguna::query()
            ->where('peran', 'pegawai')
            ->whereDoesntHave('daftarPeran', function ($query) {
                $query->where('kode', 'pegawai');
            })
            ->get()
            ->each(function (Pengguna $pengguna) {
                $pengguna->daftarPeran()->syncWithoutDetaching([
                    Peran::where('kode', 'pegawai')->value('id'),
                ]);
            });
        Pengguna::query()
            ->where('peran', 'siswa')
            ->whereDoesntHave('daftarPeran', function ($query) {
                $query->where('kode', 'siswa');
            })
            ->get()
            ->each(function (Pengguna $pengguna) {
                $pengguna->daftarPeran()->syncWithoutDetaching([
                    Peran::where('kode', 'siswa')->value('id'),
                ]);
            });
        Pengguna::query()
            ->where('peran', 'orang_tua')
            ->whereDoesntHave('daftarPeran', function ($query) {
                $query->where('kode', 'orang_tua');
            })
            ->get()
            ->each(function (Pengguna $pengguna) {
                $pengguna->daftarPeran()->syncWithoutDetaching([
                    Peran::where('kode', 'orang_tua')->value('id'),
                ]);
            });
    }

    private function isiPeranBawaan(): void
    {
        $peranBawaan = [
            [
                'nama' => 'Administrator',
                'kode' => 'administrator',
                'deskripsi' => 'Akses penuh untuk mengelola seluruh data dan pengaturan NUSA.',
            ],
            [
                'nama' => 'Pimpinan',
                'kode' => 'pimpinan',
                'deskripsi' => 'Monitoring data sekolah serta pemeriksaan surat dan publikasi sesuai hak akses.',
            ],
            [
                'nama' => 'Wakil Pimpinan Kesiswaan',
                'kode' => 'wakil_pimpinan_kesiswaan',
                'deskripsi' => 'Monitoring data kesiswaan, perilaku siswa, dan data BK.',
            ],
            [
                'nama' => 'Wakil Pimpinan Sarana Prasarana',
                'kode' => 'wakil_pimpinan_sarana_prasarana',
                'deskripsi' => 'Mengelola dan memonitor inventaris, peminjaman, serta keluar masuk barang.',
            ],
            [
                'nama' => 'Wakil Pimpinan Kurikulum',
                'kode' => 'wakil_pimpinan_kurikulum',
                'deskripsi' => 'Monitoring perangkat ajar, nilai, guru mapel, dan kelengkapan kurikulum.',
            ],
            [
                'nama' => 'Wakil Pimpinan Humas',
                'kode' => 'wakil_pimpinan_humas',
                'deskripsi' => 'Mengelola arsip, hubungan masyarakat, kemitraan, dan publikasi sekolah.',
            ],
            [
                'nama' => 'Guru Mapel',
                'kode' => 'guru_mapel',
                'deskripsi' => 'Input dan melihat nilai sesuai mata pelajaran dan kelas yang diajar.',
            ],
            [
                'nama' => 'Tata Usaha',
                'kode' => 'tata_usaha',
                'deskripsi' => 'Mengelola persuratan dan arsip sekolah; tidak mengesahkan surat.',
            ],
            [
                'nama' => 'Wali Kelas',
                'kode' => 'wali_kelas',
                'deskripsi' => 'Melihat data kelas binaan, presensi, nilai, dan perilaku siswa.',
            ],
            [
                'nama' => 'BK',
                'kode' => 'bk',
                'deskripsi' => 'Mengelola dan memonitor catatan pembinaan, perilaku, dan konseling siswa.',
            ],
            [
                'nama' => 'Pegawai',
                'kode' => 'pegawai',
                'deskripsi' => 'Akses dasar untuk pegawai: beranda, profil, presensi pribadi, dan pelaporan kejadian siswa.',
            ],
            [
                'nama' => 'Siswa',
                'kode' => 'siswa',
                'deskripsi' => 'Akses siswa untuk melihat data akademik dan kesiswaan miliknya sendiri.',
            ],
            [
                'nama' => 'Orang Tua/Wali',
                'kode' => 'orang_tua',
                'deskripsi' => 'Akses orang tua atau wali untuk memantau informasi anak yang terhubung.',
            ],
            [
                'nama' => 'Satpam',
                'kode' => 'satpam',
                'deskripsi' => 'Akses petugas keamanan untuk fitur keamanan sekolah yang akan dikembangkan.',
            ],
            [
                'nama' => 'Petugas Kebersihan',
                'kode' => 'petugas_kebersihan',
                'deskripsi' => 'Akses petugas kebersihan untuk jadwal dan laporan area kerja yang akan dikembangkan.',
            ],
            [
                'nama' => 'Petugas Inventaris',
                'kode' => 'petugas_inventaris',
                'deskripsi' => 'Mengelola inventaris, stok, peminjaman, pengembalian, dan laporan sarana prasarana.',
            ],
        ];

        foreach ($peranBawaan as $item) {
            Peran::updateOrCreate(
                ['kode' => $item['kode']],
                [
                    'nama' => $item['nama'],
                    'deskripsi' => $item['deskripsi'],
                    'sistem' => true,
                    'aktif' => true,
                ],
            );
        }
    }

    private function isiIzinBawaan(): void
    {
        foreach ($this->daftarIzinBawaan() as $item) {
            Izin::updateOrCreate(
                ['kode' => $item['kode']],
                [
                    'nama' => $item['nama'],
                    'kelompok' => $item['kelompok'],
                    'deskripsi' => $item['deskripsi'],
                    'sistem' => true,
                    'aktif' => true,
                ],
            );
        }
    }

    private function hubungkanIzinPeranBawaan(): void
    {
        $semuaKodeIzin = Izin::pluck('kode')->all();

        foreach ($this->petaIzinPeran($semuaKodeIzin) as $kodePeran => $daftarKodeIzin) {
            $peran = Peran::where('kode', $kodePeran)->first();

            if (! $peran) {
                continue;
            }

            $izinIds = Izin::whereIn('kode', $daftarKodeIzin)->pluck('id')->all();
            $peran->izin()->syncWithoutDetaching($izinIds);
        }
    }

    private function isiJenisUjianCbtBawaan(): void
    {
        $jenisUjian = [
            ['kode' => 'STS', 'nama' => 'Sumatif Tengah Semester', 'deskripsi' => 'Ujian tengah semester yang nilainya dapat diterapkan ke komponen STS.', 'memerlukan_token' => true, 'dapat_diterapkan_ke_nilai' => true, 'tampil_di_kartu_peserta' => true, 'urutan' => 1],
            ['kode' => 'SAS', 'nama' => 'Sumatif Akhir Semester', 'deskripsi' => 'Ujian akhir semester yang nilainya dapat diterapkan ke komponen SAS.', 'memerlukan_token' => true, 'dapat_diterapkan_ke_nilai' => true, 'tampil_di_kartu_peserta' => true, 'urutan' => 2],
            ['kode' => 'SAJ', 'nama' => 'Sumatif Akhir Jenjang', 'deskripsi' => 'Ujian akhir jenjang untuk kelas IX yang nilainya dapat diterapkan ke komponen SAJ.', 'memerlukan_token' => true, 'dapat_diterapkan_ke_nilai' => true, 'tampil_di_kartu_peserta' => true, 'urutan' => 3],
            ['kode' => 'TKA', 'nama' => 'Tes Kemampuan Akademik', 'deskripsi' => 'Profil ujian untuk simulasi atau pelaksanaan TKA berbasis CBT.', 'memerlukan_token' => true, 'dapat_diterapkan_ke_nilai' => false, 'tampil_di_kartu_peserta' => true, 'urutan' => 4],
            ['kode' => 'SIMULASI_AN', 'nama' => 'Simulasi AN', 'deskripsi' => 'Latihan literasi dan numerasi yang dapat digunakan untuk persiapan asesmen nasional.', 'memerlukan_token' => true, 'dapat_diterapkan_ke_nilai' => false, 'tampil_di_kartu_peserta' => true, 'urutan' => 5],
            ['kode' => 'OSN', 'nama' => 'OSN', 'deskripsi' => 'Profil ujian untuk latihan atau seleksi olimpiade sains.', 'memerlukan_token' => true, 'dapat_diterapkan_ke_nilai' => false, 'tampil_di_kartu_peserta' => true, 'urutan' => 6],
        ];

        foreach ($jenisUjian as $item) {
            JenisUjianCbt::updateOrCreate(
                ['kode' => $item['kode']],
                $item + ['aktif' => true],
            );
        }
    }

    private function isiPengaturanInventarisBawaan(): void
    {
        PengaturanInventaris::utama();

        foreach ([
            ['kode' => 'BOS', 'nama' => 'BOS', 'deskripsi' => 'Barang yang diperoleh melalui dana Bantuan Operasional Sekolah.'],
            ['kode' => 'DAK', 'nama' => 'DAK', 'deskripsi' => 'Barang yang diperoleh melalui Dana Alokasi Khusus.'],
        ] as $item) {
            SumberPerolehanBarang::updateOrCreate(
                ['kode' => $item['kode']],
                $item + ['aktif' => true],
            );
        }
    }

    private function daftarIzinBawaan(): array
    {
        return [
            ['kelompok' => 'Persuratan', 'nama' => 'Lihat arsip surat', 'kode' => 'surat.lihat', 'deskripsi' => 'Melihat arsip surat sekolah sesuai sifat dan hak akses.'],
            ['kelompok' => 'Persuratan', 'nama' => 'Kelola surat dan penugasan', 'kode' => 'surat.kelola', 'deskripsi' => 'Mencatat, mengajukan, merevisi, dan mengelola surat sekolah.'],
            ['kelompok' => 'Persuratan', 'nama' => 'Periksa dan sahkan surat', 'kode' => 'surat.sahkan', 'deskripsi' => 'Memeriksa dan mengesahkan surat sebagai pejabat yang ditunjuk.'],
            ['kelompok' => 'Persuratan', 'nama' => 'Akses arsip surat rahasia', 'kode' => 'surat.rahasia', 'deskripsi' => 'Membuka surat rahasia bersama izin persuratan.'],
            ['kelompok' => 'Persuratan', 'nama' => 'Disposisi dan pemeriksaan surat masuk', 'kode' => 'surat.disposisi', 'deskripsi' => 'Memberikan disposisi surat masuk dan memeriksa hasil tindak lanjutnya.'],
            ['kelompok' => 'Umum', 'nama' => 'Akses beranda', 'kode' => 'beranda.akses', 'deskripsi' => 'Masuk ke halaman beranda NUSA.'],
            ['kelompok' => 'Akun', 'nama' => 'Lihat akun pegawai', 'kode' => 'akun.lihat', 'deskripsi' => 'Melihat daftar akun pegawai.'],
            ['kelompok' => 'Akun', 'nama' => 'Kelola akun pegawai', 'kode' => 'akun.kelola', 'deskripsi' => 'Membuat, mengaktifkan, menonaktifkan, dan reset akun pegawai.'],
            ['kelompok' => 'Akun', 'nama' => 'Lihat akun siswa', 'kode' => 'akun_siswa.lihat', 'deskripsi' => 'Melihat status akun siswa sesuai cakupan kelas.'],
            ['kelompok' => 'Akun', 'nama' => 'Kelola akun siswa', 'kode' => 'akun_siswa.kelola', 'deskripsi' => 'Membuat, mereset, mengaktifkan, dan menonaktifkan akun siswa.'],
            ['kelompok' => 'Akun', 'nama' => 'Cetak kredensial akun siswa', 'kode' => 'akun_siswa.cetak', 'deskripsi' => 'Mencetak daftar username dan password awal akun siswa sesuai cakupan kelas.'],
            ['kelompok' => 'Akun', 'nama' => 'Lihat akun orang tua', 'kode' => 'akun_orang_tua.lihat', 'deskripsi' => 'Melihat status akun orang tua sesuai cakupan kelas.'],
            ['kelompok' => 'Akun', 'nama' => 'Kelola akun orang tua', 'kode' => 'akun_orang_tua.kelola', 'deskripsi' => 'Membuat, mereset, mengaktifkan, dan menonaktifkan akun orang tua.'],
            ['kelompok' => 'Akun', 'nama' => 'Cetak kredensial akun orang tua', 'kode' => 'akun_orang_tua.cetak', 'deskripsi' => 'Mencetak daftar username dan password awal akun orang tua sesuai cakupan kelas.'],
            ['kelompok' => 'Akun', 'nama' => 'Lihat role', 'kode' => 'peran.lihat', 'deskripsi' => 'Melihat daftar role/peran.'],
            ['kelompok' => 'Akun', 'nama' => 'Kelola role dan izin', 'kode' => 'peran.kelola', 'deskripsi' => 'Menambah, mengubah, dan mengatur izin role.'],
            ['kelompok' => 'Keamanan', 'nama' => 'Lihat aktivitas login', 'kode' => 'aktivitas_login.lihat', 'deskripsi' => 'Melihat login terakhir serta riwayat login berhasil dan gagal pengguna NUSA.'],
            ['kelompok' => 'Keamanan', 'nama' => 'Kelola backup dan restore database', 'kode' => 'cadangan_database.kelola', 'deskripsi' => 'Membuat, mengunduh, menghapus, dan memulihkan cadangan database NUSA.'],
            ['kelompok' => 'Pegawai', 'nama' => 'Lihat pegawai', 'kode' => 'pegawai.lihat', 'deskripsi' => 'Melihat data pegawai.'],
            ['kelompok' => 'Pegawai', 'nama' => 'Kelola pegawai', 'kode' => 'pegawai.kelola', 'deskripsi' => 'Menambah, mengubah, import, dan menonaktifkan pegawai.'],
            ['kelompok' => 'Pegawai', 'nama' => 'Kelola profil pegawai sendiri', 'kode' => 'pegawai.profil', 'deskripsi' => 'Melihat dan memperbarui data pribadi akun pegawai sendiri.'],
            ['kelompok' => 'Siswa', 'nama' => 'Lihat siswa', 'kode' => 'siswa.lihat', 'deskripsi' => 'Melihat data siswa.'],
            ['kelompok' => 'Siswa', 'nama' => 'Kelola siswa', 'kode' => 'siswa.kelola', 'deskripsi' => 'Menambah, mengubah, import, dan menonaktifkan siswa.'],
            ['kelompok' => 'Siswa', 'nama' => 'Lihat kartu pelajar', 'kode' => 'kartu_pelajar.lihat', 'deskripsi' => 'Melihat halaman kartu pelajar.'],
            ['kelompok' => 'Siswa', 'nama' => 'Cetak kartu pelajar', 'kode' => 'kartu_pelajar.cetak', 'deskripsi' => 'Mencetak kartu pelajar siswa.'],
            ['kelompok' => 'Akademik', 'nama' => 'Lihat tahun pelajaran', 'kode' => 'tahun_pelajaran.lihat', 'deskripsi' => 'Melihat tahun pelajaran.'],
            ['kelompok' => 'Akademik', 'nama' => 'Kelola tahun pelajaran', 'kode' => 'tahun_pelajaran.kelola', 'deskripsi' => 'Mengelola tahun pelajaran.'],
            ['kelompok' => 'Akademik', 'nama' => 'Lihat kelas', 'kode' => 'kelas.lihat', 'deskripsi' => 'Melihat data kelas.'],
            ['kelompok' => 'Akademik', 'nama' => 'Kelola kelas', 'kode' => 'kelas.kelola', 'deskripsi' => 'Mengelola kelas dan anggota kelas.'],
            ['kelompok' => 'Akademik', 'nama' => 'Kelola kenaikan kelas', 'kode' => 'kenaikan_kelas.kelola', 'deskripsi' => 'Mengelola kenaikan atau penempatan kelas.'],
            ['kelompok' => 'Akademik', 'nama' => 'Lihat mata pelajaran', 'kode' => 'mata_pelajaran.lihat', 'deskripsi' => 'Melihat mata pelajaran.'],
            ['kelompok' => 'Akademik', 'nama' => 'Kelola mata pelajaran', 'kode' => 'mata_pelajaran.kelola', 'deskripsi' => 'Mengelola mata pelajaran.'],
            ['kelompok' => 'Akademik', 'nama' => 'Lihat guru mapel', 'kode' => 'guru_mapel.lihat', 'deskripsi' => 'Melihat pembagian guru mata pelajaran.'],
            ['kelompok' => 'Akademik', 'nama' => 'Kelola guru mapel', 'kode' => 'guru_mapel.kelola', 'deskripsi' => 'Mengelola guru mata pelajaran.'],
            ['kelompok' => 'Akademik', 'nama' => 'Lihat jadwal pelajaran', 'kode' => 'jadwal.lihat', 'deskripsi' => 'Melihat jam pelajaran dan jadwal pelajaran.'],
            ['kelompok' => 'Akademik', 'nama' => 'Kelola jadwal pelajaran', 'kode' => 'jadwal.kelola', 'deskripsi' => 'Mengelola jam pelajaran dan jadwal pelajaran.'],
            ['kelompok' => 'Akademik', 'nama' => 'Lihat jadwal mengajar pribadi', 'kode' => 'jadwal.pribadi', 'deskripsi' => 'Melihat jadwal mengajar milik akun pegawai sendiri.'],
            ['kelompok' => 'Nilai', 'nama' => 'Lihat nilai', 'kode' => 'nilai.lihat', 'deskripsi' => 'Melihat data nilai.'],
            ['kelompok' => 'Nilai', 'nama' => 'Input nilai', 'kode' => 'nilai.input', 'deskripsi' => 'Menginput nilai siswa.'],
            ['kelompok' => 'Nilai', 'nama' => 'Rekap nilai', 'kode' => 'nilai.rekap', 'deskripsi' => 'Melihat rekap nilai rapor.'],
            ['kelompok' => 'Nilai', 'nama' => 'Kelola skema bobot nilai', 'kode' => 'nilai.skema_kelola', 'deskripsi' => 'Mengelola skema bobot nilai.'],
            ['kelompok' => 'Nilai', 'nama' => 'Kelola komponen nilai', 'kode' => 'nilai.komponen_kelola', 'deskripsi' => 'Mengelola komponen nilai.'],
            ['kelompok' => 'CBT', 'nama' => 'Lihat CBT', 'kode' => 'cbt.lihat', 'deskripsi' => 'Melihat data dasar, bank soal, paket ujian, dan hasil CBT sesuai cakupan peran.'],
            ['kelompok' => 'CBT', 'nama' => 'Kelola CBT', 'kode' => 'cbt.kelola', 'deskripsi' => 'Mengelola pengaturan dasar, bank soal, paket ujian, peserta, dan pelaksanaan CBT.'],
            ['kelompok' => 'CBT', 'nama' => 'Kelola soal CBT', 'kode' => 'cbt.soal_kelola', 'deskripsi' => 'Membuat dan mengelola bank soal CBT sesuai cakupan mata pelajaran.'],
            ['kelompok' => 'CBT', 'nama' => 'Catat presensi ujian CBT', 'kode' => 'cbt.presensi', 'deskripsi' => 'Memindai kartu pelajar dan mencatat kehadiran peserta pada ruang CBT yang diawasi.'],
            ['kelompok' => 'Presensi', 'nama' => 'Lihat presensi', 'kode' => 'absensi.lihat', 'deskripsi' => 'Melihat data presensi.'],
            ['kelompok' => 'Presensi', 'nama' => 'Scan presensi', 'kode' => 'absensi.scan', 'deskripsi' => 'Membuka dan menggunakan halaman scan presensi.'],
            ['kelompok' => 'Presensi', 'nama' => 'Koreksi presensi', 'kode' => 'absensi.koreksi', 'deskripsi' => 'Mengoreksi presensi siswa.'],
            ['kelompok' => 'Presensi', 'nama' => 'Kelola pengaturan presensi', 'kode' => 'absensi.pengaturan_kelola', 'deskripsi' => 'Mengatur jam dan hari presensi.'],
            ['kelompok' => 'Presensi', 'nama' => 'Laporan presensi', 'kode' => 'absensi.laporan', 'deskripsi' => 'Melihat laporan presensi.'],
            ['kelompok' => 'Presensi Pegawai', 'nama' => 'Lihat presensi pegawai pribadi', 'kode' => 'absensi_pegawai.pribadi', 'deskripsi' => 'Melihat rekap dan laporan presensi milik akun pegawai sendiri.'],
            ['kelompok' => 'Guru Piket', 'nama' => 'Kelola jadwal guru piket', 'kode' => 'piket_guru.kelola', 'deskripsi' => 'Mengatur jadwal guru piket mingguan.'],
            ['kelompok' => 'Guru Piket', 'nama' => 'Lihat jadwal piket pribadi', 'kode' => 'piket_guru.lihat_pribadi', 'deskripsi' => 'Melihat jadwal piket milik akun guru sendiri.'],
            ['kelompok' => 'Guru Piket', 'nama' => 'Catat kehadiran saat piket', 'kode' => 'piket_guru.catat_kehadiran', 'deskripsi' => 'Mencatat sakit atau izin siswa pada hari piket.'],
            ['kelompok' => 'Kegiatan Ibadah', 'nama' => 'Kelola kegiatan dan jadwal ibadah', 'kode' => 'ibadah.pengaturan_kelola', 'deskripsi' => 'Mengelola kegiatan ibadah siswa dan jadwal presensinya.'],
            ['kelompok' => 'Kegiatan Ibadah', 'nama' => 'Scan presensi kegiatan ibadah', 'kode' => 'ibadah.scan', 'deskripsi' => 'Memindai QR kartu pelajar untuk presensi kegiatan ibadah siswa.'],
            ['kelompok' => 'Kegiatan Ibadah', 'nama' => 'Lihat rekap kegiatan ibadah', 'kode' => 'ibadah.rekap', 'deskripsi' => 'Melihat rekap harian presensi kegiatan ibadah siswa per kelas.'],
            ['kelompok' => 'Kegiatan Ibadah', 'nama' => 'Koreksi presensi kegiatan ibadah', 'kode' => 'ibadah.koreksi', 'deskripsi' => 'Menambah atau mengoreksi presensi kegiatan ibadah siswa dengan riwayat perubahan.'],
            ['kelompok' => 'Laporan', 'nama' => 'Export laporan', 'kode' => 'laporan.export', 'deskripsi' => 'Export laporan ke Excel atau format lain.'],
            ['kelompok' => 'BK', 'nama' => 'Lihat data BK', 'kode' => 'bk.lihat', 'deskripsi' => 'Melihat catatan dan pembinaan siswa.'],
            ['kelompok' => 'BK', 'nama' => 'Kelola data BK', 'kode' => 'bk.kelola', 'deskripsi' => 'Mengelola catatan pembinaan dan konseling siswa.'],
            ['kelompok' => 'BK', 'nama' => 'Kelola penugasan tingkat Guru BK', 'kode' => 'bk.penugasan_tingkat_kelola', 'deskripsi' => 'Menentukan tingkat siswa yang menjadi tanggung jawab pemeriksaan setiap Guru BK.'],
            ['kelompok' => 'Pembinaan dan Poin', 'nama' => 'Sahkan pelanggaran berpoin', 'kode' => 'poin_siswa.sahkan_wakil', 'deskripsi' => 'Mengesahkan atau mengembalikan rekomendasi pelanggaran berpoin dari BK sebagai Wakil Kesiswaan.'],
            ['kelompok' => 'Sarpras', 'nama' => 'Lihat sarpras', 'kode' => 'sarpras.lihat', 'deskripsi' => 'Melihat data sarana dan prasarana.'],
            ['kelompok' => 'Sarpras', 'nama' => 'Kelola sarpras', 'kode' => 'sarpras.kelola', 'deskripsi' => 'Mengelola sarana dan prasarana.'],
            ['kelompok' => 'Sarpras', 'nama' => 'Lihat barang', 'kode' => 'barang.lihat', 'deskripsi' => 'Melihat data barang/inventaris.'],
            ['kelompok' => 'Sarpras', 'nama' => 'Kelola barang', 'kode' => 'barang.kelola', 'deskripsi' => 'Mengelola barang/inventaris.'],
            ['kelompok' => 'Sarpras', 'nama' => 'Kelola peminjaman barang', 'kode' => 'barang.peminjaman_kelola', 'deskripsi' => 'Mengelola pinjam-kembali barang.'],
            ['kelompok' => 'Kurikulum', 'nama' => 'Lihat perangkat ajar', 'kode' => 'perangkat_ajar.lihat', 'deskripsi' => 'Melihat perangkat ajar guru.'],
            ['kelompok' => 'Kurikulum', 'nama' => 'Upload perangkat ajar', 'kode' => 'perangkat_ajar.upload', 'deskripsi' => 'Mengunggah perangkat ajar.'],
            ['kelompok' => 'Kurikulum', 'nama' => 'Periksa perangkat ajar', 'kode' => 'perangkat_ajar.periksa', 'deskripsi' => 'Memeriksa perangkat ajar guru.'],
            ['kelompok' => 'Kurikulum', 'nama' => 'Kelola jenis perangkat ajar', 'kode' => 'perangkat_ajar.jenis_kelola', 'deskripsi' => 'Mengelola daftar jenis dokumen perangkat ajar yang perlu diunggah guru.'],
            ['kelompok' => 'Keamanan', 'nama' => 'Lihat keamanan', 'kode' => 'keamanan.lihat', 'deskripsi' => 'Melihat data keamanan sekolah.'],
            ['kelompok' => 'Keamanan', 'nama' => 'Kelola keamanan', 'kode' => 'keamanan.kelola', 'deskripsi' => 'Mengelola catatan keamanan sekolah.'],
            ['kelompok' => 'Kebersihan', 'nama' => 'Lihat kebersihan', 'kode' => 'kebersihan.lihat', 'deskripsi' => 'Melihat jadwal atau laporan kebersihan.'],
            ['kelompok' => 'Kebersihan', 'nama' => 'Kelola kebersihan', 'kode' => 'kebersihan.kelola', 'deskripsi' => 'Mengelola jadwal atau laporan kebersihan.'],
            ['kelompok' => 'Kurikulum', 'nama' => 'Kelola pernyataan survei pembelajaran', 'kode' => 'survei.pertanyaan_kelola', 'deskripsi' => 'Menambah, mengubah, mengurutkan, dan menonaktifkan pernyataan survei pembelajaran siswa.'],
            ['kelompok' => 'Kurikulum', 'nama' => 'Lihat hasil survei pembelajaran sendiri', 'kode' => 'survei.hasil_pribadi', 'deskripsi' => 'Melihat hasil survei anonim untuk mata pelajaran dan kelas yang diampu sendiri.'],
            ['kelompok' => 'Kurikulum', 'nama' => 'Monitoring survei pembelajaran', 'kode' => 'survei.monitor', 'deskripsi' => 'Memantau tingkat pengisian dan hasil anonim survei pembelajaran seluruh guru.'],
            ['kelompok' => 'Humas', 'nama' => 'Lihat dokumen Humas', 'kode' => 'dokumen_humas.lihat', 'deskripsi' => 'Melihat arsip dokumen Humas dan mengunduh berkas yang tersimpan.'],
            ['kelompok' => 'Humas', 'nama' => 'Kelola dokumen Humas', 'kode' => 'dokumen_humas.kelola', 'deskripsi' => 'Menambah, memperbarui, mengarsipkan, dan mengelola masa berlaku dokumen Humas.'],
            ['kelompok' => 'Humas', 'nama' => 'Lihat agenda Humas', 'kode' => 'agenda_humas.lihat', 'deskripsi' => 'Melihat agenda, kehadiran, notulen, dan tindak lanjut pertemuan Humas.'],
            ['kelompok' => 'Humas', 'nama' => 'Kelola agenda Humas', 'kode' => 'agenda_humas.kelola', 'deskripsi' => 'Mengelola jadwal, peserta, kehadiran, notulen, dan tindak lanjut pertemuan Humas.'],
            ['kelompok' => 'Humas', 'nama' => 'Unduh bundel pertemuan Humas', 'kode' => 'agenda_humas.bundel', 'deskripsi' => 'Notulen, kehadiran, lampiran, dan rekap sesuai izin sumber data.'],
            ['kelompok' => 'Humas', 'nama' => 'Lihat rekap buku tamu', 'kode' => 'buku_tamu.lihat', 'deskripsi' => 'Melihat riwayat, lampiran privat, dan mengekspor laporan kunjungan.'],
            ['kelompok' => 'Humas', 'nama' => 'Kelola buku tamu', 'kode' => 'buku_tamu.kelola', 'deskripsi' => 'Mencatat, mengoreksi, dan membatalkan kunjungan dengan jejak perubahan.'],
            ['kelompok' => 'Humas', 'nama' => 'Catat tamu operasional', 'kode' => 'buku_tamu.catat', 'deskripsi' => 'Mencatat kedatangan, kepulangan, dan lampiran kunjungan operasional.'],
            ['kelompok' => 'Humas', 'nama' => 'Catat tamu saat piket', 'kode' => 'buku_tamu.catat_piket', 'deskripsi' => 'Mencatat tamu operasional hanya saat jadwal guru piket aktif hari ini.'],
            ['kelompok' => 'Humas', 'nama' => 'Lihat kemitraan sekolah', 'kode' => 'kemitraan_humas.lihat', 'deskripsi' => 'Melihat mitra, MoU, masa berlaku, dan riwayat kegiatan kerja sama sekolah.'],
            ['kelompok' => 'Humas', 'nama' => 'Kelola mitra dan MoU', 'kode' => 'kemitraan_humas.kelola', 'deskripsi' => 'Mengelola mitra, perjanjian, pengingat, dokumen, dan hubungan agenda sekolah.'],
            ['kelompok' => 'Humas', 'nama' => 'Lihat publikasi Humas', 'kode' => 'publikasi_humas.lihat', 'deskripsi' => 'Melihat draf, pemeriksaan, dan bukti tayang publikasi sekolah.'],
            ['kelompok' => 'Humas', 'nama' => 'Kelola draf dan bukti tayang', 'kode' => 'publikasi_humas.kelola', 'deskripsi' => 'Menyiapkan, mengajukan, merevisi, dan mencatat publikasi yang telah tayang.'],
            ['kelompok' => 'Humas', 'nama' => 'Periksa dan setujui konten', 'kode' => 'publikasi_humas.periksa', 'deskripsi' => 'Menyetujui konten atau meminta revisi sebelum ditayangkan.'],
            ['kelompok' => 'Humas', 'nama' => 'Lihat bank aset promosi', 'kode' => 'aset_promosi_humas.lihat', 'deskripsi' => 'Melihat aset promosi dan riwayat pemakaiannya.'],
            ['kelompok' => 'Humas', 'nama' => 'Kelola bank aset promosi', 'kode' => 'aset_promosi_humas.kelola', 'deskripsi' => 'Mengunggah, menghubungkan, memperbarui, dan mengarsipkan aset promosi.'],
            ['kelompok' => 'Humas', 'nama' => 'Lihat media resmi sekolah', 'kode' => 'media_resmi_humas.lihat', 'deskripsi' => 'Melihat daftar alamat media resmi sekolah dan penanggung jawabnya.'],
            ['kelompok' => 'Humas', 'nama' => 'Kelola media resmi sekolah', 'kode' => 'media_resmi_humas.kelola', 'deskripsi' => 'Mencatat alamat media, penanggung jawab, status, dan riwayat perubahan tanpa kredensial login.'],
            ['kelompok' => 'Humas', 'nama' => 'Lihat kliping berita sekolah', 'kode' => 'kliping_berita_humas.lihat', 'deskripsi' => 'Melihat arsip pemberitaan sekolah oleh media luar.'],
            ['kelompok' => 'Humas', 'nama' => 'Kelola kliping berita sekolah', 'kode' => 'kliping_berita_humas.kelola', 'deskripsi' => 'Mencatat sumber berita, bukti pemberitaan, dan riwayat perubahan kliping.'],
            ['kelompok' => 'Humas', 'nama' => 'Pantau tiket aspirasi dan pengaduan', 'kode' => 'pengaduan_humas.lihat', 'deskripsi' => 'Memantau tiket internal tanpa akses identitas pelapor dan lampiran privat.'],
            ['kelompok' => 'Humas', 'nama' => 'Kelola tiket dan identitas pelapor', 'kode' => 'pengaduan_humas.kelola', 'deskripsi' => 'Mencatat, mendisposisikan, memverifikasi, dan mengelola data privat tiket.'],
            ['kelompok' => 'Humas', 'nama' => 'Tangani tiket yang ditugaskan', 'kode' => 'pengaduan_humas.tangani', 'deskripsi' => 'Melihat dan menindaklanjuti hanya tiket yang ditugaskan kepada akun pegawai sendiri.'],
            ['kelompok' => 'Humas', 'nama' => 'Lihat administrasi komite sekolah', 'kode' => 'komite_humas.lihat', 'deskripsi' => 'Melihat kepengurusan, SK, program kerja, dan riwayat komite. Rincian rapat mengikuti izin agenda.'],
            ['kelompok' => 'Humas', 'nama' => 'Kelola administrasi komite sekolah', 'kode' => 'komite_humas.kelola', 'deskripsi' => 'Mengelola kepengurusan, kontak privat, SK, dan program kerja. Pengaitan rapat juga memerlukan izin kelola agenda.'],
            ['kelompok' => 'Humas', 'nama' => 'Lihat program kerja dan laporan Humas', 'kode' => 'program_kerja_humas.lihat', 'deskripsi' => 'Program Waka Humas, target, realisasi, evaluasi, dan cetak laporan.'],
            ['kelompok' => 'Humas', 'nama' => 'Kelola program kerja dan laporan Humas', 'kode' => 'program_kerja_humas.kelola', 'deskripsi' => 'Mencatat program dan laporan pelaksanaan, finalisasi, revisi, serta bukti sesuai izin dokumen.'],
            ['kelompok' => 'Humas', 'nama' => 'Lihat database dan statistik alumni', 'kode' => 'alumni_humas.lihat', 'deskripsi' => 'Identitas alumni, angkatan, sekolah lanjutan, statistik, dan cetak tanpa kontak privat.'],
            ['kelompok' => 'Humas', 'nama' => 'Kelola alumni dan kontak privat', 'kode' => 'alumni_humas.kelola', 'deskripsi' => 'Pendataan kelulusan, penelusuran, kontak privat, dan riwayat alumni tanpa mengubah data siswa.'],
            ['kelompok' => 'Humas', 'nama' => 'Ekspor database alumni', 'kode' => 'alumni_humas.ekspor', 'deskripsi' => 'Ekspor sesuai filter. Penyertaan kontak juga memerlukan izin kelola alumni.'],
            ['kelompok' => 'Humas', 'nama' => 'Lihat dashboard dan ringkasan kinerja Humas', 'kode' => 'dashboard_humas.lihat', 'deskripsi' => 'Ringkasan kinerja sesuai izin sumber data, tanpa identitas pengaduan atau kontak privat.'],
            ['kelompok' => 'Humas', 'nama' => 'Lihat portofolio akreditasi Humas', 'kode' => 'akreditasi_humas.lihat', 'deskripsi' => 'Lihat butir dan kesiapan portofolio. Bukti mengikuti izin dokumen.'],
            ['kelompok' => 'Humas', 'nama' => 'Kelola portofolio akreditasi Humas', 'kode' => 'akreditasi_humas.kelola', 'deskripsi' => 'Kelola butir, bukti, pemeriksaan, dan revisi portofolio.'],
            ['kelompok' => 'Humas', 'nama' => 'Unduh bundel akreditasi Humas', 'kode' => 'akreditasi_humas.ekspor', 'deskripsi' => 'Unduh bundel siap, dengan izin dokumen Humas.'],
            ['kelompok' => 'Humas', 'nama' => 'Lihat rekap umpan balik orang tua', 'kode' => 'umpan_balik_humas.lihat', 'deskripsi' => 'Rekap evaluasi tanpa nama akun dan tindak lanjut.'],
            ['kelompok' => 'Humas', 'nama' => 'Kelola instrumen umpan balik orang tua', 'kode' => 'umpan_balik_humas.kelola', 'deskripsi' => 'Formulir, sasaran, periode pengisian, dan tindak lanjut.'],
            ['kelompok' => 'Humas', 'nama' => 'Lihat database prestasi sekolah', 'kode' => 'prestasi_sekolah.lihat', 'deskripsi' => 'Prestasi siswa, guru/pegawai, dan sekolah beserta statistik serta cetak.'],
            ['kelompok' => 'Humas', 'nama' => 'Kelola dan verifikasi prestasi sekolah', 'kode' => 'prestasi_sekolah.kelola', 'deskripsi' => 'Pendataan penerima, verifikasi bukti, koreksi, dan arsip prestasi.'],
            ['kelompok' => 'Humas', 'nama' => 'Ekspor prestasi sekolah', 'kode' => 'prestasi_sekolah.ekspor', 'deskripsi' => 'Ekspor catatan prestasi sesuai filter tanpa membuka berkas privat.'],
        ];
    }

    private function petaIzinPeran(array $semuaKodeIzin): array
    {
        $izinLihat = array_values(array_filter($semuaKodeIzin, function (string $kode) {
            return str_ends_with($kode, '.lihat')
                || in_array($kode, ['beranda.akses', 'nilai.rekap', 'absensi.laporan', 'laporan.export'], true);
        }));

        $peta = [
            'administrator' => $semuaKodeIzin,
            'pimpinan' => array_merge($izinLihat, ['publikasi_humas.periksa', 'surat.sahkan', 'surat.rahasia', 'surat.disposisi']),
            'tata_usaha' => ['beranda.akses', 'pegawai.profil', 'absensi_pegawai.pribadi', 'surat.lihat', 'surat.kelola', 'surat.rahasia'],
            'wakil_pimpinan_kesiswaan' => ['beranda.akses', 'siswa.lihat', 'kartu_pelajar.lihat', 'kartu_pelajar.cetak', 'absensi.lihat', 'absensi.koreksi', 'absensi.laporan', 'piket_guru.kelola', 'ibadah.pengaturan_kelola', 'ibadah.scan', 'ibadah.rekap', 'ibadah.koreksi', 'bk.lihat', 'bk.kelola', 'bk.penugasan_tingkat_kelola', 'poin_siswa.sahkan_wakil', 'laporan.export'],
            'wakil_pimpinan_sarana_prasarana' => ['beranda.akses', 'sarpras.lihat', 'sarpras.kelola', 'barang.lihat', 'barang.kelola', 'barang.peminjaman_kelola', 'laporan.export'],
            'wakil_pimpinan_kurikulum' => ['beranda.akses', 'tahun_pelajaran.lihat', 'kelas.lihat', 'mata_pelajaran.lihat', 'guru_mapel.lihat', 'guru_mapel.kelola', 'jadwal.lihat', 'jadwal.kelola', 'nilai.lihat', 'nilai.rekap', 'cbt.lihat', 'cbt.kelola', 'cbt.soal_kelola', 'cbt.presensi', 'perangkat_ajar.lihat', 'perangkat_ajar.periksa', 'perangkat_ajar.jenis_kelola', 'survei.pertanyaan_kelola', 'survei.monitor', 'laporan.export'],
            'wakil_pimpinan_humas' => ['beranda.akses', 'dokumen_humas.lihat', 'dokumen_humas.kelola', 'agenda_humas.lihat', 'agenda_humas.kelola', 'buku_tamu.lihat', 'buku_tamu.kelola', 'kemitraan_humas.lihat', 'kemitraan_humas.kelola', 'publikasi_humas.lihat', 'publikasi_humas.kelola', 'aset_promosi_humas.lihat', 'aset_promosi_humas.kelola', 'media_resmi_humas.lihat', 'media_resmi_humas.kelola', 'kliping_berita_humas.lihat', 'kliping_berita_humas.kelola'],
            'guru_mapel' => ['beranda.akses', 'kelas.lihat', 'mata_pelajaran.lihat', 'guru_mapel.lihat', 'jadwal.pribadi', 'piket_guru.lihat_pribadi', 'piket_guru.catat_kehadiran', 'buku_tamu.catat_piket', 'ibadah.scan', 'ibadah.rekap', 'ibadah.koreksi', 'nilai.lihat', 'nilai.komponen_kelola', 'nilai.input', 'nilai.rekap', 'survei.hasil_pribadi', 'cbt.lihat', 'cbt.soal_kelola', 'cbt.presensi', 'perangkat_ajar.upload'],
            'wali_kelas' => ['beranda.akses', 'siswa.lihat', 'kelas.lihat', 'jadwal.lihat', 'nilai.lihat', 'nilai.rekap', 'absensi.lihat', 'absensi.koreksi', 'absensi.laporan', 'bk.lihat', 'akun_siswa.lihat', 'akun_siswa.cetak', 'akun_orang_tua.lihat', 'akun_orang_tua.cetak'],
            'bk' => ['beranda.akses', 'siswa.lihat', 'absensi.lihat', 'bk.lihat', 'bk.kelola', 'laporan.export'],
            'pegawai' => ['beranda.akses', 'pegawai.profil', 'absensi_pegawai.pribadi', 'poin_siswa.lapor'],
            'siswa' => ['beranda.akses'],
            'orang_tua' => ['beranda.akses'],
            'satpam' => ['beranda.akses', 'absensi.scan', 'absensi.lihat', 'keamanan.lihat', 'keamanan.kelola', 'buku_tamu.catat'],
            'petugas_kebersihan' => ['beranda.akses', 'absensi.scan', 'sarpras.lihat', 'kebersihan.lihat', 'kebersihan.kelola'],
            'petugas_inventaris' => ['beranda.akses', 'sarpras.lihat', 'sarpras.kelola', 'barang.lihat', 'barang.kelola', 'barang.peminjaman_kelola', 'laporan.export'],
        ];
        $peta['wakil_pimpinan_humas'] = array_merge($peta['wakil_pimpinan_humas'], ['pengaduan_humas.lihat', 'pengaduan_humas.kelola', 'komite_humas.lihat', 'komite_humas.kelola', 'program_kerja_humas.lihat', 'program_kerja_humas.kelola', 'alumni_humas.lihat', 'alumni_humas.kelola', 'alumni_humas.ekspor']);
        $peta['wakil_pimpinan_humas'] = array_merge($peta['wakil_pimpinan_humas'], ['prestasi_sekolah.lihat', 'prestasi_sekolah.kelola', 'prestasi_sekolah.ekspor', 'dashboard_humas.lihat']);
        $peta['wakil_pimpinan_humas'] = array_merge($peta['wakil_pimpinan_humas'], ['akreditasi_humas.lihat', 'akreditasi_humas.kelola', 'akreditasi_humas.ekspor']);
        $peta['wakil_pimpinan_humas'] = array_merge($peta['wakil_pimpinan_humas'], ['umpan_balik_humas.lihat', 'umpan_balik_humas.kelola']);
        $peta['wakil_pimpinan_humas'][] = 'agenda_humas.bundel';
        $peta['pimpinan'][] = 'agenda_humas.bundel';
        foreach (['pegawai', 'guru_mapel', 'bk', 'pimpinan', 'wakil_pimpinan_kesiswaan', 'wakil_pimpinan_kurikulum', 'wakil_pimpinan_sarana_prasarana', 'wakil_pimpinan_humas'] as $role) {
            $peta[$role][] = 'pengaduan_humas.tangani';
        }

        return $peta;
    }
}
