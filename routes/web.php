<?php

use App\Http\Controllers\AcaraBukuTamuController;
use App\Http\Controllers\AgendaHumasController;
use App\Http\Controllers\AkademikAnakController;
use App\Http\Controllers\AksesUjianCbtController;
use App\Http\Controllers\AktivitasLoginController;
use App\Http\Controllers\AkunOrangTuaController;
use App\Http\Controllers\AkunPegawaiController;
use App\Http\Controllers\AkunSiswaController;
use App\Http\Controllers\AlumniHumasController;
use App\Http\Controllers\AnalisisSoalCbtController;
use App\Http\Controllers\AnggotaKelasController;
use App\Http\Controllers\AsesmenKelasCbtController;
use App\Http\Controllers\AsetPromosiHumasController;
use App\Http\Controllers\AturanSanksiPoinController;
use App\Http\Controllers\AutentikasiController;
use App\Http\Controllers\BarangController;
use App\Http\Controllers\BerandaController;
use App\Http\Controllers\BuktiLaporanPembinaanController;
use App\Http\Controllers\BuktiPelaksanaanSanksiController;
use App\Http\Controllers\BukuTamuController;
use App\Http\Controllers\BundelPertemuanHumasController;
use App\Http\Controllers\CadanganDatabaseController;
use App\Http\Controllers\DashboardHumasController;
use App\Http\Controllers\DashboardSaranaPrasaranaController;
use App\Http\Controllers\DokumenHumasController;
use App\Http\Controllers\DokumenPoinSiswaController;
use App\Http\Controllers\EvaluasiIbadahMingguanController;
use App\Http\Controllers\ExportHasilUjianCbtController;
use App\Http\Controllers\FaqHumasController;
use App\Http\Controllers\FinalisasiHasilUjianTerpusatController;
use App\Http\Controllers\FotoIdentitasController;
use App\Http\Controllers\GuruMataPelajaranController;
use App\Http\Controllers\HasilSurveiSayaController;
use App\Http\Controllers\ImportNilaiExcelController;
use App\Http\Controllers\ImportPenerimaanBarangController;
use App\Http\Controllers\InputNilaiController;
use App\Http\Controllers\InputNilaiKolektifController;
use App\Http\Controllers\JadwalKegiatanIbadahController;
use App\Http\Controllers\JadwalKelasSayaController;
use App\Http\Controllers\JadwalPelajaranController;
use App\Http\Controllers\JadwalPiketGuruController;
use App\Http\Controllers\JadwalPiketSayaController;
use App\Http\Controllers\JadwalSayaController;
use App\Http\Controllers\JadwalUjianTerpusatController;
use App\Http\Controllers\JamPelajaranController;
use App\Http\Controllers\JenisPelanggaranSiswaController;
use App\Http\Controllers\JenisPerangkatAjarController;
use App\Http\Controllers\KartuPegawaiController;
use App\Http\Controllers\KartuPelajarController;
use App\Http\Controllers\KatalogBarangController;
use App\Http\Controllers\KategoriBarangController;
use App\Http\Controllers\KategoriPembinaanSiswaController;
use App\Http\Controllers\KebijakanPrivasiController;
use App\Http\Controllers\KegiatanIbadahController;
use App\Http\Controllers\KelasController;
use App\Http\Controllers\KelasWaliController;
use App\Http\Controllers\KemitraanHumasController;
use App\Http\Controllers\KenaikanKelasController;
use App\Http\Controllers\KinerjaSemesterHumasController;
use App\Http\Controllers\KlarifikasiSiswaPembinaanController;
use App\Http\Controllers\KlipingBeritaHumasController;
use App\Http\Controllers\KomiteHumasController;
use App\Http\Controllers\KomponenNilaiController;
use App\Http\Controllers\KonfirmasiBerhalanganIbadahController;
use App\Http\Controllers\KontakHumasController;
use App\Http\Controllers\KoreksiKegiatanIbadahController;
use App\Http\Controllers\KoreksiManualUjianCbtController;
use App\Http\Controllers\KoreksiOtomatisUjianCbtController;
use App\Http\Controllers\KoreksiPoinPresensiController;
use App\Http\Controllers\KunjungiAcaraController;
use App\Http\Controllers\LabelBarcodeInventarisController;
use App\Http\Controllers\LampiranPerilakuStsController;
use App\Http\Controllers\LaporanAbsensiController;
use App\Http\Controllers\LaporanAbsensiPegawaiBulananController;
use App\Http\Controllers\LaporanInventarisBulananController;
use App\Http\Controllers\LaporanPelaksanaanHumasController;
use App\Http\Controllers\LaporanPembinaanSiswaController;
use App\Http\Controllers\LegerStsController;
use App\Http\Controllers\LokasiBarangController;
use App\Http\Controllers\MataPelajaranController;
use App\Http\Controllers\MediaResmiHumasController;
use App\Http\Controllers\MonitoringPameranController;
use App\Http\Controllers\MonitoringSiswaController;
use App\Http\Controllers\MonitoringSurveiController;
use App\Http\Controllers\MonitoringUjianCbtController;
use App\Http\Controllers\MonitoringUjianTvController;
use App\Http\Controllers\MutasiStokBarangController;
use App\Http\Controllers\NilaiSayaController;
use App\Http\Controllers\NotifikasiAbsensiSiswaController;
use App\Http\Controllers\NotifikasiPenggunaController;
use App\Http\Controllers\PaketPertemuanHumasController;
use App\Http\Controllers\PaketSoalUjianTerpusatController;
use App\Http\Controllers\PanitiaUjianTerpusatController;
use App\Http\Controllers\PegawaiController;
use App\Http\Controllers\PelaksanaanNilaiUjianTerpusatController;
use App\Http\Controllers\PelaksanaanUjianTerpusatController;
use App\Http\Controllers\PembagianPesertaUjianTerpusatController;
use App\Http\Controllers\PembinaanPoinAnakController;
use App\Http\Controllers\PemeriksaanPerangkatAjarController;
use App\Http\Controllers\PeminjamanBarangController;
use App\Http\Controllers\PendampinganSiswaController;
use App\Http\Controllers\PendukungKemitraanController;
use App\Http\Controllers\PenempatanSiswaController;
use App\Http\Controllers\PenerimaanBarangController;
use App\Http\Controllers\PengaduanHumasController;
use App\Http\Controllers\PengaduanOrangTuaController;
use App\Http\Controllers\PengajuanBarangController;
use App\Http\Controllers\PengajuanBarangSayaController;
use App\Http\Controllers\PengaturanAbsensiController;
use App\Http\Controllers\PengaturanAbsensiPegawaiController;
use App\Http\Controllers\PengaturanBatasProsesPelanggaranController;
use App\Http\Controllers\PengaturanBerhalanganIbadahController;
use App\Http\Controllers\PengaturanInventarisController;
use App\Http\Controllers\PengaturanPeringatanDiniPoinController;
use App\Http\Controllers\PengaturanPoinKeterlambatanController;
use App\Http\Controllers\PengecualianPresensiController;
use App\Http\Controllers\PengembalianBarangController;
use App\Http\Controllers\PenguranganPoinSiswaController;
use App\Http\Controllers\PenugasanGuruBkTingkatController;
use App\Http\Controllers\PenugasanGuruWaliController;
use App\Http\Controllers\PeranController;
use App\Http\Controllers\PerangkatAjarSayaController;
use App\Http\Controllers\PerangkatMonitoringController;
use App\Http\Controllers\PerangkatScanController;
use App\Http\Controllers\PergantianGuruMataPelajaranController;
use App\Http\Controllers\PeringatanDiniSiswaController;
use App\Http\Controllers\PermintaanPenghapusanController;
use App\Http\Controllers\PersuratanController;
use App\Http\Controllers\PertanyaanSurveiPembelajaranController;
use App\Http\Controllers\PesertaUjianCbtController;
use App\Http\Controllers\PiketKehadiranSiswaController;
use App\Http\Controllers\PortofolioAkreditasiHumasController;
use App\Http\Controllers\PresensiAnakController;
use App\Http\Controllers\PresensiPertemuanHumasController;
use App\Http\Controllers\PresensiUjianCbtController;
use App\Http\Controllers\PrestasiSekolahController;
use App\Http\Controllers\ProfilOrangTuaController;
use App\Http\Controllers\ProfilPegawaiController;
use App\Http\Controllers\ProfilSiswaController;
use App\Http\Controllers\ProgramKerjaHumasController;
use App\Http\Controllers\ProgramKomiteHumasController;
use App\Http\Controllers\ProgressKasusSiswaController;
use App\Http\Controllers\PublikasiHumasController;
use App\Http\Controllers\PublikasiNilaiController;
use App\Http\Controllers\PublikasiRaporStsController;
use App\Http\Controllers\PusatCbtController;
use App\Http\Controllers\PusatVerifikasiPelanggaranController;
use App\Http\Controllers\RaporStsController;
use App\Http\Controllers\RaporStsSayaController;
use App\Http\Controllers\RekapAbsensiHarianController;
use App\Http\Controllers\RekapAbsensiPegawaiHarianController;
use App\Http\Controllers\RekapBerhalanganIbadahController;
use App\Http\Controllers\RekapHasilUjianCbtController;
use App\Http\Controllers\RekapKegiatanIbadahController;
use App\Http\Controllers\RekapNilaiRaporController;
use App\Http\Controllers\RemedialAsesmenKelasController;
use App\Http\Controllers\RemedialStsController;
use App\Http\Controllers\RekapPeminjamanBarangController;
use App\Http\Controllers\RekapPoinSiswaController;
use App\Http\Controllers\ResetSesiUjianController;
use App\Http\Controllers\RingkasanKegiatanIbadahBulananController;
use App\Http\Controllers\RuangKegiatanUjianCbtController;
use App\Http\Controllers\RuangUjianCbtController;
use App\Http\Controllers\SaksiLaporanPembinaanController;
use App\Http\Controllers\SaldoStokBarangController;
use App\Http\Controllers\SanksiPoinSiswaController;
use App\Http\Controllers\SatuanBarangController;
use App\Http\Controllers\ScanAbsensiController;
use App\Http\Controllers\ScanAbsensiPegawaiController;
use App\Http\Controllers\ScanBerhalanganIbadahController;
use App\Http\Controllers\ScanKegiatanIbadahController;
use App\Http\Controllers\SesiKegiatanUjianCbtController;
use App\Http\Controllers\SesiUjianCbtController;
use App\Http\Controllers\SiswaController;
use App\Http\Controllers\SiswaWaliSayaController;
use App\Http\Controllers\ProfilSiswaTerpaduController;
use App\Http\Controllers\SkemaBobotNilaiController;
use App\Http\Controllers\SoalCbtController;
use App\Http\Controllers\SoalUjianCbtController;
use App\Http\Controllers\SumberPerolehanBarangController;
use App\Http\Controllers\SuratSayaController;
use App\Http\Controllers\SurveiPembelajaranController;
use App\Http\Controllers\TahunPelajaranController;
use App\Http\Controllers\TerapkanNilaiCbtController;
use App\Http\Controllers\TindakLanjutPembinaanSiswaController;
use App\Http\Controllers\TindakLanjutSuratController;
use App\Http\Controllers\TugasPengawasUjianController;
use App\Http\Controllers\UjianCbtController;
use App\Http\Controllers\UjianSayaController;
use App\Http\Controllers\UjianTerpusatController;
use App\Http\Controllers\UmpanBalikHumasController;
use App\Http\Controllers\UmpanBalikOrangTuaController;
use App\Http\Controllers\UnitBarangController;
use App\Http\Controllers\VerifikasiPelanggaranSiswaController;
use App\Http\Controllers\WaktuTambahanPesertaUjianCbtController;
use App\Http\Middleware\PastikanMonitorTv;
use App\Http\Middleware\PastikanPerangkatScan;
use App\Http\Middleware\SesiPengerjaanUjian;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// Informasi publik, tanpa sesi/login maupun akses database pengguna.
Route::get('kebijakan-privasi', KebijakanPrivasiController::class)
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ])
    ->name('kebijakan-privasi');

Route::get('penghapusan-akun', PermintaanPenghapusanController::class)
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ])
    ->name('penghapusan-akun');

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('beranda');
    }

    return redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('login', [AutentikasiController::class, 'createLogin'])->name('login');
    Route::post('login', [AutentikasiController::class, 'storeLogin'])->name('login.store');
});

Route::get('presensi-pertemuan/{token}', [PresensiPertemuanHumasController::class, 'masuk'])
    ->where('token', '[A-Za-z0-9]{64}')->name('presensi-pertemuan.masuk');

Route::prefix('kunjungi/{kode}')->where(['kode' => '[a-z0-9]{24}'])->name('kunjungi-acara.')
    ->middleware('throttle:180,1,acara-publik:')->controller(KunjungiAcaraController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/', 'store')->middleware('throttle:90,1,acara-kiriman:')->name('store');
        Route::get('/selesai', 'selesai')->name('selesai');
        Route::get('/banner', 'banner')->name('banner');
    });

// Scanner credentials are independent of the web login and its session/CSRF token.
Route::withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])
    ->middleware(PastikanPerangkatScan::class)->group(function () {
        foreach (['siswa' => ['scan-absensi', ScanAbsensiController::class], 'pegawai' => ['scan-absensi-pegawai', ScanAbsensiPegawaiController::class]] as $jenis => [$path, $controller]) {
            Route::get($path, [$controller, 'index'])->defaults('jenis_scanner', $jenis)->name($path.'.index');
            Route::post($path, [$controller, 'store'])->defaults('jenis_scanner', $jenis)->name($path.'.store');
        }
    });

// Read-only TV credentials never grant scanner or account access.
Route::withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])
    ->middleware(PastikanMonitorTv::class)->group(function () {
        Route::get('monitoring-pameran', [MonitoringPameranController::class, 'index'])->defaults('jenis_monitor', 'pameran')->name('monitoring-pameran.index');
        Route::get('monitoring-pameran/data', [MonitoringPameranController::class, 'data'])->defaults('jenis_monitor', 'pameran')->name('monitoring-pameran.data');
        Route::get('monitoring-pameran/pengunjung', [MonitoringPameranController::class, 'pengunjung'])->defaults('jenis_monitor', 'pameran')->name('monitoring-pameran.pengunjung');
        Route::get('monitoring-pameran/pengunjung/rincian', [MonitoringPameranController::class, 'rincianPengunjung'])->defaults('jenis_monitor', 'pameran')->name('monitoring-pameran.pengunjung.rincian');
        Route::put('monitoring-pameran/tanggal', [MonitoringPameranController::class, 'tanggal'])->defaults('jenis_monitor', 'pameran')->name('monitoring-pameran.tanggal');
        Route::get('monitoring-pameran/rincian', [MonitoringPameranController::class, 'rincian'])->defaults('jenis_monitor', 'pameran')->name('monitoring-pameran.rincian');
        Route::get('monitoring-pameran/foto/{siswa}', [MonitoringPameranController::class, 'foto'])->whereNumber('siswa')->defaults('jenis_monitor', 'pameran')->name('monitoring-pameran.foto');
        Route::get('monitoring-siswa', [MonitoringSiswaController::class, 'index'])->defaults('jenis_monitor', 'siswa')->name('monitoring-siswa.index');
        Route::get('monitoring-siswa/data', [MonitoringSiswaController::class, 'data'])->defaults('jenis_monitor', 'siswa')->name('monitoring-siswa.data');
        Route::get('monitoring-siswa/rincian', [MonitoringSiswaController::class, 'rincian'])->defaults('jenis_monitor', 'siswa')->name('monitoring-siswa.rincian');
        Route::get('monitoring-siswa/foto/{siswa}', [MonitoringSiswaController::class, 'foto'])->whereNumber('siswa')->defaults('jenis_monitor', 'siswa')->name('monitoring-siswa.foto');
        Route::get('monitoring-ujian-tv', [MonitoringUjianTvController::class, 'index'])->defaults('jenis_monitor', 'ujian')->name('monitoring-ujian-tv.index');
        Route::get('monitoring-ujian-tv/data', [MonitoringUjianTvController::class, 'data'])->defaults('jenis_monitor', 'ujian')->name('monitoring-ujian-tv.data');
    });

