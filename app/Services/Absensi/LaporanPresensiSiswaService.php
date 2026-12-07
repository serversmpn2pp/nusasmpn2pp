<?php

namespace App\Services\Absensi;

use App\Models\AbsensiSiswa;
use App\Models\AnggotaKelas;
use App\Models\Kelas;
use App\Models\PengaturanAbsensi;
use App\Models\TahunPelajaran;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LaporanPresensiSiswaService
{
    private const DAFTAR_PERIODE = ['harian', 'bulanan', 'semester', 'rentang'];

    public function bangun(Request $request, bool $wajibKelas = false): array
    {
        $pengguna = $request->user();
        $cakupanWaliKelas = $pengguna?->membatasiCakupanWaliKelas() ?? false;
        $kelasWaliIds = $cakupanWaliKelas ? $pengguna->kelasWaliIds() : [];
        $data = $request->validate([
            'tahun_pelajaran_id' => ['nullable', 'integer', 'exists:tahun_pelajaran,id'],
            'kelas_id' => [$wajibKelas ? 'required' : 'nullable', 'integer', 'exists:kelas,id'],
            'periode' => ['nullable', Rule::in(self::DAFTAR_PERIODE)],
            'tanggal' => ['nullable', 'date'],
            'bulan' => ['nullable', 'date_format:Y-m'],
            'semester' => ['nullable', Rule::in(['ganjil', 'genap'])],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
        ], ['kelas_id.required' => 'Pilih satu kelas untuk mencetak rekap presensi.']);

        $daftarTahunPelajaran = TahunPelajaran::query()
            ->when($cakupanWaliKelas, fn ($query) => $query->whereHas('kelas', fn ($query) => $query->whereIn('id', $kelasWaliIds)))
            ->orderByDesc('aktif')->orderByDesc('tanggal_mulai')->orderByDesc('id')->get();
        $tahunPelajaranId = $this->ambilTahunPelajaranId($data['tahun_pelajaran_id'] ?? null, $daftarTahunPelajaran);
        $tahunPelajaran = $daftarTahunPelajaran->firstWhere('id', $tahunPelajaranId);
        $daftarKelas = $tahunPelajaranId
            ? Kelas::query()->where('tahun_pelajaran_id', $tahunPelajaranId)->where('aktif', true)
                ->when($cakupanWaliKelas, fn ($query) => $query->whereIn('id', $kelasWaliIds))
                ->orderBy('tingkat')->orderBy('nama')->get()
            : collect();
        $kelasId = $this->ambilKelasId($data['kelas_id'] ?? null, $daftarKelas);
        if ($wajibKelas) {
            abort_if(
                ! $kelasId || (isset($data['tahun_pelajaran_id']) && (int) $data['tahun_pelajaran_id'] !== $tahunPelajaranId),
                404,
                'Kelas tidak ditemukan pada cakupan laporan ini.',
            );
        }

        $periode = $data['periode'] ?? 'bulanan';
        $semester = $data['semester'] ?? $this->semesterSaatIni();
        $rentang = $this->ambilRentangTanggal($data, $periode, $semester, $tahunPelajaran);
        $hariAktif = PengaturanAbsensi::query()->where('aktif', true)->pluck('hari')->all();
        $tanggalEfektif = app(AturanAlfaOtomatisSiswaService::class)->tanggalEfektif(
            $tahunPelajaran?->tanggal_mulai ? $rentang['mulai']->copy()->max($tahunPelajaran->tanggal_mulai) : $rentang['mulai'],
            $tahunPelajaran?->tanggal_selesai ? $rentang['selesai']->copy()->min($tahunPelajaran->tanggal_selesai) : $rentang['selesai'],
            $hariAktif,
        );
        $laporanAbsensi = $tahunPelajaranId
            ? $this->ambilLaporanAbsensi($tahunPelajaranId, $kelasId, $tanggalEfektif, $cakupanWaliKelas ? $kelasWaliIds : null)
            : collect();
        $ringkasan = $this->hitungRingkasan($laporanAbsensi, count($tanggalEfektif));
        $kelasDipilih = $kelasId ? $daftarKelas->firstWhere('id', (int) $kelasId) : null;

        return [
            'daftarTahunPelajaran' => $daftarTahunPelajaran,
            'tahunPelajaranId' => $tahunPelajaranId,
            'tahunPelajaran' => $tahunPelajaran,
            'daftarKelas' => $daftarKelas,
            'kelasId' => $kelasId,
            'kelasDipilih' => $kelasDipilih,
            'periode' => $periode,
            'tanggal' => $rentang['tanggal'],
            'bulan' => $rentang['bulan'],
            'semester' => $semester,
            'tanggalMulai' => $rentang['mulai']->toDateString(),
            'tanggalSelesai' => $rentang['selesai']->toDateString(),
            'labelPeriode' => $rentang['label'],
            'hariAktif' => $hariAktif,
            'tanggalEfektif' => $tanggalEfektif,
            'jumlahHariEfektif' => $ringkasan['hari_efektif'],
            'jumlahHariKalender' => count($tanggalEfektif),
            'laporanAbsensi' => $laporanAbsensi,
            'ringkasan' => $ringkasan,
            'cakupanWaliKelas' => $cakupanWaliKelas,
        ];
    }

    public function namaBerkas(array $laporan): string
    {
        $kelas = $laporan['kelasDipilih']?->nama ?? 'semua kelas';

        return 'laporan-presensi-'.str($kelas)->slug('-')->toString().'-'.now()->format('Ymd-His').'.xlsx';
    }

    public function rincian(Request $request, AnggotaKelas $anggotaKelas): array
    {
        $laporan = $this->bangun($request);
        $item = $laporan['laporanAbsensi']->first(fn ($item) => (int) $item['anggota_kelas']->id === (int) $anggotaKelas->id);
        abort_unless($item, 404, 'Siswa tidak ditemukan pada cakupan laporan ini.');
        $anggota = $item['anggota_kelas'];
        $tanggalEfektif = $this->tanggalAnggota($laporan['tanggalEfektif'], $anggota);
        $absensi = AbsensiSiswa::where('siswa_id', $anggota->siswa_id)
            ->where('tahun_pelajaran_id', $laporan['tahunPelajaranId'])
            ->where('kelas_id', $anggota->kelas_id)
            ->when(! empty($tanggalEfektif), fn ($q) => $q->whereDate('tanggal', '>=', reset($tanggalEfektif))
                ->whereDate('tanggal', '<=', end($tanggalEfektif)))
            ->when(empty($tanggalEfektif), fn ($q) => $q->whereRaw('1 = 0'))
            ->get()->filter(fn ($presensi) => in_array($presensi->tanggal->toDateString(), $tanggalEfektif, true))
            ->keyBy(fn ($presensi) => $presensi->tanggal->toDateString());
        $aturanAlfa = app(AturanAlfaOtomatisSiswaService::class);
        $rincian = collect($tanggalEfektif)->map(function ($tanggal) use ($absensi, $aturanAlfa, $anggota, $laporan) {
            $presensi = $absensi->get($tanggal);
            $pengecualian = $aturanAlfa->pengecualianPada($tanggal, $anggota);
            $status = $presensi?->status_kehadiran ?? $aturanAlfa->statusTanpaCatatan($tanggal, $laporan['hariAktif'], $anggota);
            $hari = Carbon::parse($tanggal)->locale('id');

            return [
                'tanggal' => $tanggal, 'tanggal_label' => $hari->translatedFormat('D, d M Y'),
                'hari_label' => $hari->translatedFormat('l'), 'tanggal_panjang' => $hari->translatedFormat('d F Y'),
                'status' => $status,
                'status_label' => $presensi?->labelHadirManualTanpaJam() ?? match ($status) {
                    'hadir' => 'Hadir', 'sakit' => 'Sakit', 'izin' => 'Izin', 'alfa' => 'Alfa',
                    'pengecualian' => $pengecualian?->label() ?? 'Pengecualian presensi', default => 'Belum dikonfirmasi',
                },
                'inferensi' => $presensi === null, 'alfa_otomatis' => $presensi === null && $status === 'alfa',
                'jam_masuk' => $presensi?->jam_masuk ? mb_substr($presensi->jam_masuk, 0, 5) : null,
                'jam_pulang' => $presensi?->jam_pulang ? mb_substr($presensi->jam_pulang, 0, 5) : null,
                'belum_pulang' => $status === 'hadir' && $presensi?->masukTercatat() && ! $presensi?->jam_pulang,
                'menit_terlambat' => (int) ($presensi?->menit_terlambat ?? 0),
                'terlambat' => $presensi?->terlambatMasuk() ?? false,
                'label_durasi_terlambat' => $presensi?->labelDurasiTerlambat(),
                'menit_pulang_cepat' => (int) ($presensi?->menit_pulang_cepat ?? 0),
                'sumber' => $presensi?->sumber,
                'sumber_label' => $presensi ? ($presensi->sumber === 'scan' ? 'Scan presensi' : 'Catatan petugas')
                    : ($status === 'pengecualian' ? 'Pengecualian presensi' : ($status === 'alfa' ? 'Alfa otomatis: hari berakhir tanpa konfirmasi' : 'Belum ada catatan')),
                'catatan' => $presensi?->catatan ?? ($status === 'pengecualian' ? $pengecualian->alasan : null),
                'pengecualian' => $pengecualian ? ['id' => $pengecualian->id, 'jenis' => $pengecualian->jenis, 'alasan' => $pengecualian->alasan] : null,
            ];
        })->values();

        return compact('laporan', 'item', 'rincian');
    }

    private function ambilTahunPelajaranId(?int $id, $daftar): ?int
    {
        if ($id && $daftar->contains('id', $id)) {
            return $id;
        }

        return $daftar->firstWhere('aktif', true)?->id ?? $daftar->first()?->id;
    }

    private function ambilKelasId(?int $id, $daftar): ?int
    {
        return $id && $daftar->contains('id', $id) ? $id : null;
    }

    private function ambilRentangTanggal(array $data, string $periode, string $semester, ?TahunPelajaran $tahunPelajaran): array
    {
        $tanggal = Carbon::parse($data['tanggal'] ?? now());
        $bulan = $data['bulan'] ?? now()->format('Y-m');

        if ($periode === 'harian') {
            $mulai = $tanggal->copy()->startOfDay();
            $selesai = $tanggal->copy()->endOfDay();
        } elseif ($periode === 'semester') {
            [$mulai, $selesai] = $this->rentangSemester($semester, $tahunPelajaran);
        } elseif ($periode === 'rentang') {
            $mulai = Carbon::parse($data['tanggal_mulai'] ?? now()->startOfMonth())->startOfDay();
            $selesai = Carbon::parse($data['tanggal_selesai'] ?? now())->endOfDay();
        } else {
            $bulanCarbon = Carbon::createFromFormat('Y-m', $bulan)->startOfMonth();
            $mulai = $bulanCarbon->copy()->startOfMonth();
            $selesai = $bulanCarbon->copy()->endOfMonth();
        }

        return [
            'tanggal' => $tanggal->toDateString(), 'bulan' => $bulan, 'mulai' => $mulai, 'selesai' => $selesai,
            'label' => $this->labelPeriode($periode, $mulai, $selesai, $semester),
        ];
    }

    private function rentangSemester(string $semester, ?TahunPelajaran $tahunPelajaran): array
    {
        if (! $tahunPelajaran?->tanggal_mulai) {
            $tahun = now()->year;

            return $semester === 'ganjil'
                ? [Carbon::create($tahun, 7, 1)->startOfDay(), Carbon::create($tahun, 12, 31)->endOfDay()]
                : [Carbon::create($tahun + 1, 1, 1)->startOfDay(), Carbon::create($tahun + 1, 6, 30)->endOfDay()];
        }

        $mulaiTahun = $tahunPelajaran->tanggal_mulai->copy()->startOfDay();
        $selesaiTahun = $tahunPelajaran->tanggal_selesai?->copy()->endOfDay() ?? $mulaiTahun->copy()->addYear()->subDay()->endOfDay();
        $tahunAwal = $mulaiTahun->year;
        [$mulai, $selesai] = $semester === 'ganjil'
            ? [$mulaiTahun, Carbon::create($tahunAwal, 12, 31)->endOfDay()]
            : [Carbon::create($tahunAwal + 1, 1, 1)->startOfDay(), $selesaiTahun];

        if ($selesai->greaterThan($selesaiTahun)) {
            $selesai = $selesaiTahun;
        }
        if ($mulai->lessThan($mulaiTahun)) {
            $mulai = $mulaiTahun;
        }

        return [$mulai, $selesai];
    }

    private function labelPeriode(string $periode, Carbon $mulai, Carbon $selesai, string $semester): string
    {
        if ($periode === 'semester') {
            return 'Semester '.ucfirst($semester).' - '.$this->formatTanggal($mulai).' s.d. '.$this->formatTanggal($selesai);
        }

        return $mulai->isSameDay($selesai) ? $this->formatTanggal($mulai) : $this->formatTanggal($mulai).' s.d. '.$this->formatTanggal($selesai);
    }

    private function ambilLaporanAbsensi(int $tahunId, ?int $kelasId, array $tanggalEfektif, ?array $kelasIds = null)
    {
        $anggota = AnggotaKelas::query()->with(['kelas', 'siswa', 'tahunPelajaran'])
            ->where('tahun_pelajaran_id', $tahunId)->where('status_keanggotaan', 'aktif')
            ->when(is_array($kelasIds), fn ($query) => $query->whereIn('kelas_id', $kelasIds))
            ->whereHas('siswa', fn ($query) => $query->where('aktif', true))
            ->when($kelasId, fn ($query) => $query->where('kelas_id', $kelasId))
            ->orderBy('kelas_id')->orderByRaw('nomor_absen IS NULL')->orderBy('nomor_absen')->orderBy('id')->get();
        $perSiswa = collect();
        if (! empty($tanggalEfektif)) {
            $tanggalEfektifLookup = array_flip($tanggalEfektif);
            $perSiswa = AbsensiSiswa::query()
                ->where('tahun_pelajaran_id', $tahunId)
                ->when(is_array($kelasIds), fn ($query) => $query->whereIn('kelas_id', $kelasIds))
                ->when($kelasId, fn ($query) => $query->where('kelas_id', $kelasId))
                ->whereDate('tanggal', '>=', reset($tanggalEfektif))
                ->whereDate('tanggal', '<=', end($tanggalEfektif))
                ->orderBy('id')->get()
                ->filter(fn (AbsensiSiswa $item) => isset($tanggalEfektifLookup[$item->tanggal->toDateString()]))
                ->groupBy('siswa_id');
        }
        $aturanAlfa = app(AturanAlfaOtomatisSiswaService::class);
        $hariAktif = $aturanAlfa->hariAktif();

        return $anggota->map(function (AnggotaKelas $item) use ($perSiswa, $tanggalEfektif, $aturanAlfa, $hariAktif) {
            $tanggalAnggota = $this->tanggalAnggota($tanggalEfektif, $item);
            $tanggalLookup = array_flip($tanggalAnggota);
            $absensi = $perSiswa->get($item->siswa_id, collect())
                ->filter(fn ($p) => (int) $p->kelas_id === (int) $item->kelas_id && isset($tanggalLookup[$p->tanggal->toDateString()]))
                ->keyBy(fn ($p) => $p->tanggal->toDateString());
            $status = array_fill_keys(['hadir', 'izin', 'sakit', 'alfa', 'pengecualian', 'belum_scan'], 0);
            foreach ($tanggalAnggota as $tanggal) {
                // An explicit record wins, as in the daily recap; an unrecorded exemption is not an obligation.
                $kehadiran = $absensi->get($tanggal)?->status_kehadiran ?? $aturanAlfa->statusTanpaCatatan($tanggal, $hariAktif, $item);
                $status[array_key_exists($kehadiran, $status) ? $kehadiran : 'belum_scan']++;
            }
            $jumlahHari = count($tanggalAnggota) - $status['pengecualian'];
            $hadir = $status['hadir'];
            $terlambat = $absensi->filter(fn (AbsensiSiswa $presensi) => $presensi->terlambatMasuk());
            $pulangCepat = $absensi->where('menit_pulang_cepat', '>', 0);

            return [
                'anggota_kelas' => $item, 'hari_efektif' => $jumlahHari, 'hari_kalender' => count($tanggalAnggota),
                'pengecualian' => $status['pengecualian'], 'belum_scan' => $status['belum_scan'], 'hadir' => $hadir,
                'izin' => $status['izin'], 'sakit' => $status['sakit'], 'alfa' => $status['alfa'],
                'terlambat' => $terlambat->count(), 'menit_terlambat' => (int) round((float) $terlambat->sum('menit_terlambat')),
                'pulang_cepat' => $pulangCepat->count(), 'menit_pulang_cepat' => (int) round((float) $pulangCepat->sum('menit_pulang_cepat')),
                'persentase_hadir' => $jumlahHari > 0 ? round(($hadir / $jumlahHari) * 100, 1) : 0,
            ];
        });
    }

    private function hitungRingkasan($laporan, int $hari): array
    {
        $wajib = $laporan->where('hari_efektif', '>', 0);

        return [
            'siswa' => $laporan->count(), 'hari_efektif' => (int) ($laporan->max('hari_efektif') ?? 0),
            'hari_efektif_min' => (int) ($laporan->min('hari_efektif') ?? 0),
            'hari_kalender' => $hari, 'total_hari_wajib' => (int) $laporan->sum('hari_efektif'),
            'pengecualian' => (int) $laporan->sum('pengecualian'), 'belum_scan' => (int) $laporan->sum('belum_scan'),
            'hadir' => $laporan->sum('hadir'),
            'izin' => $laporan->sum('izin'), 'sakit' => $laporan->sum('sakit'), 'alfa' => $laporan->sum('alfa'),
            'terlambat' => $laporan->sum('terlambat'), 'menit_terlambat' => (int) round((float) $laporan->sum('menit_terlambat')),
            'pulang_cepat' => $laporan->sum('pulang_cepat'), 'menit_pulang_cepat' => (int) round((float) $laporan->sum('menit_pulang_cepat')),
            'rata_persentase_hadir' => $wajib->count() ? round($wajib->avg('persentase_hadir'), 1) : 0,
        ];
    }

    private function tanggalAnggota(array $tanggal, AnggotaKelas $anggota): array
    {
        return array_values(array_filter($tanggal, fn ($tgl) => (! $anggota->tanggal_masuk || $tgl >= $anggota->tanggal_masuk->toDateString())
            && (! $anggota->tanggal_keluar || $tgl <= $anggota->tanggal_keluar->toDateString())));
    }

    private function semesterSaatIni(): string
    {
        return now()->month >= 7 ? 'ganjil' : 'genap';
    }

    private function formatTanggal(Carbon $tanggal): string
    {
        return $tanggal->copy()->locale('id')->translatedFormat('d F Y');
    }
}