Route::middleware(['auth', 'identitas_sesi', 'kata_sandi_bukan_default', SesiPengerjaanUjian::class])
    ->prefix('cbt')
    ->name('cbt.')
    ->group(function () {
        Route::post('keluar', [AksesUjianCbtController::class, 'logout'])->name('logout');
        Route::get('ujian', [AksesUjianCbtController::class, 'show'])->name('ujian.show');
        Route::post('ujian/mulai', [AksesUjianCbtController::class, 'mulai'])->name('ujian.mulai');
        Route::get('ujian/periksa-status', [AksesUjianCbtController::class, 'statusPemulihan'])->name('ujian.status');
        Route::post('ujian/periksa-status', [AksesUjianCbtController::class, 'periksaStatus'])->name('ujian.periksa-status');
        Route::get('ujian/kerjakan', [AksesUjianCbtController::class, 'kerjakan'])->name('ujian.kerjakan');
        Route::post('ujian/aktivitas-keamanan', [AksesUjianCbtController::class, 'aktivitasKeamanan'])
            ->middleware('throttle:120,1,cbt-keamanan-web:')
            ->name('ujian.aktivitas-keamanan');
        Route::post('ujian/jawaban', [AksesUjianCbtController::class, 'simpanJawaban'])->name('ujian.jawaban');
        Route::post('ujian/jawaban-berkas', [AksesUjianCbtController::class, 'simpanBerkasJawaban'])
            ->middleware('throttle:20,1')
            ->name('ujian.jawaban-berkas');
        Route::post('ujian/simpan', [AksesUjianCbtController::class, 'simpan'])->name('ujian.simpan');
        Route::get('ujian/selesai', [AksesUjianCbtController::class, 'selesai'])->name('ujian.selesai');
    });

Route::post('keamanan-ujian/{pesertaUjianCbt}/reset-perangkat', ResetSesiUjianController::class)
    ->middleware(['auth', 'identitas_sesi', 'kata_sandi_bukan_default', 'throttle:30,1'])
    ->name('keamanan-ujian.reset-perangkat');

Route::middleware(['auth', 'identitas_sesi'])->group(function () {
    Route::post('logout', [AutentikasiController::class, 'logout'])->name('logout');
    Route::get('ganti-kata-sandi', [AutentikasiController::class, 'editKataSandi'])->name('kata-sandi.edit');
    Route::put('ganti-kata-sandi', [AutentikasiController::class, 'updateKataSandi'])->name('kata-sandi.update');

    Route::middleware('kata_sandi_bukan_default')->group(function () {
        Route::get('monitoring-ujian-tv/peringkat', [MonitoringUjianTvController::class, 'peringkat'])
            ->defaults('jenis_monitor', 'ujian')->middleware(['akun_pegawai', PastikanMonitorTv::class])
            ->name('monitoring-ujian-tv.peringkat');
        Route::middleware(['admin', 'throttle:30,1,monitor-kelola:'])->group(function () {
            Route::get('perangkat-monitoring', [PerangkatMonitoringController::class, 'index'])->name('perangkat-monitoring.index');
            Route::post('perangkat-monitoring', [PerangkatMonitoringController::class, 'store'])->name('perangkat-monitoring.store');
            Route::delete('perangkat-monitoring/{perangkat}', [PerangkatMonitoringController::class, 'cabut'])->whereNumber('perangkat')->name('perangkat-monitoring.cabut');
        });
        Route::middleware(['admin', 'throttle:30,1,scanner-kelola:'])->group(function () {
            Route::get('perangkat-scan', [PerangkatScanController::class, 'index'])->name('perangkat-scan.index');
            Route::post('perangkat-scan', [PerangkatScanController::class, 'store'])->name('perangkat-scan.store');
            Route::delete('perangkat-scan/{perangkat}', [PerangkatScanController::class, 'cabut'])->whereNumber('perangkat')->name('perangkat-scan.cabut');
        });
        require __DIR__.'/supervisi.php';
        require __DIR__.'/tahfidz.php';
        Route::get('notifikasi', [NotifikasiPenggunaController::class, 'index'])->name('notifikasi.index');
        Route::get('notifikasi/ringkasan', [NotifikasiPenggunaController::class, 'ringkasan'])->name('notifikasi.ringkasan');
        Route::patch('notifikasi/baca-semua', [NotifikasiPenggunaController::class, 'tandaiSemuaDibaca'])->name('notifikasi.baca-semua');
        Route::post('notifikasi/{notifikasiPengguna}/buka', [NotifikasiPenggunaController::class, 'buka'])->name('notifikasi.buka');
        Route::patch('notifikasi/{notifikasiPengguna}/baca', [NotifikasiPenggunaController::class, 'tandaiDibaca'])->name('notifikasi.baca');

        Route::get('beranda', [BerandaController::class, 'index'])
            ->middleware('izin:beranda.akses')
            ->name('beranda');

        Route::middleware('akun_pegawai')->group(function () {
            Route::get('persuratan/tindak-lanjut', [TindakLanjutSuratController::class, 'monitoring'])
                ->middleware('izin:surat.lihat,surat.kelola,surat.sahkan,surat.disposisi')->name('tindak-lanjut-surat.monitoring');
            Route::post('persuratan/{surat}/disposisi', [TindakLanjutSuratController::class, 'disposisi'])
                ->whereNumber('surat')->middleware(['izin:surat.disposisi', 'throttle:30,1'])->name('persuratan.disposisi');
            Route::prefix('tindak-lanjut-surat')->name('tindak-lanjut-surat.')->controller(TindakLanjutSuratController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{tindakLanjut}', 'show')->whereNumber('tindakLanjut')->name('show');
                Route::post('/{tindakLanjut}/laporan', 'laporan')->whereNumber('tindakLanjut')->middleware('throttle:30,1')->name('laporan');
                Route::post('/{tindakLanjut}/tindakan/{aksi}', 'tindakan')->whereNumber('tindakLanjut')
                    ->whereIn('aksi', ['baca', 'mulai', 'ubah', 'terima', 'kembalikan', 'batal'])->middleware('throttle:30,1')->name('tindakan');
                Route::get('/{tindakLanjut}/bukti/{bukti}', 'bukti')->whereNumber(['tindakLanjut', 'bukti'])->name('bukti');
                Route::get('/{tindakLanjut}/berkas/{berkas}', 'berkas')->whereNumber(['tindakLanjut', 'berkas'])->name('berkas');
            });
            Route::prefix('persuratan')->name('persuratan.')->controller(PersuratanController::class)->group(function () {
                Route::get('/pengesahan', 'pemeriksaan')->middleware('izin:surat.sahkan')->name('pemeriksaan');
                Route::middleware('izin:surat.kelola')->group(function () {
                    Route::get('/tambah', 'create')->name('create');
                    Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
                    Route::get('/{surat}/edit', 'edit')->whereNumber('surat')->name('edit');
                    Route::put('/{surat}', 'update')->whereNumber('surat')->name('update');
                });
                Route::middleware('izin:surat.lihat,surat.kelola,surat.sahkan,surat.disposisi')->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('/{surat}', 'show')->whereNumber('surat')->name('show');
                    Route::get('/{surat}/berkas/{berkas}', 'berkas')->whereNumber(['surat', 'berkas'])->name('berkas');
                    Route::post('/{surat}/tindakan/{aksi}', 'tindakan')->whereNumber('surat')
                        ->whereIn('aksi', ['ajukan', 'tarik', 'kembalikan', 'sahkan', 'kirim', 'batal'])->middleware('throttle:30,1')->name('tindakan');
                });
            });
            Route::prefix('surat-saya')->name('surat-saya.')->controller(SuratSayaController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{surat}', 'show')->whereNumber('surat')->name('show');
                Route::post('/{surat}/baca', 'baca')->whereNumber('surat')->name('baca');
                Route::get('/{surat}/berkas/{berkas}', 'berkas')->whereNumber(['surat', 'berkas'])->name('berkas');
            });
        });

        Route::get('presensi-anak', [PresensiAnakController::class, 'index'])
            ->name('presensi-anak.index');
        Route::prefix('umpan-balik-saya')->name('umpan-balik-saya.')->controller(UmpanBalikOrangTuaController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{formulir}', 'show')->name('show');
            Route::post('/{formulir}', 'store')->middleware('throttle:15,1')->name('store');
        });
        Route::prefix('pengaduan-saya')->name('pengaduan-saya.')->controller(PengaduanOrangTuaController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/tambah', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:10,10,pengaduan-orang-tua:')->name('store');
            Route::get('/{tiket}', 'show')->whereNumber('tiket')->name('show');
            Route::post('/{tiket}/informasi', 'informasi')->whereNumber('tiket')->middleware('throttle:20,10,pengaduan-informasi:')->name('informasi');
            Route::get('/{tiket}/lampiran/{lampiran}', 'lampiran')->whereNumber(['tiket', 'lampiran'])->name('lampiran');
        });
        Route::get('pertemuan-saya', [PresensiPertemuanHumasController::class, 'indexOrangTua'])->name('pertemuan-saya.index');
        Route::get('pertemuan-saya/{token}', [PresensiPertemuanHumasController::class, 'showOrangTua'])
            ->where('token', '[A-Za-z0-9]{64}')->name('pertemuan-saya.show');
        Route::post('pertemuan-saya/{token}/hadir', [PresensiPertemuanHumasController::class, 'konfirmasi'])
            ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1')->name('pertemuan-saya.hadir');
        Route::get('akademik-anak', [AkademikAnakController::class, 'index'])
            ->name('akademik-anak.index');
        Route::get('pembinaan-poin-anak', [PembinaanPoinAnakController::class, 'index'])
            ->name('pembinaan-poin-anak.index');
        Route::get('pembinaan-poin-anak/{laporanPembinaanSiswa}', [PembinaanPoinAnakController::class, 'show'])
            ->name('pembinaan-poin-anak.show');
        Route::get('profil-orang-tua', [ProfilOrangTuaController::class, 'edit'])
            ->name('profil-orang-tua.edit');
        Route::put('profil-orang-tua', [ProfilOrangTuaController::class, 'update'])
            ->name('profil-orang-tua.update');
        Route::get('profil-siswa', [ProfilSiswaController::class, 'show'])
            ->name('profil-siswa.show');

        Route::get('progress-kasus-saya', [ProgressKasusSiswaController::class, 'index'])
            ->name('progress-kasus-siswa.index');
        Route::get('progress-kasus-saya/{laporanPembinaanSiswa}', [ProgressKasusSiswaController::class, 'show'])
            ->name('progress-kasus-siswa.show');
        Route::get('nilai-saya', [NilaiSayaController::class, 'index'])
            ->name('nilai-saya.index');
        Route::get('rapor-sts-saya', [RaporStsSayaController::class, 'index'])->name('rapor-sts-saya.index');
        Route::get('rapor-sts-saya/{id}', [RaporStsSayaController::class, 'show'])->whereNumber('id')->name('rapor-sts-saya.show');
        Route::get('ujian-saya', [UjianSayaController::class, 'index'])
            ->name('ujian-saya.index');
        Route::post('ujian-saya/{pesertaUjianCbt}/masuk', [AksesUjianCbtController::class, 'masukDariAkunSiswa'])
            ->middleware('throttle:10,1')
            ->name('ujian-saya.masuk');
        Route::get('survei-pembelajaran/{guruMataPelajaran}/{semester}', [SurveiPembelajaranController::class, 'create'])
            ->name('survei-pembelajaran.create');
        Route::post('survei-pembelajaran/{guruMataPelajaran}/{semester}', [SurveiPembelajaranController::class, 'store'])
            ->name('survei-pembelajaran.store');
        Route::get('hasil-survei-saya', [HasilSurveiSayaController::class, 'index'])
            ->middleware('izin:survei.hasil_pribadi')
            ->name('hasil-survei-saya.index');
        Route::get('monitoring-survei', [MonitoringSurveiController::class, 'index'])
            ->middleware('izin:survei.monitor')
            ->name('monitoring-survei.index');

        Route::middleware('izin:akun.lihat,akun.kelola')->group(function () {
            Route::get('akun-pegawai', [AkunPegawaiController::class, 'index'])->name('akun-pegawai.index');
        });

        Route::middleware('izin:akun_siswa.lihat,akun_siswa.kelola,akun_siswa.cetak')->group(function () {
            Route::get('akun-siswa', [AkunSiswaController::class, 'index'])->name('akun-siswa.index');
        });

        Route::middleware('izin:akun_siswa.cetak,akun_siswa.kelola')->group(function () {
            Route::get('akun-siswa/kelas/{kelas}/cetak', [AkunSiswaController::class, 'cetak'])->name('akun-siswa.cetak');
        });

        Route::middleware('izin:akun.kelola')->group(function () {
            Route::post('akun-pegawai/buat-massal', [AkunPegawaiController::class, 'storeMassal'])->name('akun-pegawai.buat-massal');
            Route::post('akun-pegawai/{pegawai}', [AkunPegawaiController::class, 'store'])->name('akun-pegawai.store');
            Route::patch('akun-pegawai/{pengguna}/reset-password', [AkunPegawaiController::class, 'resetPassword'])->name('akun-pegawai.reset-password');
            Route::patch('akun-pegawai/{pengguna}/status', [AkunPegawaiController::class, 'ubahStatus'])->name('akun-pegawai.status');
            Route::patch('akun-pegawai/{pengguna}/peran', [AkunPegawaiController::class, 'updatePeran'])->name('akun-pegawai.peran.update');
        });

        Route::middleware('izin:akun_siswa.kelola')->group(function () {
            Route::post('akun-siswa/kelas/{kelas}/buat-massal', [AkunSiswaController::class, 'storeMassal'])->name('akun-siswa.buat-massal');
            Route::post('akun-siswa/{siswa}', [AkunSiswaController::class, 'store'])->name('akun-siswa.store');
            Route::patch('akun-siswa/{pengguna}/reset-password', [AkunSiswaController::class, 'resetPassword'])->name('akun-siswa.reset-password');
            Route::patch('akun-siswa/{pengguna}/status', [AkunSiswaController::class, 'ubahStatus'])->name('akun-siswa.status');
        });

        Route::middleware('izin:akun_orang_tua.lihat,akun_orang_tua.kelola,akun_orang_tua.cetak')->group(function () {
            Route::get('akun-orang-tua', [AkunOrangTuaController::class, 'index'])->name('akun-orang-tua.index');
        });

        Route::middleware('izin:akun_orang_tua.cetak,akun_orang_tua.kelola')->group(function () {
            Route::get('akun-orang-tua/kelas/{kelas}/cetak', [AkunOrangTuaController::class, 'cetak'])->name('akun-orang-tua.cetak');
        });

        Route::middleware('izin:akun_orang_tua.kelola')->group(function () {
            Route::post('akun-orang-tua/kelas/{kelas}/buat-massal', [AkunOrangTuaController::class, 'storeMassal'])->name('akun-orang-tua.buat-massal');
            Route::post('akun-orang-tua/{siswa}', [AkunOrangTuaController::class, 'store'])->name('akun-orang-tua.store');
            Route::patch('akun-orang-tua/{pengguna}/reset-password', [AkunOrangTuaController::class, 'resetPassword'])->name('akun-orang-tua.reset-password');
            Route::patch('akun-orang-tua/{pengguna}/status', [AkunOrangTuaController::class, 'ubahStatus'])->name('akun-orang-tua.status');
        });

        Route::resource('peran', PeranController::class)
            ->only(['index'])
            ->middleware('izin:peran.lihat,peran.kelola');
        Route::resource('peran', PeranController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:peran.kelola');

        Route::get('aktivitas-login', [AktivitasLoginController::class, 'index'])
            ->middleware('izin:aktivitas_login.lihat')
            ->name('aktivitas-login.index');

        Route::middleware('izin:cadangan_database.kelola')->group(function () {
            Route::get('cadangan-database', [CadanganDatabaseController::class, 'index'])->name('cadangan-database.index');
            Route::post('cadangan-database', [CadanganDatabaseController::class, 'store'])->name('cadangan-database.store');
            Route::post('cadangan-database/pulihkan-unggahan', [CadanganDatabaseController::class, 'restoreUpload'])->name('cadangan-database.restore-upload');
            Route::get('cadangan-database/{namaFile}/unduh', [CadanganDatabaseController::class, 'download'])->name('cadangan-database.download');
            Route::post('cadangan-database/{namaFile}/pulihkan', [CadanganDatabaseController::class, 'restore'])->name('cadangan-database.restore');
            Route::delete('cadangan-database/{namaFile}', [CadanganDatabaseController::class, 'destroy'])->name('cadangan-database.destroy');
        });

        Route::middleware('izin:pegawai.kelola')->group(function () {
            Route::get('pegawai/import', [PegawaiController::class, 'createImport'])->name('pegawai.import.create');
            Route::post('pegawai/import', [PegawaiController::class, 'storeImport'])->name('pegawai.import.store');
        });
        Route::middleware('izin:pegawai.profil')->group(function () {
            Route::get('profil-saya', [ProfilPegawaiController::class, 'edit'])->name('profil-pegawai.edit');
            Route::put('profil-saya', [ProfilPegawaiController::class, 'update'])->name('profil-pegawai.update');
            Route::post('profil-saya/foto', [ProfilPegawaiController::class, 'updateFoto'])->name('profil-pegawai.foto.update');
        });
        Route::post('pegawai/{pegawai}/foto', [PegawaiController::class, 'updateFoto'])
            ->middleware('izin:pegawai.kelola')
            ->name('pegawai.foto.update');
        Route::get('foto-identitas', [FotoIdentitasController::class, 'index'])
            ->middleware('izin:siswa.kelola,pegawai.kelola')
            ->name('foto-identitas.index');
        Route::resource('pegawai', PegawaiController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:pegawai.kelola');
        Route::resource('pegawai', PegawaiController::class)
            ->only(['index', 'show'])
            ->middleware('izin:pegawai.lihat,pegawai.kelola');

        Route::middleware('izin:siswa.kelola')->group(function () {
            Route::get('siswa/import', [SiswaController::class, 'createImport'])->name('siswa.import.create');
            Route::post('siswa/import', [SiswaController::class, 'storeImport'])->name('siswa.import.store');
            Route::post('siswa/{siswa}/foto', [SiswaController::class, 'updateFoto'])->name('siswa.foto.update');
        });
        Route::resource('siswa', SiswaController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:siswa.kelola');
        Route::resource('siswa', SiswaController::class)
            ->only(['index', 'show'])
            ->middleware('izin:siswa.lihat,siswa.kelola');
        Route::prefix('profil-siswa-terpadu')->name('profil-siswa-terpadu.')
            ->middleware(SesiPengerjaanUjian::class)->controller(ProfilSiswaTerpaduController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{siswa}', 'show')->whereNumber('siswa')->name('show');
            });

        Route::get('kartu-pelajar', [KartuPelajarController::class, 'index'])
            ->middleware('izin:kartu_pelajar.lihat,kartu_pelajar.cetak')
            ->name('kartu-pelajar.index');
        Route::get('kartu-pegawai', [KartuPegawaiController::class, 'index'])
            ->middleware('izin:pegawai.lihat,pegawai.kelola')
            ->name('kartu-pegawai.index');

        Route::resource('tahun-pelajaran', TahunPelajaranController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:tahun_pelajaran.kelola');
        Route::resource('tahun-pelajaran', TahunPelajaranController::class)
            ->only(['index', 'show'])
            ->middleware('izin:tahun_pelajaran.lihat,tahun_pelajaran.kelola');

        Route::resource('mata-pelajaran', MataPelajaranController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:mata_pelajaran.kelola');
        Route::resource('mata-pelajaran', MataPelajaranController::class)
            ->only(['index', 'show'])
            ->middleware('izin:mata_pelajaran.lihat,mata_pelajaran.kelola');

        Route::resource('guru-mata-pelajaran', GuruMataPelajaranController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:guru_mapel.kelola');
        Route::get(
            'guru-mata-pelajaran/{guruMataPelajaran}/ganti-guru',
            [PergantianGuruMataPelajaranController::class, 'edit'],
        )
            ->middleware('izin:guru_mapel.kelola')
            ->name('guru-mata-pelajaran.ganti-guru');
        Route::put(
            'guru-mata-pelajaran/{guruMataPelajaran}/ganti-guru',
            [PergantianGuruMataPelajaranController::class, 'update'],
        )
            ->middleware('izin:guru_mapel.kelola')
            ->name('guru-mata-pelajaran.simpan-pergantian');
        Route::resource('guru-mata-pelajaran', GuruMataPelajaranController::class)
            ->only(['index', 'show'])
            ->middleware('izin:guru_mapel.lihat,guru_mapel.kelola');
        Route::resource('jam-pelajaran', JamPelajaranController::class)
            ->middleware('admin');
        Route::get('jadwal-pelajaran/susun', [JadwalPelajaranController::class, 'susun'])
            ->middleware('izin:jadwal.kelola')
            ->name('jadwal-pelajaran.susun');
        Route::post('jadwal-pelajaran/susun', [JadwalPelajaranController::class, 'simpanMassal'])
            ->middleware('izin:jadwal.kelola')
            ->name('jadwal-pelajaran.simpan-massal');
        Route::resource('jadwal-pelajaran', JadwalPelajaranController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:jadwal.kelola');
        Route::resource('jadwal-pelajaran', JadwalPelajaranController::class)
            ->only(['index', 'show'])
            ->middleware('izin:jadwal.lihat,jadwal.kelola');
        Route::get('jadwal-saya', [JadwalSayaController::class, 'index'])
            ->middleware('izin:jadwal.pribadi')
            ->name('jadwal-saya.index');
        Route::get('jadwal-kelas-saya', [JadwalKelasSayaController::class, 'index'])
            ->middleware('izin:jadwal.lihat')
            ->name('jadwal-kelas-saya.index');
        Route::get('tugas-pengawas-ujian/susulan/{kelompokSusulan}', [TugasPengawasUjianController::class, 'showSusulan'])->name('tugas-pengawas-ujian.susulan.show');
        Route::middleware('akun_pegawai')->group(function () {
            Route::get('tugas-pengawas-ujian', [TugasPengawasUjianController::class, 'index'])->name('tugas-pengawas-ujian.index');
            Route::get('tugas-pengawas-ujian/{ruangUjianCbt}', [TugasPengawasUjianController::class, 'show'])->name('tugas-pengawas-ujian.show');
            Route::get('tugas-pengawas-ujian/{ruangUjianCbt}/peserta/{pesertaUjianCbt}/riwayat-mode-aman', [TugasPengawasUjianController::class, 'riwayatModeAman'])->name('tugas-pengawas-ujian.mode-aman.riwayat');
            Route::post('tugas-pengawas-ujian/{ruangUjianCbt}/peserta/{pesertaUjianCbt}/buka-mode-aman', [TugasPengawasUjianController::class, 'bukaModeAman'])->name('tugas-pengawas-ujian.mode-aman.buka');
            Route::post('tugas-pengawas-ujian/{ruangUjianCbt}/bukti', [TugasPengawasUjianController::class, 'storeBukti'])->name('tugas-pengawas-ujian.bukti.store');
            Route::get('tugas-pengawas-ujian/{ruangUjianCbt}/bukti/{buktiRuangUjianCbt}', [TugasPengawasUjianController::class, 'lihatBukti'])->name('tugas-pengawas-ujian.bukti.show');
            Route::delete('tugas-pengawas-ujian/{ruangUjianCbt}/bukti/{buktiRuangUjianCbt}', [TugasPengawasUjianController::class, 'destroyBukti'])->name('tugas-pengawas-ujian.bukti.destroy');
            Route::patch('tugas-pengawas-ujian/{ruangUjianCbt}/kirim', [TugasPengawasUjianController::class, 'kirim'])->name('tugas-pengawas-ujian.kirim');
        });
        Route::patch('tugas-pengawas-ujian/{ruangUjianCbt}/periksa', [TugasPengawasUjianController::class, 'periksa'])
            ->middleware('izin:cbt.panitia,cbt.kelola')
            ->name('tugas-pengawas-ujian.periksa');
        Route::get('kelas-wali', [KelasWaliController::class, 'index'])
            ->middleware('izin:kelas.lihat')
            ->name('kelas-wali.index');
        Route::resource('jenis-perangkat-ajar', JenisPerangkatAjarController::class)
            ->middleware('izin:perangkat_ajar.jenis_kelola');
        Route::resource('pertanyaan-survei-pembelajaran', PertanyaanSurveiPembelajaranController::class)
            ->only(['index', 'create', 'store', 'edit', 'update'])
            ->middleware('izin:survei.pertanyaan_kelola');
        Route::patch(
            'pertanyaan-survei-pembelajaran/{pertanyaanSurveiPembelajaran}/status',
            [PertanyaanSurveiPembelajaranController::class, 'ubahStatus'],
        )
            ->middleware('izin:survei.pertanyaan_kelola')
            ->name('pertanyaan-survei-pembelajaran.status');
        Route::get('pusat-cbt', [PusatCbtController::class, 'index'])
            ->middleware('izin:cbt.lihat,cbt.kelola,cbt.soal_kelola,cbt.presensi,cbt.asesmen_kelola,cbt.panitia,cbt.terpusat_lihat')
            ->name('pusat-cbt.index');
        Route::middleware('izin:cbt.soal_kelola,cbt.kelola,cbt.panitia,cbt.terpusat_lihat')->group(function () {
            Route::get('paket-soal-ujian-terpusat', [PaketSoalUjianTerpusatController::class, 'index'])->name('paket-soal-terpusat.index');
            Route::get('paket-soal-ujian-terpusat/{jadwalUjianCbt}', [PaketSoalUjianTerpusatController::class, 'show'])->name('paket-soal-terpusat.show');
        });
        Route::get('paket-soal-ujian-terpusat/{jadwalUjianCbt}/bank-soal', [PaketSoalUjianTerpusatController::class, 'bankSoal'])
            ->middleware('izin:cbt.soal_kelola,cbt.kelola')
            ->name('paket-soal-terpusat.bank-soal');
        Route::put('paket-soal-ujian-terpusat/{jadwalUjianCbt}', [PaketSoalUjianTerpusatController::class, 'update'])
            ->middleware('izin:cbt.soal_kelola,cbt.kelola')
            ->name('paket-soal-terpusat.update');
        Route::resource('asesmen-kelas-cbt', AsesmenKelasCbtController::class)
            ->parameters(['asesmen-kelas-cbt' => 'ujianCbt'])
            ->middleware('izin:cbt.asesmen_kelola,cbt.kelola');
        Route::middleware('izin:cbt.panitia,cbt.terpusat_lihat,cbt.kelola')->group(function () {
            Route::get('ujian-terpusat', [UjianTerpusatController::class, 'index'])->name('ujian-terpusat.index');
            Route::get('ujian-terpusat/{kegiatanUjianCbt}', [UjianTerpusatController::class, 'show'])->name('ujian-terpusat.show');
            Route::get('ujian-terpusat/{kegiatanUjianCbt}/jadwal-peserta', [PelaksanaanUjianTerpusatController::class, 'index'])->name('ujian-terpusat.pelaksanaan.index');
            Route::get('ujian-terpusat/{kegiatanUjianCbt}/pembagian-peserta/{kelompokPeserta}', [PembagianPesertaUjianTerpusatController::class, 'show'])->name('ujian-terpusat.peserta.show');
            Route::get('ujian-terpusat/{kegiatanUjianCbt}/pembagian-peserta/{kelompokPeserta}/ruang/{ruangKegiatanUjianCbt}/label-meja', [PembagianPesertaUjianTerpusatController::class, 'cetakLabelMeja'])->name('ujian-terpusat.peserta.label-meja');
            Route::get('ujian-terpusat/{kegiatanUjianCbt}/jadwal/{jadwalUjianCbt}/ruang/{ruangKegiatanUjianCbt}/dokumen', [PelaksanaanNilaiUjianTerpusatController::class, 'cetakDokumenRuang'])->name('ujian-terpusat.dokumen-ruang.cetak');
        });
        Route::get('ujian-terpusat/{kegiatanUjianCbt}/pelaksanaan-nilai', [PelaksanaanNilaiUjianTerpusatController::class, 'index'])
            ->middleware('izin:cbt.soal_kelola,cbt.panitia,cbt.terpusat_lihat,cbt.kelola')
            ->name('ujian-terpusat.pelaksanaan-nilai.index');
        Route::get('ujian-terpusat/{kegiatanUjianCbt}/nilai-hasil', [PelaksanaanNilaiUjianTerpusatController::class, 'hasil'])
            ->middleware('izin:cbt.soal_kelola,cbt.panitia,cbt.terpusat_lihat,cbt.kelola')
            ->name('ujian-terpusat.nilai-hasil.index');
        Route::middleware('izin:cbt.kelola')->group(function () {
            Route::get('simulasi-cbt', [UjianTerpusatController::class, 'simulasi'])->name('simulasi-cbt.index');
            Route::get('ujian-terpusat-baru', [UjianTerpusatController::class, 'create'])->name('ujian-terpusat.create');
            Route::post('ujian-terpusat', [UjianTerpusatController::class, 'store'])->name('ujian-terpusat.store');
            Route::get('ujian-terpusat/{kegiatanUjianCbt}/edit', [UjianTerpusatController::class, 'edit'])->name('ujian-terpusat.edit');
            Route::put('ujian-terpusat/{kegiatanUjianCbt}', [UjianTerpusatController::class, 'update'])->name('ujian-terpusat.update');
            Route::delete('ujian-terpusat/{kegiatanUjianCbt}', [UjianTerpusatController::class, 'destroy'])->name('ujian-terpusat.destroy');
            Route::post('ujian-terpusat/{kegiatanUjianCbt}/panitia', [PanitiaUjianTerpusatController::class, 'store'])->name('ujian-terpusat.panitia.store');
            Route::delete('ujian-terpusat/{kegiatanUjianCbt}/panitia/{panitiaUjianCbt}', [PanitiaUjianTerpusatController::class, 'destroy'])->name('ujian-terpusat.panitia.destroy');
        });
        Route::middleware('izin:cbt.panitia,cbt.kelola')->group(function () {
            Route::post('ujian-terpusat/{kegiatanUjianCbt}/sesi', [SesiKegiatanUjianCbtController::class, 'store'])->name('ujian-terpusat.sesi.store');
            Route::put('ujian-terpusat/{kegiatanUjianCbt}/sesi/{sesiKegiatanUjianCbt}', [SesiKegiatanUjianCbtController::class, 'update'])->name('ujian-terpusat.sesi.update');
            Route::delete('ujian-terpusat/{kegiatanUjianCbt}/sesi/{sesiKegiatanUjianCbt}', [SesiKegiatanUjianCbtController::class, 'destroy'])->name('ujian-terpusat.sesi.destroy');
            Route::post('ujian-terpusat/{kegiatanUjianCbt}/ruang', [RuangKegiatanUjianCbtController::class, 'store'])->name('ujian-terpusat.ruang.store');
            Route::put('ujian-terpusat/{kegiatanUjianCbt}/ruang/{ruangKegiatanUjianCbt}', [RuangKegiatanUjianCbtController::class, 'update'])->name('ujian-terpusat.ruang.update');
            Route::delete('ujian-terpusat/{kegiatanUjianCbt}/ruang/{ruangKegiatanUjianCbt}', [RuangKegiatanUjianCbtController::class, 'destroy'])->name('ujian-terpusat.ruang.destroy');
            Route::post('ujian-terpusat/{kegiatanUjianCbt}/penetapan-ruang', [PembagianPesertaUjianTerpusatController::class, 'atur'])->name('ujian-terpusat.peserta.atur');
            Route::post('ujian-terpusat/{kegiatanUjianCbt}/pembagian-peserta/{kelompokPeserta}/bangkitkan', [PembagianPesertaUjianTerpusatController::class, 'bangkitkan'])->name('ujian-terpusat.peserta.bangkitkan');
            Route::delete('ujian-terpusat/{kegiatanUjianCbt}/pembagian-peserta/{kelompokPeserta}', [PembagianPesertaUjianTerpusatController::class, 'destroy'])->name('ujian-terpusat.peserta.destroy');
            Route::post('ujian-terpusat/{kegiatanUjianCbt}/jadwal', [JadwalUjianTerpusatController::class, 'store'])->name('ujian-terpusat.jadwal.store');
            Route::post('ujian-terpusat/{kegiatanUjianCbt}/folder-soal', [JadwalUjianTerpusatController::class, 'siapkanFolderSoal'])->name('ujian-terpusat.folder-soal.siapkan');
            Route::put('ujian-terpusat/{kegiatanUjianCbt}/jadwal/{jadwalUjianCbt}', [JadwalUjianTerpusatController::class, 'update'])->name('ujian-terpusat.jadwal.update');
            Route::delete('ujian-terpusat/{kegiatanUjianCbt}/jadwal/{jadwalUjianCbt}', [JadwalUjianTerpusatController::class, 'destroy'])->name('ujian-terpusat.jadwal.destroy');
            Route::put('ujian-terpusat/{kegiatanUjianCbt}/jadwal/{jadwalUjianCbt}/pengawas', [PelaksanaanNilaiUjianTerpusatController::class, 'updatePengawasMassal'])->name('ujian-terpusat.pengawas.massal');
            Route::put('ujian-terpusat/{kegiatanUjianCbt}/jadwal/{jadwalUjianCbt}/pengawas/{ruangKegiatanUjianCbt}', [PelaksanaanNilaiUjianTerpusatController::class, 'updatePengawas'])->name('ujian-terpusat.pengawas.update');
            Route::patch('ujian-terpusat/{kegiatanUjianCbt}/jadwal/{jadwalUjianCbt}/pengawas/{ruangKegiatanUjianCbt}/ganti', [PelaksanaanNilaiUjianTerpusatController::class, 'gantiPengawas'])->name('ujian-terpusat.pengawas.ganti');
            Route::post('ujian-terpusat/{kegiatanUjianCbt}/jadwal/{jadwalUjianCbt}/susulan/calon-manual', [PelaksanaanNilaiUjianTerpusatController::class, 'tambahkanCalonSusulanManual'])->name('ujian-terpusat.susulan.calon-manual');
            Route::post('ujian-terpusat/{kegiatanUjianCbt}/jadwal/{jadwalUjianCbt}/susulan/buka', [PelaksanaanNilaiUjianTerpusatController::class, 'bukaUntukSusulan'])->name('ujian-terpusat.susulan.buka');
            Route::post('ujian-terpusat/{kegiatanUjianCbt}/jadwal/{jadwalUjianCbt}/susulan/tanpa-cbt', [PelaksanaanNilaiUjianTerpusatController::class, 'tetapkanTanpaSusulan'])->name('ujian-terpusat.susulan.tanpa-cbt');
            Route::post('ujian-terpusat/{kegiatanUjianCbt}/jadwal/{jadwalUjianCbt}/susulan', [PelaksanaanNilaiUjianTerpusatController::class, 'jadwalkanSusulan'])->name('ujian-terpusat.susulan.store');
            Route::patch('ujian-terpusat/{kegiatanUjianCbt}/jadwal/{jadwalUjianCbt}/susulan/{pesertaUjianCbt}/batalkan', [PelaksanaanNilaiUjianTerpusatController::class, 'batalkanSusulan'])->name('ujian-terpusat.susulan.batalkan');
        });
        Route::resource('ujian-cbt', UjianCbtController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:cbt.kelola');
        Route::middleware(['izin:cbt.asesmen_kelola,cbt.kelola', 'akses_ujian_cbt'])->group(function () {
            Route::get('ujian-cbt/{ujianCbt}/soal', [SoalUjianCbtController::class, 'edit'])->name('ujian-cbt.soal.edit');
            Route::put('ujian-cbt/{ujianCbt}/soal', [SoalUjianCbtController::class, 'update'])->name('ujian-cbt.soal.update');
        });
        Route::middleware(['izin:cbt.asesmen_kelola,cbt.soal_kelola,cbt.panitia,cbt.terpusat_lihat,cbt.kelola', 'akses_ujian_cbt'])->group(function () {
            Route::get('ujian-cbt/{ujianCbt}/monitoring', [MonitoringUjianCbtController::class, 'index'])->name('ujian-cbt.monitoring.index');
            Route::post('ujian-cbt/{ujianCbt}/monitoring/peserta/{pesertaUjianCbt}/buka-mode-aman', [MonitoringUjianCbtController::class, 'bukaModeAman'])
                ->whereNumber('pesertaUjianCbt')->middleware(['akun_pegawai', 'throttle:30,1'])
                ->name('ujian-cbt.monitoring.buka-mode-aman');
            Route::get('ujian-cbt/{ujianCbt}/hasil', [RekapHasilUjianCbtController::class, 'index'])->name('ujian-cbt.hasil.index');
            Route::get('ujian-cbt/{ujianCbt}/hasil/analisis-soal', [AnalisisSoalCbtController::class, 'index'])->name('ujian-cbt.hasil.analisis-soal');
            Route::get('ujian-cbt/{ujianCbt}/hasil/analisis-soal/{soalUjianCbt}', [AnalisisSoalCbtController::class, 'show'])->name('ujian-cbt.hasil.rincian-soal');
        });
        Route::get('ujian-cbt/{ujianCbt}/hasil/export-excel', ExportHasilUjianCbtController::class)
            ->middleware(['izin:cbt.asesmen_kelola,cbt.soal_kelola,cbt.kelola', 'akses_ujian_cbt'])
            ->name('ujian-cbt.hasil.export-excel');
        Route::patch('ujian-cbt/{ujianCbt}/peserta/{pesertaUjianCbt}/waktu-tambahan', [WaktuTambahanPesertaUjianCbtController::class, 'update'])
            ->middleware(['izin:cbt.panitia,cbt.kelola', 'akses_ujian_cbt'])
            ->name('ujian-cbt.waktu-tambahan.update');
        Route::middleware(['izin:cbt.asesmen_kelola,cbt.soal_kelola,cbt.kelola', 'akses_ujian_cbt'])->group(function () {
            Route::post('ujian-cbt/{ujianCbt}/koreksi-otomatis', [KoreksiOtomatisUjianCbtController::class, 'store'])->name('ujian-cbt.koreksi-otomatis.store');
            Route::get('ujian-cbt/{ujianCbt}/koreksi-manual', [KoreksiManualUjianCbtController::class, 'index'])->name('ujian-cbt.koreksi-manual.index');
            Route::put('ujian-cbt/{ujianCbt}/koreksi-manual', [KoreksiManualUjianCbtController::class, 'update'])->name('ujian-cbt.koreksi-manual.update');
            Route::get('ujian-cbt/{ujianCbt}/koreksi-manual/{jawabanPesertaUjianCbt}/berkas', [KoreksiManualUjianCbtController::class, 'downloadBerkas'])->name('ujian-cbt.koreksi-manual.berkas');
            Route::post('ujian-cbt/{ujianCbt}/terapkan-nilai', [TerapkanNilaiCbtController::class, 'store'])->name('ujian-cbt.terapkan-nilai.store');
        });
        Route::middleware(['izin:cbt.soal_kelola,cbt.kelola', 'akses_ujian_cbt'])->group(function () {
            Route::patch('ujian-cbt/{ujianCbt}/hasil/finalisasi', [FinalisasiHasilUjianTerpusatController::class, 'finalisasi'])->name('ujian-cbt.hasil.finalisasi');
            Route::delete('ujian-cbt/{ujianCbt}/hasil/finalisasi', [FinalisasiHasilUjianTerpusatController::class, 'batalkanFinalisasi'])->name('ujian-cbt.hasil.finalisasi.destroy');
            Route::patch('ujian-cbt/{ujianCbt}/hasil/publikasi', [FinalisasiHasilUjianTerpusatController::class, 'publikasikan'])->name('ujian-cbt.hasil.publikasi');
            Route::delete('ujian-cbt/{ujianCbt}/hasil/publikasi', [FinalisasiHasilUjianTerpusatController::class, 'batalkanPublikasi'])->name('ujian-cbt.hasil.publikasi.destroy');
        });
        Route::middleware(['izin:cbt.kelola', 'ujian_terpusat'])->group(function () {
            Route::get('ujian-cbt/{ujianCbt}/peserta', [PesertaUjianCbtController::class, 'index'])->name('ujian-cbt.peserta.index');
            Route::post('ujian-cbt/{ujianCbt}/peserta/generate', [PesertaUjianCbtController::class, 'storeMassal'])->name('ujian-cbt.peserta.generate');
            Route::put('ujian-cbt/{ujianCbt}/peserta', [PesertaUjianCbtController::class, 'update'])->name('ujian-cbt.peserta.update');
            Route::get('ujian-cbt/{ujianCbt}/ruang', [RuangUjianCbtController::class, 'index'])->name('ujian-cbt.ruang.index');
            Route::get('ujian-cbt/{ujianCbt}/ruang/cetak', [RuangUjianCbtController::class, 'cetak'])->name('ujian-cbt.ruang.cetak');
            Route::post('ujian-cbt/{ujianCbt}/ruang', [RuangUjianCbtController::class, 'store'])->name('ujian-cbt.ruang.store');
            Route::post('ujian-cbt/{ujianCbt}/ruang/generate', [RuangUjianCbtController::class, 'storeMassal'])->name('ujian-cbt.ruang.generate');
            Route::post('ujian-cbt/{ujianCbt}/ruang/bagi-otomatis', [RuangUjianCbtController::class, 'bagiOtomatis'])->name('ujian-cbt.ruang.bagi-otomatis');
            Route::put('ujian-cbt/{ujianCbt}/ruang/peserta', [RuangUjianCbtController::class, 'updatePeserta'])->name('ujian-cbt.ruang.peserta.update');
            Route::post('ujian-cbt/{ujianCbt}/ruang/{ruangUjianCbt}/bukti', [RuangUjianCbtController::class, 'updateBukti'])->name('ujian-cbt.ruang.bukti.update');
            Route::get('ujian-cbt/{ujianCbt}/ruang/{ruangUjianCbt}/bukti/{jenis}', [RuangUjianCbtController::class, 'downloadBukti'])->name('ujian-cbt.ruang.bukti.download');
            Route::delete('ujian-cbt/{ujianCbt}/ruang/{ruangUjianCbt}/bukti/{jenis}', [RuangUjianCbtController::class, 'destroyBukti'])->name('ujian-cbt.ruang.bukti.destroy');
            Route::put('ujian-cbt/{ujianCbt}/ruang/{ruangUjianCbt}', [RuangUjianCbtController::class, 'update'])->name('ujian-cbt.ruang.update');
            Route::delete('ujian-cbt/{ujianCbt}/ruang/{ruangUjianCbt}', [RuangUjianCbtController::class, 'destroy'])->name('ujian-cbt.ruang.destroy');
            Route::put('ujian-cbt/{ujianCbt}/ruang/{ruangUjianCbt}/kunci', [RuangUjianCbtController::class, 'kunci'])->name('ujian-cbt.ruang.kunci');
            Route::put('ujian-cbt/{ujianCbt}/ruang/{ruangUjianCbt}/buka-kunci', [RuangUjianCbtController::class, 'bukaKunci'])->name('ujian-cbt.ruang.buka-kunci');
            Route::post('ujian-cbt/{ujianCbt}/sesi', [SesiUjianCbtController::class, 'store'])->name('ujian-cbt.sesi.store');
            Route::put('ujian-cbt/{ujianCbt}/sesi/{sesiUjianCbt}', [SesiUjianCbtController::class, 'update'])->name('ujian-cbt.sesi.update');
            Route::delete('ujian-cbt/{ujianCbt}/sesi/{sesiUjianCbt}', [SesiUjianCbtController::class, 'destroy'])->name('ujian-cbt.sesi.destroy');
        });
        Route::get('presensi-ujian-cbt', [PresensiUjianCbtController::class, 'index'])->name('presensi-ujian-cbt.index');
        Route::get('presensi-ujian-cbt/{ujianCbt}/{ruangUjianCbt}', [PresensiUjianCbtController::class, 'show'])->name('presensi-ujian-cbt.show');
        Route::post('presensi-ujian-cbt/{ujianCbt}/{ruangUjianCbt}/scan', [PresensiUjianCbtController::class, 'scan'])->name('presensi-ujian-cbt.scan');
        Route::put('presensi-ujian-cbt/{ujianCbt}/{ruangUjianCbt}/peserta/{pesertaUjianCbt}', [PresensiUjianCbtController::class, 'updateManual'])->name('presensi-ujian-cbt.manual');
        Route::get('ujian-cbt', [UjianCbtController::class, 'index'])
            ->middleware('izin:cbt.lihat,cbt.kelola,cbt.soal_kelola,cbt.presensi,cbt.asesmen_kelola,cbt.panitia,cbt.terpusat_lihat')
            ->name('ujian-cbt.index');
        Route::get('ujian-cbt/{ujianCbt}', [UjianCbtController::class, 'show'])
            ->middleware('izin:cbt.lihat,cbt.kelola')
            ->name('ujian-cbt.show');
        Route::resource('soal-cbt', SoalCbtController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:cbt.kelola,cbt.soal_kelola');
        Route::middleware('izin:cbt.kelola,cbt.soal_kelola')->group(function () {
            Route::post('folder-soal-cbt', [SoalCbtController::class, 'simpanFolder'])->name('folder-soal-cbt.store');
            Route::put('folder-soal-cbt/{folder}', [SoalCbtController::class, 'ubahFolder'])->name('folder-soal-cbt.update');
            Route::delete('folder-soal-cbt/{folder}', [SoalCbtController::class, 'hapusFolder'])->name('folder-soal-cbt.destroy');
            Route::post('folder-soal-cbt/{folder}/anggota', [SoalCbtController::class, 'anggotaFolder'])->name('folder-soal-cbt.anggota');
        });
        Route::resource('soal-cbt', SoalCbtController::class)
            ->only(['index', 'show'])
            ->middleware('izin:cbt.lihat,cbt.kelola,cbt.soal_kelola');
        Route::middleware('izin:perangkat_ajar.upload')->group(function () {
            Route::get('perangkat-ajar-saya', [PerangkatAjarSayaController::class, 'index'])->name('perangkat-ajar-saya.index');
            Route::get('perangkat-ajar-saya/create', [PerangkatAjarSayaController::class, 'create'])->name('perangkat-ajar-saya.create');
            Route::post('perangkat-ajar-saya', [PerangkatAjarSayaController::class, 'store'])->name('perangkat-ajar-saya.store');
            Route::get('perangkat-ajar-saya/{perangkatAjar}/edit', [PerangkatAjarSayaController::class, 'edit'])->name('perangkat-ajar-saya.edit');
            Route::put('perangkat-ajar-saya/{perangkatAjar}', [PerangkatAjarSayaController::class, 'update'])->name('perangkat-ajar-saya.update');
        });
        Route::middleware('izin:perangkat_ajar.upload,perangkat_ajar.lihat,perangkat_ajar.periksa')->group(function () {
            Route::get('perangkat-ajar-saya/{perangkatAjar}', [PerangkatAjarSayaController::class, 'show'])->name('perangkat-ajar-saya.show');
            Route::get('perangkat-ajar-saya/{perangkatAjar}/unduh', [PerangkatAjarSayaController::class, 'download'])->name('perangkat-ajar-saya.download');
            Route::get('riwayat-file-perangkat-ajar/{riwayatFilePerangkatAjar}/unduh', [PerangkatAjarSayaController::class, 'downloadRiwayat'])->name('perangkat-ajar-saya.download-riwayat');
        });
        Route::middleware('izin:perangkat_ajar.lihat,perangkat_ajar.periksa')->group(function () {
            Route::get('pemeriksaan-perangkat-ajar', [PemeriksaanPerangkatAjarController::class, 'index'])->name('pemeriksaan-perangkat-ajar.index');
            Route::get('pemeriksaan-perangkat-ajar/guru/{pegawai}', [PemeriksaanPerangkatAjarController::class, 'show'])->name('pemeriksaan-perangkat-ajar.show');
            Route::get('pemeriksaan-perangkat-ajar/dokumen/{perangkatAjar}/pratinjau', [PemeriksaanPerangkatAjarController::class, 'preview'])->name('pemeriksaan-perangkat-ajar.preview');
        });
        Route::middleware('izin:perangkat_ajar.periksa')->group(function () {
            Route::get('pemeriksaan-perangkat-ajar/dokumen/{perangkatAjar}/edit', [PemeriksaanPerangkatAjarController::class, 'edit'])->name('pemeriksaan-perangkat-ajar.edit');
            Route::put('pemeriksaan-perangkat-ajar/dokumen/{perangkatAjar}', [PemeriksaanPerangkatAjarController::class, 'update'])->name('pemeriksaan-perangkat-ajar.update');
        });

        Route::middleware('izin:dashboard_humas.lihat')->group(function () {
            Route::get('dashboard-humas', [DashboardHumasController::class, 'index'])->name('dashboard-humas.index');
            Route::get('dashboard-humas/cetak', [DashboardHumasController::class, 'cetak'])->name('dashboard-humas.cetak');
        });

        Route::prefix('portofolio-akreditasi-humas')->name('akreditasi-humas.')->controller(PortofolioAkreditasiHumasController::class)->group(function () {
            Route::middleware('izin:akreditasi_humas.kelola')->group(function () {
                Route::get('/tambah', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{portofolio}/edit', 'edit')->name('edit');
                Route::put('/{portofolio}', 'update')->name('update');
                Route::post('/{portofolio}/status', 'status')->name('status');
                Route::get('/{portofolio}/butir/tambah', 'tambahButir')->name('butir.create');
                Route::post('/{portofolio}/butir', 'simpanButir')->name('butir.store');
                Route::put('/{portofolio}/butir/{butir}', 'simpanButir')->name('butir.update');
                Route::delete('/{portofolio}/butir/{butir}', 'hapusButir')->name('butir.destroy');
                Route::post('/{portofolio}/butir/{butir}/periksa', 'periksa')->name('butir.periksa');
                Route::post('/{portofolio}/butir/{butir}/bukti', 'tambahBukti')->name('bukti.store');
                Route::delete('/{portofolio}/butir/{butir}/bukti/{bukti}', 'lepasBukti')->name('bukti.destroy');
            });
            Route::post('/{portofolio}/bundel', 'export')->middleware('izin:akreditasi_humas.ekspor')->name('export');
            Route::middleware('izin:akreditasi_humas.lihat,akreditasi_humas.kelola')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{portofolio}', 'show')->name('show');
                Route::get('/{portofolio}/cetak', 'cetak')->name('cetak');
                Route::get('/{portofolio}/butir/{butir}', 'butir')->name('butir');
                Route::get('/{portofolio}/butir/{butir}/bukti/{bukti}', 'berkas')->name('bukti.unduh');
            });
        });

        Route::prefix('umpan-balik-humas')->name('umpan-balik-humas.')->controller(UmpanBalikHumasController::class)->group(function () {
            Route::middleware('izin:umpan_balik_humas.kelola')->group(function () {
                Route::get('/tambah', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{formulir}/edit', 'edit')->name('edit');
                Route::put('/{formulir}', 'update')->name('update');
                Route::post('/{formulir}/status', 'status')->name('status');
                Route::post('/{formulir}/tindak-lanjut', 'tindak')->name('tindak.store');
                Route::put('/{formulir}/tindak-lanjut/{tindak}', 'tindak')->name('tindak.update');
            });
            Route::middleware('izin:umpan_balik_humas.lihat,umpan_balik_humas.kelola')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{formulir}', 'show')->name('show');
                Route::get('/{formulir}/cetak', 'cetak')->name('cetak');
            });
        });

        Route::prefix('prestasi-sekolah')->name('prestasi-sekolah.')->controller(PrestasiSekolahController::class)->group(function () {
            Route::middleware('izin:prestasi_sekolah.kelola')->group(function () {
                Route::get('/tambah', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/pilihan-penerima', 'pilihan')->name('pilihan');
                Route::get('/pilihan-dokumen', 'dokumen')->name('dokumen');
                Route::get('/{prestasi}/edit', 'edit')->name('edit');
                Route::put('/{prestasi}', 'update')->name('update');
            });
            Route::post('/export', 'export')->middleware('izin:prestasi_sekolah.ekspor')->name('export');
            Route::middleware('izin:prestasi_sekolah.lihat,prestasi_sekolah.kelola')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/cetak', 'cetak')->name('cetak');
                Route::get('/{prestasi}', 'show')->name('show');
                Route::get('/{prestasi}/berkas/{berkas}', 'berkas')->name('berkas');
            });
        });

        Route::prefix('alumni-humas')->name('alumni-humas.')->controller(AlumniHumasController::class)->group(function () {
            Route::middleware('izin:alumni_humas.kelola')->group(function () {
                Route::get('/tambah', 'create')->name('create');
                Route::get('/pilihan-siswa', 'siswa')->name('siswa');
                Route::post('/', 'store')->name('store');
                Route::get('/{alumni}/edit', 'edit')->name('edit');
                Route::put('/{alumni}', 'update')->name('update');
            });
            Route::post('/export', 'export')->middleware('izin:alumni_humas.ekspor')->name('export');
            Route::middleware('izin:alumni_humas.lihat,alumni_humas.kelola')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/cetak', 'cetak')->name('cetak');
                Route::get('/{alumni}', 'show')->name('show');
            });
        });

        Route::prefix('program-kerja-humas')->name('program-kerja-humas.')->controller(ProgramKerjaHumasController::class)->group(function () {
            Route::middleware('izin:program_kerja_humas.kelola')->group(function () {
                Route::get('/tambah', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{program}/edit', 'edit')->name('edit');
                Route::put('/{program}', 'update')->name('update');
            });
            Route::middleware('izin:program_kerja_humas.lihat,program_kerja_humas.kelola')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{program}/cetak', 'cetak')->name('cetak');
                Route::get('/{program}', 'show')->name('show');
            });
        });
        Route::prefix('program-kerja-humas/{program}/laporan')->name('program-kerja-humas.laporan.')->controller(LaporanPelaksanaanHumasController::class)->group(function () {
            Route::middleware('izin:program_kerja_humas.kelola')->group(function () {
                Route::get('/tambah', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{laporan}/edit', 'edit')->name('edit');
                Route::put('/{laporan}', 'update')->name('update');
                Route::post('/{laporan}/tindakan/{aksi}', 'tindakan')->whereIn('aksi', ['finalisasi', 'revisi', 'batalkan'])->name('tindakan');
                Route::post('/{laporan}/bukti', 'tambahBukti')->name('bukti.store');
                Route::delete('/{laporan}/bukti/{bukti}', 'lepasBukti')->name('bukti.destroy');
            });
            Route::middleware('izin:program_kerja_humas.lihat,program_kerja_humas.kelola')->group(function () {
                Route::get('/{laporan}/cetak', 'cetak')->name('cetak');
                Route::get('/{laporan}/bukti/{bukti}', 'berkas')->name('berkas');
                Route::get('/{laporan}', 'show')->name('show');
            });
        });

        Route::prefix('komite-humas/{periode}/program')->name('komite-humas.program.')->controller(ProgramKomiteHumasController::class)->group(function () {
            Route::middleware('izin:komite_humas.kelola')->group(function () {
                Route::get('/tambah', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{program}/edit', 'edit')->name('edit');
                Route::put('/{program}', 'update')->name('update');
                Route::post('/{program}/rapat', 'hubungkan')->name('rapat.store');
                Route::delete('/{program}/rapat/{agendaHumas}', 'lepas')->name('rapat.destroy');
            });
            Route::middleware('izin:komite_humas.lihat,komite_humas.kelola')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{program}', 'show')->name('show');
            });
        });

        Route::prefix('komite-humas')->name('komite-humas.')->controller(KomiteHumasController::class)->group(function () {
            Route::middleware('izin:komite_humas.kelola')->group(function () {
                Route::get('/tambah', 'create')->name('create');
                Route::get('/pilihan-dokumen', 'dokumen')->name('dokumen');
                Route::post('/', 'store')->name('store');
                Route::get('/{periode}/edit', 'edit')->name('edit');
                Route::put('/{periode}', 'update')->name('update');
            });
            Route::middleware('izin:komite_humas.lihat,komite_humas.kelola')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{periode}', 'show')->name('show');
                Route::get('/{periode}/berkas/{berkas}', 'berkas')->name('berkas');
            });
        });

        Route::prefix('pengaduan-humas')->name('pengaduan-humas.')->controller(PengaduanHumasController::class)->group(function () {
            Route::middleware('izin:pengaduan_humas.kelola')->group(function () {
                Route::get('/tambah', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{tiket}/edit', 'edit')->name('edit');
                Route::put('/{tiket}', 'update')->name('update');
                Route::post('/{tiket}/lampiran', 'tambahLampiran')->name('lampiran.store');
                Route::get('/{tiket}/lampiran/{lampiran}', 'berkas')->name('berkas');
                Route::post('/{tiket}/balasan', 'balasan')->middleware('throttle:30,1,pengaduan-balasan:')->name('balasan');
            });
            Route::middleware('izin:pengaduan_humas.lihat,pengaduan_humas.kelola,pengaduan_humas.tangani')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{tiket}', 'show')->name('show');
                Route::post('/{tiket}/tindakan/{aksi}', 'tindakan')->whereIn('aksi', ['disposisi', 'tarik', 'proses', 'menunggu', 'usulkan-selesai', 'selesaikan', 'tutup', 'buka-kembali'])->name('tindakan');
            });
        });

        Route::prefix('kliping-berita-humas')->name('kliping-berita-humas.')->controller(KlipingBeritaHumasController::class)->group(function () {
            Route::middleware('izin:kliping_berita_humas.kelola')->group(function () {
                Route::get('/tambah', 'create')->name('create');
                Route::get('/pilihan-dokumen', 'dokumen')->name('dokumen');
                Route::post('/', 'store')->name('store');
                Route::get('/{kliping}/edit', 'edit')->name('edit');
                Route::put('/{kliping}', 'update')->name('update');
            });
            Route::middleware('izin:kliping_berita_humas.lihat,kliping_berita_humas.kelola')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{kliping}', 'show')->name('show');
                Route::get('/{kliping}/berkas/{berkas}', 'berkas')->name('berkas');
            });
        });

        Route::prefix('media-resmi-humas')->name('media-resmi-humas.')->controller(MediaResmiHumasController::class)->group(function () {
            Route::middleware('izin:media_resmi_humas.kelola')->group(function () {
                Route::get('/tambah', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{media}/edit', 'edit')->name('edit');
                Route::put('/{media}', 'update')->name('update');
            });
            Route::middleware('izin:media_resmi_humas.lihat,media_resmi_humas.kelola')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{media}', 'show')->name('show');
            });
        });

        Route::prefix('aset-promosi-humas')->name('aset-promosi-humas.')->controller(AsetPromosiHumasController::class)->group(function () {
            Route::middleware('izin:aset_promosi_humas.kelola')->group(function () {
                Route::get('/tambah', 'create')->name('create');
                Route::get('/pilihan-dokumen', 'dokumen')->name('dokumen');
                Route::post('/', 'store')->name('store');
                Route::get('/{aset}/edit', 'edit')->name('edit');
                Route::put('/{aset}', 'update')->name('update');
            });
            Route::middleware('izin:aset_promosi_humas.lihat,aset_promosi_humas.kelola')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{aset}', 'show')->name('show');
                Route::get('/{aset}/berkas/{berkas}', 'berkas')->name('berkas');
            });
        });

        Route::prefix('faq-humas')->name('faq-humas.')->where(['faq' => '[0-9]{1,18}'])->controller(FaqHumasController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/tambah', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{faq}', 'show')->name('show');
            Route::get('/{faq}/edit', 'edit')->name('edit');
            Route::put('/{faq}', 'update')->name('update');
            Route::patch('/{faq}/status', 'status')->name('status');
        });
        Route::prefix('kinerja-humas')->name('kinerja-humas.')->where(['kinerja' => '[0-9]{1,18}'])->controller(KinerjaSemesterHumasController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/tambah', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{kinerja}', 'show')->name('show');
            Route::get('/{kinerja}/edit', 'edit')->name('edit');
            Route::put('/{kinerja}', 'update')->name('update');
            Route::get('/{kinerja}/cetak', 'cetak')->name('cetak');
            Route::post('/{kinerja}/tindakan/{aksi}', 'tindakan')->whereIn('aksi', ['perbarui-data', 'finalisasi', 'buka-revisi'])->name('tindakan');
        });

        Route::prefix('kontak-humas')->name('kontak-humas.')->controller(KontakHumasController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/tambah', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{kontak}', 'show')->whereNumber('kontak')->name('show');
            Route::get('/{kontak}/edit', 'edit')->whereNumber('kontak')->name('edit');
            Route::put('/{kontak}', 'update')->whereNumber('kontak')->name('update');
        });

        Route::prefix('publikasi-humas')->name('publikasi-humas.')->controller(PublikasiHumasController::class)->group(function () {
            Route::middleware('izin:publikasi_humas.kelola,publikasi_humas.kontribusi')->group(function () {
                Route::get('/tambah', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{publikasi}/edit', 'edit')->name('edit');
                Route::get('/pilihan-aset', 'pilihanAset')->name('pilihan-aset');
                Route::put('/{publikasi}', 'update')->name('update');
                Route::post('/{publikasi}/tindakan/{aksi}', 'ubahStatus')->whereIn('aksi', ['ajukan', 'tarik', 'buka-revisi', 'tayang'])->name('tindakan');
            });
            Route::post('/{publikasi}/pemeriksaan/{aksi}', 'ubahStatus')->whereIn('aksi', ['setujui', 'minta-revisi'])
                ->middleware('izin:publikasi_humas.periksa')->name('pemeriksaan');
            Route::middleware('izin:publikasi_humas.lihat,publikasi_humas.kelola,publikasi_humas.periksa,publikasi_humas.kontribusi')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{publikasi}', 'show')->name('show');
                Route::get('/{publikasi}/lampiran/{lampiran}', 'berkas')->name('berkas');
                Route::get('/{publikasi}/naskah', 'naskah')->name('naskah');
            });
        });

        Route::prefix('kemitraan-humas/mou/{mou}/pendukung')->whereNumber('mou')->name('kemitraan-humas.pendukung')->controller(PendukungKemitraanController::class)->group(function () {
            Route::get('/', 'show');
            Route::post('/', 'store')->name('.store');
            Route::delete('/{lampiran}', 'destroy')->whereNumber('lampiran')->name('.destroy');
        });
        Route::prefix('kemitraan-humas')->name('kemitraan-humas.')->controller(KemitraanHumasController::class)->group(function () {
            Route::middleware('izin:kemitraan_humas.kelola')->group(function () {
                Route::get('/tambah', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{mitra}/edit', 'edit')->name('edit');
                Route::put('/{mitra}', 'update')->name('update');
                Route::get('/{mitra}/mou/tambah', 'createMou')->name('mou.create');
                Route::post('/{mitra}/mou', 'storeMou')->name('mou.store');
                Route::get('/{mitra}/mou/{mou}/edit', 'editMou')->name('mou.edit');
                Route::put('/{mitra}/mou/{mou}', 'updateMou')->name('mou.update');
                Route::middleware('izin:agenda_humas.lihat,agenda_humas.kelola')->group(function () {
                    Route::post('/{mitra}/agenda', 'hubungkanAgenda')->name('agenda.store');
                    Route::delete('/{mitra}/agenda/{agenda}', 'lepasAgenda')->name('agenda.destroy');
                });
            });
            Route::middleware('izin:kemitraan_humas.lihat,kemitraan_humas.kelola')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/cetak', 'cetak')->name('cetak');
                Route::get('/export', 'export')->name('export');
                Route::get('/{mitra}', 'show')->name('show');
                Route::get('/{mitra}/mou/{mou}', 'showMou')->name('mou.show');
            });
        });

        Route::prefix('buku-tamu')->name('buku-tamu.')->controller(BukuTamuController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/tambah', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/export', 'export')->name('export');
            Route::get('/cetak', 'cetak')->name('cetak');
            Route::get('/{tamu}', 'show')->name('show');
            Route::get('/{tamu}/edit', 'edit')->name('edit');
            Route::put('/{tamu}', 'update')->name('update');
            Route::patch('/{tamu}/pulang', 'pulang')->name('pulang');
            Route::patch('/{tamu}/batalkan', 'batalkan')->name('batalkan');
            Route::post('/{tamu}/lampiran', 'tambahLampiran')->name('lampiran.store');
            Route::get('/{tamu}/lampiran/{lampiran}/unduh', 'unduh')->name('lampiran.unduh');
            Route::get('/{tamu}/lampiran/{lampiran}/pratinjau', 'pratinjau')->name('lampiran.pratinjau');
            Route::delete('/{tamu}/lampiran/{lampiran}', 'hapusLampiran')->name('lampiran.destroy');
        });

        Route::prefix('acara-buku-tamu')->name('acara-buku-tamu.')->controller(AcaraBukuTamuController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/tambah', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{acara}/edit', 'edit')->whereNumber('acara')->name('edit');
            Route::put('/{acara}', 'update')->whereNumber('acara')->name('update');
            Route::get('/{acara}', 'show')->whereNumber('acara')->name('show');
            Route::get('/{acara}/poster', 'poster')->whereNumber('acara')->name('poster');
            Route::get('/{acara}/pratinjau', 'pratinjau')->whereNumber('acara')->name('pratinjau');
            Route::get('/{acara}/banner', 'banner')->whereNumber('acara')->name('banner');
            Route::get('/{acara}/qr', 'qr')->whereNumber('acara')->name('qr');
            Route::get('/{acara}/export', 'export')->whereNumber('acara')->name('export');
            Route::get('/{acara}/cetak', 'cetak')->whereNumber('acara')->name('cetak');
            Route::get('/{acara}/statistik', 'statistik')->whereNumber('acara')->name('statistik');
            Route::patch('/{acara}/respon/{respon}/status', 'statusRespon')->whereNumber(['acara', 'respon'])->name('respon.status');
        });

        Route::middleware('izin:agenda_humas.kelola')->group(function () {
            Route::get('agenda-humas/tambah', [AgendaHumasController::class, 'create'])->name('agenda-humas.create');
            Route::post('agenda-humas', [AgendaHumasController::class, 'store'])->name('agenda-humas.store');
            Route::get('agenda-humas/{agendaHumas}/edit', [AgendaHumasController::class, 'edit'])->name('agenda-humas.edit');
            Route::put('agenda-humas/{agendaHumas}', [AgendaHumasController::class, 'update'])->name('agenda-humas.update');
            Route::patch('agenda-humas/{agendaHumas}/status', [AgendaHumasController::class, 'ubahStatus'])->name('agenda-humas.status');
            Route::put('agenda-humas/{agendaHumas}/notulen', [AgendaHumasController::class, 'simpanNotulen'])->name('agenda-humas.notulen');
            Route::post('agenda-humas/{agendaHumas}/peserta', [AgendaHumasController::class, 'tambahPeserta'])->name('agenda-humas.peserta.store');
            Route::put('agenda-humas/{agendaHumas}/presensi', [AgendaHumasController::class, 'simpanPresensi'])->name('agenda-humas.presensi');
            Route::get('agenda-humas/{agendaHumas}/undangan-orang-tua', [PresensiPertemuanHumasController::class, 'undangan'])->name('agenda-humas.undangan');
            Route::post('agenda-humas/{agendaHumas}/undangan-orang-tua', [PresensiPertemuanHumasController::class, 'simpanUndangan'])->name('agenda-humas.undangan.store');
            Route::patch('agenda-humas/{agendaHumas}/akses-presensi', [PresensiPertemuanHumasController::class, 'ubahAkses'])->name('agenda-humas.akses-presensi');
            Route::delete('agenda-humas/{agendaHumas}/peserta/{pesertaPertemuanHumas}', [AgendaHumasController::class, 'hapusPeserta'])->name('agenda-humas.peserta.destroy');
            Route::post('agenda-humas/{agendaHumas}/tindak-lanjut', [AgendaHumasController::class, 'tambahTindakLanjut'])->name('agenda-humas.tindak-lanjut.store');
            Route::put('agenda-humas/{agendaHumas}/tindak-lanjut/{tindakLanjutAgendaHumas}', [AgendaHumasController::class, 'perbaruiTindakLanjut'])->name('agenda-humas.tindak-lanjut.update');
            Route::middleware('izin:dokumen_humas.lihat,dokumen_humas.kelola')->group(function () {
                Route::post('agenda-humas/{agendaHumas}/dokumen', [AgendaHumasController::class, 'hubungkanDokumen'])->name('agenda-humas.dokumen.store');
                Route::delete('agenda-humas/{agendaHumas}/dokumen/{dokumenHumas}', [AgendaHumasController::class, 'lepasDokumen'])->name('agenda-humas.dokumen.destroy');
            });
        });
        Route::middleware('izin:agenda_humas.lihat,agenda_humas.kelola')->group(function () {
            Route::get('agenda-humas', [AgendaHumasController::class, 'index'])->name('agenda-humas.index');
            Route::get('agenda-humas/{agendaHumas}', [AgendaHumasController::class, 'show'])->name('agenda-humas.show');
            Route::get('agenda-humas/{agendaHumas}/cetak', [AgendaHumasController::class, 'cetak'])->name('agenda-humas.cetak');
            Route::get('agenda-humas/{agendaHumas}/pantau-presensi', [PresensiPertemuanHumasController::class, 'pantau'])->name('agenda-humas.pantau-presensi');
            Route::get('agenda-humas/{agendaHumas}/cetak-qr', [PresensiPertemuanHumasController::class, 'cetak'])->name('agenda-humas.cetak-qr');
            Route::get('agenda-humas/{agendaHumas}/bundel', [BundelPertemuanHumasController::class, 'show'])->name('agenda-humas.bundel');
            Route::get('agenda-humas/{agendaHumas}/paket', [PaketPertemuanHumasController::class, 'show'])->name('agenda-humas.paket');
            Route::post('agenda-humas/{agendaHumas}/bundel/cetak', [BundelPertemuanHumasController::class, 'cetak'])->middleware('throttle:30,1')->name('agenda-humas.bundel.cetak');
            Route::post('agenda-humas/{agendaHumas}/bundel/unduh', [BundelPertemuanHumasController::class, 'export'])->middleware(['izin:agenda_humas.bundel', 'throttle:6,1'])->name('agenda-humas.bundel.export');
        });

        Route::middleware('izin:dokumen_humas.kelola')->group(function () {
            Route::patch('dokumen-humas/klasifikasi-kolektif', [DokumenHumasController::class, 'klasifikasiKolektif'])->name('dokumen-humas.klasifikasi-kolektif');
            Route::patch('dokumen-humas/{dokumenHumas}/kaitan', [DokumenHumasController::class, 'kaitan'])->name('dokumen-humas.kaitan');
            Route::get('dokumen-humas/tambah', [DokumenHumasController::class, 'create'])->name('dokumen-humas.create');
            Route::post('dokumen-humas', [DokumenHumasController::class, 'store'])->name('dokumen-humas.store');
            Route::get('dokumen-humas/{dokumenHumas}/edit', [DokumenHumasController::class, 'edit'])->name('dokumen-humas.edit');
            Route::put('dokumen-humas/{dokumenHumas}', [DokumenHumasController::class, 'update'])->name('dokumen-humas.update');
            Route::patch('dokumen-humas/{dokumenHumas}/status', [DokumenHumasController::class, 'ubahStatus'])->name('dokumen-humas.status');
        });
        Route::middleware('izin:dokumen_humas.lihat,dokumen_humas.kelola')->group(function () {
            Route::get('dokumen-humas', [DokumenHumasController::class, 'index'])->name('dokumen-humas.index');
            Route::get('dokumen-humas/{dokumenHumas}', [DokumenHumasController::class, 'show'])->name('dokumen-humas.show');
            Route::get('dokumen-humas/{dokumenHumas}/unduh', [DokumenHumasController::class, 'unduh'])->name('dokumen-humas.unduh');
            Route::get('dokumen-humas/{dokumenHumas}/riwayat/{riwayatDokumenHumas}/unduh', [DokumenHumasController::class, 'unduhRiwayat'])
                ->name('dokumen-humas.riwayat.unduh');
        });

        Route::resource('barang', BarangController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:barang.kelola');
        Route::get('katalog-barang', [KatalogBarangController::class, 'index'])
            ->middleware('akun_pegawai')
            ->name('katalog-barang.index');
        Route::middleware('akun_pegawai')->group(function () {
            Route::get('pengajuan-barang-saya', [PengajuanBarangSayaController::class, 'index'])->name('pengajuan-barang-saya.index');
            Route::get('pengajuan-barang-saya/create/{barang}', [PengajuanBarangSayaController::class, 'create'])->name('pengajuan-barang-saya.create');
            Route::post('pengajuan-barang-saya', [PengajuanBarangSayaController::class, 'store'])->name('pengajuan-barang-saya.store');
            Route::get('pengajuan-barang-saya/{pengajuanBarang}', [PengajuanBarangSayaController::class, 'show'])->name('pengajuan-barang-saya.show');
            Route::patch('pengajuan-barang-saya/{pengajuanBarang}/batalkan', [PengajuanBarangSayaController::class, 'batalkan'])->name('pengajuan-barang-saya.batalkan');
        });
        Route::get('dashboard-sarana-prasarana', [DashboardSaranaPrasaranaController::class, 'index'])
            ->middleware('izin:barang.lihat,barang.kelola,barang.peminjaman_kelola')
            ->name('dashboard-sarana-prasarana.index');
        Route::get('laporan-inventaris-bulanan', [LaporanInventarisBulananController::class, 'index'])
            ->middleware('izin:barang.lihat,barang.kelola')
            ->name('laporan-inventaris-bulanan.index');
        Route::get('laporan-inventaris-bulanan/cetak', [LaporanInventarisBulananController::class, 'cetak'])
            ->middleware('izin:barang.lihat,barang.kelola')
            ->name('laporan-inventaris-bulanan.cetak');
        Route::middleware('izin:barang.kelola')->group(function () {
            Route::get('penerimaan-barang/import', [ImportPenerimaanBarangController::class, 'create'])->name('penerimaan-barang.import.create');
            Route::get('penerimaan-barang/import/template', [ImportPenerimaanBarangController::class, 'template'])->name('penerimaan-barang.import.template');
            Route::post('penerimaan-barang/import/pratinjau', [ImportPenerimaanBarangController::class, 'unggah'])->name('penerimaan-barang.import.unggah');
            Route::get('penerimaan-barang/import/pratinjau/{token}', [ImportPenerimaanBarangController::class, 'pratinjau'])->name('penerimaan-barang.import.pratinjau');
            Route::post('penerimaan-barang/import/konfirmasi', [ImportPenerimaanBarangController::class, 'konfirmasi'])->name('penerimaan-barang.import.konfirmasi');
            Route::patch('penerimaan-barang/{penerimaanBarang}/batalkan', [PenerimaanBarangController::class, 'batalkan'])->name('penerimaan-barang.batalkan');
        });
        Route::resource('penerimaan-barang', PenerimaanBarangController::class)
            ->only(['create', 'store'])
            ->middleware('izin:barang.kelola');
        Route::resource('penerimaan-barang', PenerimaanBarangController::class)
            ->only(['index', 'show'])
            ->middleware('izin:barang.lihat,barang.kelola');
        Route::resource('barang', BarangController::class)
            ->only(['index', 'show'])
            ->middleware('izin:barang.lihat,barang.kelola');
        Route::resource('kategori-barang', KategoriBarangController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:barang.kelola');
        Route::resource('kategori-barang', KategoriBarangController::class)
            ->only(['index', 'show'])
            ->middleware('izin:barang.lihat,barang.kelola');
        Route::resource('satuan-barang', SatuanBarangController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:barang.kelola');
        Route::resource('satuan-barang', SatuanBarangController::class)
            ->only(['index', 'show'])
            ->middleware('izin:barang.lihat,barang.kelola');
        Route::resource('lokasi-barang', LokasiBarangController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:barang.kelola');
        Route::resource('lokasi-barang', LokasiBarangController::class)
            ->only(['index', 'show'])
            ->middleware('izin:barang.lihat,barang.kelola');
        Route::get('pengaturan-inventaris', [PengaturanInventarisController::class, 'index'])
            ->middleware('izin:barang.kelola')
            ->name('pengaturan-inventaris.index');
        Route::put('pengaturan-inventaris', [PengaturanInventarisController::class, 'update'])
            ->middleware('izin:barang.kelola')
            ->name('pengaturan-inventaris.update');
        Route::resource('sumber-perolehan-barang', SumberPerolehanBarangController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:barang.kelola');
        Route::resource('sumber-perolehan-barang', SumberPerolehanBarangController::class)
            ->only(['index', 'show'])
            ->middleware('izin:barang.lihat,barang.kelola');
        Route::resource('unit-barang', UnitBarangController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:barang.kelola');
        Route::resource('unit-barang', UnitBarangController::class)
            ->only(['index', 'show'])
            ->middleware('izin:barang.lihat,barang.kelola');
        Route::get('label-barcode-inventaris', [LabelBarcodeInventarisController::class, 'index'])
            ->middleware('izin:barang.lihat,barang.kelola')
            ->name('label-barcode-inventaris.index');
        Route::get('stok-barang', [SaldoStokBarangController::class, 'index'])
            ->middleware('izin:barang.lihat,barang.kelola')
            ->name('saldo-stok-barang.index');
        Route::resource('mutasi-stok-barang', MutasiStokBarangController::class)
            ->only(['create', 'store'])
            ->middleware('izin:barang.kelola');
        Route::resource('mutasi-stok-barang', MutasiStokBarangController::class)
            ->only(['index', 'show'])
            ->middleware('izin:barang.lihat,barang.kelola');
        Route::middleware('izin:barang.peminjaman_kelola')->group(function () {
            Route::get('pengajuan-barang', [PengajuanBarangController::class, 'index'])->name('pengajuan-barang.index');
            Route::get('pengajuan-barang/{pengajuanBarang}', [PengajuanBarangController::class, 'show'])->name('pengajuan-barang.show');
            Route::patch('pengajuan-barang/{pengajuanBarang}/penuhi', [PengajuanBarangController::class, 'penuhi'])->name('pengajuan-barang.penuhi');
            Route::patch('pengajuan-barang/{pengajuanBarang}/tolak', [PengajuanBarangController::class, 'tolak'])->name('pengajuan-barang.tolak');
            Route::get('pengembalian-barang', [PengembalianBarangController::class, 'index'])->name('pengembalian-barang.index');
            Route::get('pengembalian-barang/identifikasi', [PengembalianBarangController::class, 'identifikasi'])->name('pengembalian-barang.identifikasi');
            Route::get('peminjaman-barang/create', [PeminjamanBarangController::class, 'create'])->name('peminjaman-barang.create');
            Route::post('peminjaman-barang', [PeminjamanBarangController::class, 'store'])->name('peminjaman-barang.store');
            Route::get('peminjaman-barang/identifikasi-peminjam', [PeminjamanBarangController::class, 'identifikasiPeminjam'])->name('peminjaman-barang.identifikasi-peminjam');
            Route::get('peminjaman-barang/identifikasi-barang', [PeminjamanBarangController::class, 'identifikasiBarang'])->name('peminjaman-barang.identifikasi-barang');
            Route::get('peminjaman-barang/{peminjamanBarang}/pengembalian/create', [PengembalianBarangController::class, 'create'])->name('pengembalian-barang.create');
            Route::post('peminjaman-barang/{peminjamanBarang}/pengembalian', [PengembalianBarangController::class, 'store'])->name('pengembalian-barang.store');
        });
        Route::resource('peminjaman-barang', PeminjamanBarangController::class)
            ->only(['index', 'show'])
            ->middleware('izin:barang.lihat,barang.peminjaman_kelola');
        Route::get('rekap-peminjaman-barang', [RekapPeminjamanBarangController::class, 'index'])
            ->middleware('izin:barang.lihat,barang.peminjaman_kelola')
            ->name('rekap-peminjaman-barang.index');
        Route::get('rekap-peminjaman-barang/cetak', [RekapPeminjamanBarangController::class, 'cetak'])
            ->middleware('izin:barang.lihat,barang.peminjaman_kelola')
            ->name('rekap-peminjaman-barang.cetak');

        Route::resource('skema-bobot-nilai', SkemaBobotNilaiController::class)
            ->middleware('izin:nilai.skema_kelola');
        Route::post('komponen-nilai/kolektif', [KomponenNilaiController::class, 'storeKolektif'])
            ->middleware('izin:nilai.komponen_kelola')
            ->name('komponen-nilai.store-kolektif');
        Route::resource('komponen-nilai', KomponenNilaiController::class)
            ->middleware('izin:nilai.komponen_kelola');
        Route::middleware('izin:nilai.input')->group(function () {
            Route::get('input-nilai', [InputNilaiController::class, 'index'])->name('input-nilai.index');
            Route::post('input-nilai', [InputNilaiController::class, 'store'])->name('input-nilai.store');
            Route::get('input-nilai/kolektif', [InputNilaiKolektifController::class, 'index'])->name('input-nilai.kolektif');
            Route::patch('input-nilai/kolektif/urutan', [InputNilaiKolektifController::class, 'urutan'])->name('input-nilai.kolektif.urutan');
            Route::get('input-nilai/kolektif/export-excel', [InputNilaiKolektifController::class, 'export'])->name('input-nilai.kolektif.export');
            Route::get('input-nilai/kolektif/impor-excel', [ImportNilaiExcelController::class, 'create'])->name('input-nilai.impor.create');
            Route::post('input-nilai/kolektif/impor-excel', [ImportNilaiExcelController::class, 'unggah'])
                ->middleware('throttle:12,1')->name('input-nilai.impor.unggah');
            Route::get('input-nilai/kolektif/impor-excel/{token}', [ImportNilaiExcelController::class, 'pratinjau'])
                ->where('token', '[a-zA-Z0-9]{40}')->name('input-nilai.impor.pratinjau');
            Route::post('input-nilai/kolektif/impor-excel/{token}', [ImportNilaiExcelController::class, 'konfirmasi'])
                ->where('token', '[a-zA-Z0-9]{40}')->name('input-nilai.impor.konfirmasi');
            Route::post('input-nilai/kolektif', [InputNilaiKolektifController::class, 'store'])->name('input-nilai.kolektif.store');
            Route::patch('input-nilai/{komponenNilai}/sts-manual', [InputNilaiController::class, 'stsManual'])
                ->where('komponenNilai', '[0-9]{1,18}')->name('input-nilai.sts-manual');
            Route::get('input-nilai/{komponenNilai}/remedial-sts', [RemedialStsController::class, 'index'])
                ->where('komponenNilai', '[0-9]{1,18}')->name('input-nilai.remedial-sts.index');
            Route::post('input-nilai/{komponenNilai}/remedial-sts/kolektif', [RemedialStsController::class, 'storeKolektif'])
                ->where('komponenNilai', '[0-9]{1,18}')->name('input-nilai.remedial-sts.kolektif');
            Route::post('input-nilai/{komponenNilai}/remedial-sts/{anggotaId}', [RemedialStsController::class, 'store'])
                ->where(['komponenNilai' => '[0-9]{1,18}', 'anggotaId' => '[0-9]{1,18}'])->name('input-nilai.remedial-sts.store');
            Route::get('input-nilai/{komponenNilai}/remedial-asesmen-kelas', [RemedialAsesmenKelasController::class, 'index'])
                ->where('komponenNilai', '[0-9]{1,18}')->name('input-nilai.remedial-asesmen-kelas.index');
            Route::post('input-nilai/{komponenNilai}/remedial-asesmen-kelas', [RemedialAsesmenKelasController::class, 'store'])
                ->where('komponenNilai', '[0-9]{1,18}')->name('input-nilai.remedial-asesmen-kelas.store');
            Route::post('input-nilai/{komponenNilai}/remedial-asesmen-kelas/{anggotaId}/batalkan', [RemedialAsesmenKelasController::class, 'batalkan'])
                ->where(['komponenNilai' => '[0-9]{1,18}', 'anggotaId' => '[0-9]{1,18}'])->name('input-nilai.remedial-asesmen-kelas.batalkan');
            Route::patch('publikasi-nilai/{guruMataPelajaran}/{semester}/publikasikan', [PublikasiNilaiController::class, 'publikasikan'])
                ->name('publikasi-nilai.publikasikan');
            Route::patch('publikasi-nilai/{guruMataPelajaran}/{semester}/jadikan-draf', [PublikasiNilaiController::class, 'jadikanDraf'])
                ->name('publikasi-nilai.jadikan-draf');
        });
        Route::get('rekap-nilai-rapor', [RekapNilaiRaporController::class, 'index'])
            ->middleware('izin:nilai.rekap')
            ->name('rekap-nilai-rapor.index');
        Route::middleware('izin:nilai.rekap')->group(function () {
            Route::get('leger-sts/cetak', [LegerStsController::class, 'cetak'])->name('leger-sts.cetak');
            Route::get('leger-sts/penghargaan', [LegerStsController::class, 'penghargaan'])->name('leger-sts.penghargaan');
            Route::get('leger-sts', [LegerStsController::class, 'index'])->name('leger-sts.index');
            Route::get('rapor-sts', [RaporStsController::class, 'index'])->name('rapor-sts.index');
            Route::get('rapor-sts/{kegiatan}/{kelas}/publikasi', [PublikasiRaporStsController::class, 'index'])->whereNumber(['kegiatan', 'kelas'])->name('rapor-sts.publikasi.index');
            Route::post('rapor-sts/{kegiatan}/{kelas}/publikasi', [PublikasiRaporStsController::class, 'store'])->whereNumber(['kegiatan', 'kelas'])->middleware('throttle:15,1')->name('rapor-sts.publikasi.store');
            Route::delete('rapor-sts/{kegiatan}/{kelas}/publikasi', [PublikasiRaporStsController::class, 'destroy'])->whereNumber(['kegiatan', 'kelas'])->middleware('throttle:15,1')->name('rapor-sts.publikasi.destroy');
            Route::put('rapor-sts/{kegiatan}/{kelas}/mapel', [RaporStsController::class, 'mapel'])->name('rapor-sts.mapel');
            Route::put('rapor-sts/{kegiatan}/{kelas}/pengaturan', [RaporStsController::class, 'pengaturan'])->name('rapor-sts.pengaturan');
            Route::put('rapor-sts/{kegiatan}/{kelas}/kehadiran', [RaporStsController::class, 'kehadiran'])->name('rapor-sts.kehadiran');
            Route::put('rapor-sts/{kegiatan}/{kelas}/pengecualian', [RaporStsController::class, 'pengecualian'])->name('rapor-sts.pengecualian');
            Route::get('rapor-sts/{kegiatan}/{kelas}/cetak', [RaporStsController::class, 'cetak'])->name('rapor-sts.cetak');
        });
        Route::middleware('izin:poin_siswa.verifikasi_bk,poin_siswa.sahkan_wakil')->group(function () {
            Route::get('lampiran-perilaku-sts', [LampiranPerilakuStsController::class, 'index'])->name('lampiran-perilaku-sts.index');
            Route::put('lampiran-perilaku-sts/{kegiatan}/{kelas}', [LampiranPerilakuStsController::class, 'simpan'])->name('lampiran-perilaku-sts.simpan');
            Route::put('lampiran-perilaku-sts/{kegiatan}/{kelas}/kolektif', [LampiranPerilakuStsController::class, 'kolektif'])->name('lampiran-perilaku-sts.kolektif');
            Route::put('lampiran-perilaku-sts/{kegiatan}/{kelas}/isi', [LampiranPerilakuStsController::class, 'isi'])->name('lampiran-perilaku-sts.isi');
        });
        Route::resource('pengaturan-absensi', PengaturanAbsensiController::class)
            ->middleware('izin:absensi.pengaturan_kelola');
        Route::middleware('izin:absensi.pengaturan_kelola')->group(function () {
            Route::get('pengecualian-presensi', [PengecualianPresensiController::class, 'index'])->name('pengecualian-presensi.index');
            Route::post('pengecualian-presensi/pratinjau', [PengecualianPresensiController::class, 'pratinjau'])->name('pengecualian-presensi.pratinjau');
            Route::post('pengecualian-presensi', [PengecualianPresensiController::class, 'store'])->name('pengecualian-presensi.store');
            Route::post('pengecualian-presensi/{pengecualian}/batalkan', [PengecualianPresensiController::class, 'batalkan'])->name('pengecualian-presensi.batalkan');
        });
        Route::resource('pengaturan-absensi-pegawai', PengaturanAbsensiPegawaiController::class)
            ->middleware('izin:absensi.pengaturan_kelola');
        Route::resource('kegiatan-ibadah', KegiatanIbadahController::class)
            ->parameters(['kegiatan-ibadah' => 'kegiatanIbadah'])
            ->middleware('izin:ibadah.pengaturan_kelola');
        Route::resource('jadwal-kegiatan-ibadah', JadwalKegiatanIbadahController::class)
            ->parameters(['jadwal-kegiatan-ibadah' => 'jadwalKegiatanIbadah'])
            ->except(['show'])
            ->middleware('izin:ibadah.pengaturan_kelola');
        Route::middleware('izin:ibadah.pengaturan_kelola')->group(function () {
            Route::get('pengaturan-berhalangan-ibadah', [PengaturanBerhalanganIbadahController::class, 'index'])
                ->name('pengaturan-berhalangan-ibadah.index');
            Route::put('pengaturan-berhalangan-ibadah', [PengaturanBerhalanganIbadahController::class, 'update'])
                ->name('pengaturan-berhalangan-ibadah.update');
            Route::post('pengaturan-berhalangan-ibadah/pendamping', [PengaturanBerhalanganIbadahController::class, 'storePendamping'])
                ->name('pengaturan-berhalangan-ibadah.pendamping.store');
            Route::delete('pengaturan-berhalangan-ibadah/pendamping/{penugasanPendampingIbadahSiswi}', [PengaturanBerhalanganIbadahController::class, 'destroyPendamping'])
                ->name('pengaturan-berhalangan-ibadah.pendamping.destroy');
        });
        Route::middleware('izin:ibadah.scan')->group(function () {
            Route::get('scan-kegiatan-ibadah', [ScanKegiatanIbadahController::class, 'index'])->name('scan-kegiatan-ibadah.index');
            Route::post('scan-kegiatan-ibadah', [ScanKegiatanIbadahController::class, 'store'])->name('scan-kegiatan-ibadah.store');
        });
        Route::get('scan-berhalangan-ibadah', [ScanBerhalanganIbadahController::class, 'index'])
            ->name('scan-berhalangan-ibadah.index');
        Route::post('scan-berhalangan-ibadah', [ScanBerhalanganIbadahController::class, 'store'])
            ->name('scan-berhalangan-ibadah.store');
        Route::get('konfirmasi-berhalangan-ibadah', [KonfirmasiBerhalanganIbadahController::class, 'index'])
            ->name('konfirmasi-berhalangan-ibadah.index');
        Route::get('konfirmasi-berhalangan-ibadah/{periodeBerhalanganIbadah}', [KonfirmasiBerhalanganIbadahController::class, 'show'])
            ->name('konfirmasi-berhalangan-ibadah.show');
        Route::put('konfirmasi-berhalangan-ibadah/{periodeBerhalanganIbadah}', [KonfirmasiBerhalanganIbadahController::class, 'update'])
            ->name('konfirmasi-berhalangan-ibadah.update');
        Route::get('rekap-berhalangan-ibadah', [RekapBerhalanganIbadahController::class, 'index'])
            ->name('rekap-berhalangan-ibadah.index');
        Route::get('rekap-berhalangan-ibadah/cetak', [RekapBerhalanganIbadahController::class, 'cetak'])
            ->name('rekap-berhalangan-ibadah.cetak');
        Route::get('rekap-kegiatan-ibadah', [RekapKegiatanIbadahController::class, 'index'])
            ->middleware('izin:ibadah.rekap')
            ->name('rekap-kegiatan-ibadah.index');
        Route::get('rekap-kegiatan-ibadah/mingguan', EvaluasiIbadahMingguanController::class)
            ->middleware('izin:ibadah.rekap')->name('rekap-kegiatan-ibadah.mingguan');
        Route::get('rekap-kegiatan-ibadah/mingguan/cetak', EvaluasiIbadahMingguanController::class)
            ->middleware('izin:ibadah.rekap')->name('rekap-kegiatan-ibadah.mingguan.cetak');
        Route::get('rekap-kegiatan-ibadah-bulanan', [RingkasanKegiatanIbadahBulananController::class, 'index'])
            ->middleware('izin:ibadah.rekap')
            ->name('rekap-kegiatan-ibadah.bulanan');
        Route::middleware('izin:ibadah.koreksi')->group(function () {
            Route::get('rekap-kegiatan-ibadah/{anggotaKelas}/koreksi', [KoreksiKegiatanIbadahController::class, 'edit'])
                ->name('rekap-kegiatan-ibadah.koreksi.edit');
            Route::put('rekap-kegiatan-ibadah/{anggotaKelas}/koreksi', [KoreksiKegiatanIbadahController::class, 'update'])
                ->name('rekap-kegiatan-ibadah.koreksi.update');
        });
        Route::resource('jadwal-piket-guru', JadwalPiketGuruController::class)
            ->parameters(['jadwal-piket-guru' => 'jadwalPiketGuru'])
            ->except(['show'])
            ->middleware('izin:piket_guru.kelola');
        Route::get('jadwal-piket-saya', [JadwalPiketSayaController::class, 'index'])
            ->middleware('izin:piket_guru.lihat_pribadi')
            ->name('jadwal-piket-saya.index');
        Route::get('piket-kehadiran-siswa', [PiketKehadiranSiswaController::class, 'index'])
            ->middleware('izin:piket_guru.catat_kehadiran')
            ->name('piket-kehadiran-siswa.index');
        Route::put('piket-kehadiran-siswa/{anggotaKelas}', [PiketKehadiranSiswaController::class, 'update'])
            ->middleware('izin:piket_guru.catat_kehadiran')
            ->name('piket-kehadiran-siswa.update');
        Route::get('rekap-absensi-harian', [RekapAbsensiHarianController::class, 'index'])
            ->middleware('izin:absensi.lihat,absensi.koreksi,absensi.koreksi_hari_ini,absensi.laporan')
            ->name('rekap-absensi-harian.index');
        Route::get('rekap-absensi-harian/{anggotaKelas}/rincian', [RekapAbsensiHarianController::class, 'rincian'])
            ->middleware('izin:absensi.lihat,absensi.koreksi,absensi.koreksi_hari_ini,absensi.laporan')
            ->name('rekap-absensi-harian.rincian');
        Route::post('rekap-absensi-harian/proses-poin-keterlambatan', [RekapAbsensiHarianController::class, 'prosesPoinKeterlambatan'])
            ->middleware('izin:poin_siswa.pengaturan,poin_siswa.verifikasi_bk')
            ->name('rekap-absensi-harian.proses-poin-keterlambatan');
        Route::middleware('izin:absensi.koreksi,absensi.koreksi_hari_ini')->group(function () {
            Route::get('rekap-absensi-harian/{anggotaKelas}/koreksi', [RekapAbsensiHarianController::class, 'editKoreksi'])->name('rekap-absensi-harian.koreksi.edit');
            Route::put('rekap-absensi-harian/{anggotaKelas}/koreksi', [RekapAbsensiHarianController::class, 'updateKoreksi'])->name('rekap-absensi-harian.koreksi.update');
        });
        Route::get('rekap-absensi-pegawai-harian', [RekapAbsensiPegawaiHarianController::class, 'index'])
            ->middleware('izin:absensi.lihat,absensi.koreksi,absensi.laporan,absensi_pegawai.pribadi')
            ->name('rekap-absensi-pegawai-harian.index');
        Route::get('absensi-pegawai-saya/rekap', [RekapAbsensiPegawaiHarianController::class, 'pribadi'])
            ->middleware('izin:absensi_pegawai.pribadi')
            ->name('absensi-pegawai-saya.rekap');
        Route::middleware('izin:absensi.koreksi')->group(function () {
            Route::get('rekap-absensi-pegawai-harian/{pegawai}/koreksi', [RekapAbsensiPegawaiHarianController::class, 'editKoreksi'])->name('rekap-absensi-pegawai-harian.koreksi.edit');
            Route::put('rekap-absensi-pegawai-harian/{pegawai}/koreksi', [RekapAbsensiPegawaiHarianController::class, 'updateKoreksi'])->name('rekap-absensi-pegawai-harian.koreksi.update');
        });
        Route::get('laporan-absensi', [LaporanAbsensiController::class, 'index'])
            ->middleware('izin:absensi.laporan')
            ->name('laporan-absensi.index');
        Route::get('notifikasi-absensi-siswa', [NotifikasiAbsensiSiswaController::class, 'index'])
            ->middleware('izin:absensi.laporan')
            ->name('notifikasi-absensi-siswa.index');
        Route::get('laporan-absensi/export', [LaporanAbsensiController::class, 'exportExcel'])
            ->middleware('izin:laporan.export')
            ->name('laporan-absensi.export');
        Route::get('laporan-absensi/rekap-sia.pdf', [LaporanAbsensiController::class, 'cetakRekapSia'])
            ->middleware(['izin:absensi.laporan', 'izin:laporan.export'])
            ->name('laporan-absensi.cetak-rekap-sia');
        Route::get('laporan-absensi/{anggotaKelas}/rincian', [LaporanAbsensiController::class, 'show'])
            ->middleware('izin:absensi.laporan')
            ->name('laporan-absensi.show');
        Route::get('laporan-absensi-pegawai-bulanan', [LaporanAbsensiPegawaiBulananController::class, 'index'])
            ->middleware('izin:absensi.laporan,absensi_pegawai.pribadi')
            ->name('laporan-absensi-pegawai-bulanan.index');
        Route::get('absensi-pegawai-saya/laporan', [LaporanAbsensiPegawaiBulananController::class, 'pribadi'])
            ->middleware('izin:absensi_pegawai.pribadi')
            ->name('absensi-pegawai-saya.laporan');
        Route::get('absensi-pegawai-saya/laporan/cetak', [LaporanAbsensiPegawaiBulananController::class, 'cetakPribadi'])
            ->middleware('izin:absensi_pegawai.pribadi')
            ->name('absensi-pegawai-saya.cetak');
        Route::middleware('izin:laporan.export,absensi_pegawai.pribadi')->group(function () {
            Route::get('laporan-absensi-pegawai-bulanan/cetak', [LaporanAbsensiPegawaiBulananController::class, 'cetak'])->name('laporan-absensi-pegawai-bulanan.cetak');
            Route::get('laporan-absensi-pegawai-bulanan/{pegawai}/cetak', [LaporanAbsensiPegawaiBulananController::class, 'cetakPegawai'])->name('laporan-absensi-pegawai-bulanan.cetak-pegawai');
        });

        Route::middleware('izin:kenaikan_kelas.kelola')->group(function () {
            Route::get('kenaikan-kelas', [KenaikanKelasController::class, 'index'])->name('kenaikan-kelas.index');
            Route::post('kenaikan-kelas', [KenaikanKelasController::class, 'store'])->name('kenaikan-kelas.store');
        });

        Route::resource('kategori-pembinaan-siswa', KategoriPembinaanSiswaController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:bk.kelola');
        Route::resource('kategori-pembinaan-siswa', KategoriPembinaanSiswaController::class)
            ->only(['index', 'show'])
            ->middleware('izin:bk.lihat,bk.kelola');

        Route::resource('laporan-pembinaan-siswa', LaporanPembinaanSiswaController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:bk.kelola,poin_siswa.lapor');
        Route::resource('laporan-pembinaan-siswa', LaporanPembinaanSiswaController::class)
            ->only(['index', 'show'])
            ->middleware('izin:bk.lihat,bk.kelola,poin_siswa.lapor,poin_siswa.lihat,poin_siswa.sahkan_wakil');
        Route::get('laporan-saya', [LaporanPembinaanSiswaController::class, 'index'])
            ->middleware('izin:poin_siswa.lapor')
            ->name('laporan-saya.index');
        Route::get('laporan-saya/{laporanPembinaanSiswa}', [LaporanPembinaanSiswaController::class, 'show'])
            ->middleware('izin:poin_siswa.lapor')
            ->name('laporan-saya.show');
        Route::get('laporan-siswa-kelas', [LaporanPembinaanSiswaController::class, 'index'])
            ->middleware('izin:poin_siswa.lihat')
            ->name('laporan-siswa-kelas.index');
        Route::get('laporan-siswa-kelas/{laporanPembinaanSiswa}', [LaporanPembinaanSiswaController::class, 'show'])
            ->middleware('izin:poin_siswa.lihat')
            ->name('laporan-siswa-kelas.show');
        Route::get('pembinaan-siswa-wali', [LaporanPembinaanSiswaController::class, 'index'])
            ->middleware('izin:guru_wali.lihat,poin_siswa.lihat')
            ->name('pembinaan-siswa-wali.index');
        Route::get('pembinaan-siswa-wali/{laporanPembinaanSiswa}', [LaporanPembinaanSiswaController::class, 'show'])
            ->middleware('izin:guru_wali.lihat,poin_siswa.lihat')
            ->name('pembinaan-siswa-wali.show');
        Route::get('pusat-verifikasi-pelanggaran', [PusatVerifikasiPelanggaranController::class, 'index'])
            ->middleware('izin:poin_siswa.lihat,poin_siswa.verifikasi_bk,poin_siswa.sahkan_wakil')
            ->name('pusat-verifikasi-pelanggaran.index');

        Route::post('laporan-pembinaan-siswa/{laporanPembinaanSiswa}/bukti', [BuktiLaporanPembinaanController::class, 'store'])
            ->middleware('izin:bk.kelola,poin_siswa.lapor,poin_siswa.verifikasi_bk')
            ->name('bukti-laporan-pembinaan.store');
        Route::get('bukti-laporan-pembinaan/{buktiLaporanPembinaanSiswa}/unduh', [BuktiLaporanPembinaanController::class, 'download'])
            ->middleware('izin:bk.lihat,bk.kelola,poin_siswa.lapor,poin_siswa.lihat,poin_siswa.verifikasi_bk')
            ->name('bukti-laporan-pembinaan.download');
        Route::delete('bukti-laporan-pembinaan/{buktiLaporanPembinaanSiswa}', [BuktiLaporanPembinaanController::class, 'destroy'])
            ->middleware('izin:bk.kelola,poin_siswa.lapor,poin_siswa.verifikasi_bk')
            ->name('bukti-laporan-pembinaan.destroy');
        Route::post('laporan-pembinaan-siswa/{laporanPembinaanSiswa}/saksi', [SaksiLaporanPembinaanController::class, 'store'])
            ->middleware('izin:bk.kelola,poin_siswa.lapor,poin_siswa.verifikasi_bk')
            ->name('saksi-laporan-pembinaan.store');
        Route::delete('saksi-laporan-pembinaan/{saksiLaporanPembinaanSiswa}', [SaksiLaporanPembinaanController::class, 'destroy'])
            ->middleware('izin:bk.kelola,poin_siswa.lapor,poin_siswa.verifikasi_bk')
            ->name('saksi-laporan-pembinaan.destroy');
        Route::post('laporan-pembinaan-siswa/{laporanPembinaanSiswa}/klarifikasi', [KlarifikasiSiswaPembinaanController::class, 'store'])
            ->middleware('izin:poin_siswa.verifikasi_bk')
            ->name('klarifikasi-siswa-pembinaan.store');

        Route::post('laporan-pembinaan-siswa/{laporanPembinaanSiswa}/verifikasi-bk', [VerifikasiPelanggaranSiswaController::class, 'verifikasiBk'])
            ->middleware('izin:poin_siswa.verifikasi_bk')
            ->name('verifikasi-pelanggaran.bk');
        Route::post('laporan-pembinaan-siswa/{laporanPembinaanSiswa}/koreksi-poin-presensi', [KoreksiPoinPresensiController::class, 'store'])
            ->middleware('izin:poin_siswa.verifikasi_bk,poin_siswa.sahkan_wakil')
            ->name('poin-presensi.koreksi');
        Route::post('laporan-pembinaan-siswa/{laporanPembinaanSiswa}/pengesahan-wakil', [VerifikasiPelanggaranSiswaController::class, 'pengesahanWakil'])
            ->middleware('izin:poin_siswa.sahkan_wakil')
            ->name('verifikasi-pelanggaran.wakil');
        Route::get('pengaturan-poin-keterlambatan', [PengaturanPoinKeterlambatanController::class, 'index'])
            ->middleware('izin:poin_siswa.pengaturan')
            ->name('pengaturan-poin-keterlambatan.index');
        Route::get('pengaturan-poin-keterlambatan/{tahunPelajaran}/edit', [PengaturanPoinKeterlambatanController::class, 'edit'])
            ->middleware('izin:poin_siswa.pengaturan')
            ->name('pengaturan-poin-keterlambatan.edit');
        Route::put('pengaturan-poin-keterlambatan/{tahunPelajaran}', [PengaturanPoinKeterlambatanController::class, 'update'])
            ->middleware('izin:poin_siswa.pengaturan')
            ->name('pengaturan-poin-keterlambatan.update');

        Route::get('pengaturan-peringatan-dini-poin', [PengaturanPeringatanDiniPoinController::class, 'index'])
            ->middleware('izin:poin_siswa.pengaturan')
            ->name('pengaturan-peringatan-dini-poin.index');
        Route::get('pengaturan-peringatan-dini-poin/{tahunPelajaran}/edit', [PengaturanPeringatanDiniPoinController::class, 'edit'])
            ->middleware('izin:poin_siswa.pengaturan')
            ->name('pengaturan-peringatan-dini-poin.edit');
        Route::put('pengaturan-peringatan-dini-poin/{tahunPelajaran}', [PengaturanPeringatanDiniPoinController::class, 'update'])
            ->middleware('izin:poin_siswa.pengaturan')
            ->name('pengaturan-peringatan-dini-poin.update');

        Route::get('peringatan-dini-siswa', [PeringatanDiniSiswaController::class, 'index'])
            ->middleware('izin:poin_siswa.lihat')
            ->name('peringatan-dini-siswa.index');
        Route::post('peringatan-dini-siswa/proses', [PeringatanDiniSiswaController::class, 'proses'])
            ->middleware('izin:poin_siswa.pengaturan')
            ->name('peringatan-dini-siswa.proses');

        Route::get('tindak-lanjut-siswa', [PendampinganSiswaController::class, 'index'])
            ->middleware('izin:poin_siswa.lihat')
            ->name('pendampingan-siswa.index');
        Route::get('tindak-lanjut-siswa-wali', [PendampinganSiswaController::class, 'index'])
            ->middleware('izin:guru_wali.lihat,poin_siswa.lihat')
            ->name('pendampingan-siswa-wali.index');
        Route::get('tindak-lanjut-siswa-wali/{pendampinganSiswa}/edit', [PendampinganSiswaController::class, 'edit'])
            ->middleware('izin:guru_wali.lihat,poin_siswa.lihat,poin_siswa.pendampingan_kelola')
            ->name('pendampingan-siswa-wali.edit');
        Route::put('tindak-lanjut-siswa-wali/{pendampinganSiswa}', [PendampinganSiswaController::class, 'update'])
            ->middleware('izin:guru_wali.lihat,poin_siswa.lihat,poin_siswa.pendampingan_kelola')
            ->name('pendampingan-siswa-wali.update');
        Route::middleware('izin:poin_siswa.pendampingan_kelola')->group(function () {
            Route::get('tindak-lanjut-siswa/tambah', [PendampinganSiswaController::class, 'create'])
                ->name('pendampingan-siswa.create');
            Route::post('tindak-lanjut-siswa', [PendampinganSiswaController::class, 'store'])
                ->name('pendampingan-siswa.store');
            Route::get('tindak-lanjut-siswa/{pendampinganSiswa}/edit', [PendampinganSiswaController::class, 'edit'])
                ->name('pendampingan-siswa.edit');
            Route::put('tindak-lanjut-siswa/{pendampinganSiswa}', [PendampinganSiswaController::class, 'update'])
                ->name('pendampingan-siswa.update');
        });

        Route::get('rekap-poin-siswa', [RekapPoinSiswaController::class, 'index'])
            ->middleware('izin:poin_siswa.lihat')
            ->name('rekap-poin-siswa.index');
        Route::get('rekap-poin-siswa-wali', [RekapPoinSiswaController::class, 'index'])
            ->middleware('izin:guru_wali.lihat,poin_siswa.lihat')
            ->name('rekap-poin-siswa-wali.index');
        Route::get('rekap-poin-siswa-wali/{siswa}', [RekapPoinSiswaController::class, 'show'])
            ->middleware('izin:guru_wali.lihat,poin_siswa.lihat')
            ->name('rekap-poin-siswa-wali.show');
        Route::get('rekap-poin-siswa/cetak-kelas', [DokumenPoinSiswaController::class, 'kelas'])
            ->middleware('izin:poin_siswa.lihat')
            ->name('dokumen-poin-siswa.kelas');
        Route::get('rekap-poin-siswa/cetak-kelas.pdf', [DokumenPoinSiswaController::class, 'cetakKelas'])
            ->middleware('izin:poin_siswa.lihat')
            ->name('dokumen-poin-siswa.cetak-kelas');
        Route::get('rekap-poin-siswa/{siswa}', [RekapPoinSiswaController::class, 'show'])
            ->middleware('izin:poin_siswa.lihat')
            ->name('rekap-poin-siswa.show');
        Route::get('rekap-poin-siswa/{siswa}/laporan', [DokumenPoinSiswaController::class, 'laporan'])
            ->middleware('izin:poin_siswa.lihat')
            ->name('dokumen-poin-siswa.laporan');
        Route::get('rekap-poin-siswa/{siswa}/laporan.pdf', [DokumenPoinSiswaController::class, 'cetakSiswa'])
            ->middleware('izin:poin_siswa.lihat')
            ->name('dokumen-poin-siswa.cetak-siswa');
        Route::get('rekap-poin-siswa/{siswa}/surat', [DokumenPoinSiswaController::class, 'surat'])
            ->middleware('izin:poin_siswa.lihat')
            ->name('dokumen-poin-siswa.surat');
        Route::get('rekap-poin-siswa/{siswa}/surat/cetak', [DokumenPoinSiswaController::class, 'cetakSurat'])
            ->middleware('izin:poin_siswa.lihat')
            ->name('dokumen-poin-siswa.cetak-surat');
        Route::middleware('izin:poin_siswa.reward_kelola')->group(function () {
            Route::get('pengurangan-poin-siswa', [PenguranganPoinSiswaController::class, 'index'])->name('pengurangan-poin-siswa.index');
            Route::post('pengurangan-poin-siswa', [PenguranganPoinSiswaController::class, 'store'])->name('pengurangan-poin-siswa.store');
        });
        Route::get('sanksi-poin-siswa', [SanksiPoinSiswaController::class, 'index'])
            ->middleware('akun_pegawai')
            ->name('sanksi-poin-siswa.index');
        Route::get('sanksi-poin-siswa/{sanksiPoinSiswa}', [SanksiPoinSiswaController::class, 'show'])
            ->middleware('akun_pegawai')
            ->name('sanksi-poin-siswa.show');
        Route::put('sanksi-poin-siswa/{sanksiPoinSiswa}', [SanksiPoinSiswaController::class, 'update'])
            ->middleware('akun_pegawai')
            ->name('sanksi-poin-siswa.update');
        Route::post('sanksi-poin-siswa/{sanksiPoinSiswa}/bukti', [BuktiPelaksanaanSanksiController::class, 'store'])
            ->middleware('akun_pegawai')
            ->name('bukti-pelaksanaan-sanksi.store');
        Route::get('bukti-pelaksanaan-sanksi/{buktiPelaksanaanSanksi}/unduh', [BuktiPelaksanaanSanksiController::class, 'download'])
            ->middleware('akun_pegawai')
            ->name('bukti-pelaksanaan-sanksi.download');
        Route::delete('bukti-pelaksanaan-sanksi/{buktiPelaksanaanSanksi}', [BuktiPelaksanaanSanksiController::class, 'destroy'])
            ->middleware('akun_pegawai')
            ->name('bukti-pelaksanaan-sanksi.destroy');
        Route::patch('pengurangan-poin-siswa/{penguranganPoinSiswa}/putusan', [PenguranganPoinSiswaController::class, 'putuskan'])
            ->middleware('izin:poin_siswa.putus_konflik')
            ->name('pengurangan-poin-siswa.putuskan');

        Route::resource('jenis-pelanggaran-siswa', JenisPelanggaranSiswaController::class)
            ->except(['show'])
            ->middleware('izin:poin_siswa.pengaturan');
        Route::resource('aturan-sanksi-poin', AturanSanksiPoinController::class)
            ->except(['show'])
            ->middleware('izin:poin_siswa.pengaturan');
        Route::get('pengaturan-batas-proses-pelanggaran', [PengaturanBatasProsesPelanggaranController::class, 'index'])
            ->middleware('izin:poin_siswa.pengaturan')
            ->name('pengaturan-batas-proses-pelanggaran.index');
        Route::get('pengaturan-batas-proses-pelanggaran/{tahunPelajaran}/edit', [PengaturanBatasProsesPelanggaranController::class, 'edit'])
            ->middleware('izin:poin_siswa.pengaturan')
            ->name('pengaturan-batas-proses-pelanggaran.edit');
        Route::put('pengaturan-batas-proses-pelanggaran/{tahunPelajaran}', [PengaturanBatasProsesPelanggaranController::class, 'update'])
            ->middleware('izin:poin_siswa.pengaturan')
            ->name('pengaturan-batas-proses-pelanggaran.update');

        Route::get('penugasan-guru-bk-tingkat', [PenugasanGuruBkTingkatController::class, 'index'])
            ->middleware('izin:bk.penugasan_tingkat_kelola')
            ->name('penugasan-guru-bk-tingkat.index');
        Route::post('penugasan-guru-bk-tingkat', [PenugasanGuruBkTingkatController::class, 'store'])
            ->middleware('izin:bk.penugasan_tingkat_kelola')
            ->name('penugasan-guru-bk-tingkat.store');
        Route::delete('penugasan-guru-bk-tingkat/{penugasanGuruBkTingkat}', [PenugasanGuruBkTingkatController::class, 'destroy'])
            ->middleware('izin:bk.penugasan_tingkat_kelola')
            ->name('penugasan-guru-bk-tingkat.destroy');

        Route::get('penugasan-guru-wali', [PenugasanGuruWaliController::class, 'index'])
            ->middleware('izin:guru_wali.kelola')
            ->name('penugasan-guru-wali.index');
        Route::post('penugasan-guru-wali', [PenugasanGuruWaliController::class, 'store'])
            ->middleware('izin:guru_wali.kelola')
            ->name('penugasan-guru-wali.store');
        Route::delete('penugasan-guru-wali/{penugasanGuruWali}', [PenugasanGuruWaliController::class, 'destroy'])
            ->middleware('izin:guru_wali.kelola')
            ->name('penugasan-guru-wali.destroy');
        Route::get('siswa-wali-saya', [SiswaWaliSayaController::class, 'index'])
            ->middleware('izin:guru_wali.lihat')
            ->name('siswa-wali-saya.index');
        Route::get('siswa-wali-saya/{siswa}', [SiswaWaliSayaController::class, 'show'])
            ->middleware('izin:guru_wali.lihat')
            ->name('siswa-wali-saya.show');
        Route::middleware('izin:bk.kelola')->group(function () {
            Route::get('laporan-pembinaan-siswa/{laporanPembinaanSiswa}/tindak-lanjut/create', [TindakLanjutPembinaanSiswaController::class, 'create'])->name('tindak-lanjut-pembinaan-siswa.create');
            Route::post('laporan-pembinaan-siswa/{laporanPembinaanSiswa}/tindak-lanjut', [TindakLanjutPembinaanSiswaController::class, 'store'])->name('tindak-lanjut-pembinaan-siswa.store');
            Route::get('tindak-lanjut-pembinaan-siswa/{tindakLanjutPembinaanSiswa}/edit', [TindakLanjutPembinaanSiswaController::class, 'edit'])->name('tindak-lanjut-pembinaan-siswa.edit');
            Route::put('tindak-lanjut-pembinaan-siswa/{tindakLanjutPembinaanSiswa}', [TindakLanjutPembinaanSiswaController::class, 'update'])->name('tindak-lanjut-pembinaan-siswa.update');
            Route::delete('tindak-lanjut-pembinaan-siswa/{tindakLanjutPembinaanSiswa}', [TindakLanjutPembinaanSiswaController::class, 'destroy'])->name('tindak-lanjut-pembinaan-siswa.destroy');
        });

        Route::middleware('izin:kelas.kelola')->group(function () {
            Route::post('penempatan-siswa/masukkan', [PenempatanSiswaController::class, 'storeMassal'])->name('penempatan-siswa.store-massal');
            Route::post('kelas/{kelas}/anggota-kelas', [AnggotaKelasController::class, 'store'])->name('anggota-kelas.store');
            Route::patch('anggota-kelas/{anggotaKelas}', [AnggotaKelasController::class, 'update'])->name('anggota-kelas.update');
            Route::delete('anggota-kelas/{anggotaKelas}', [AnggotaKelasController::class, 'destroy'])->name('anggota-kelas.destroy');
        });
        Route::get('penempatan-siswa', [PenempatanSiswaController::class, 'index'])
            ->middleware('izin:kelas.lihat,kelas.kelola')
            ->name('penempatan-siswa.index');
        Route::resource('kelas', KelasController::class)
            ->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middleware('izin:kelas.kelola')
            ->parameters([
                'kelas' => 'kelas',
            ]);
        Route::resource('kelas', KelasController::class)
            ->only(['index', 'show'])
            ->middleware('izin:kelas.lihat,kelas.kelola')
            ->parameters([
                'kelas' => 'kelas',
            ]);
    });
});
