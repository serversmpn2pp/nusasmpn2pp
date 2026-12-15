<?php

namespace App\Http\Controllers;

use App\Models\Pegawai;
use App\Models\Siswa;
use App\Models\TahunPelajaran;
use App\Services\Pembinaan\AksesRekapPoinSiswaService;
use App\Services\Pembinaan\DokumenPoinSiswaService;
use App\Services\Pembinaan\DokumenRekapPoinService;
use App\Support\PenulisPdfRekapPoinSiswa;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;

class DokumenPoinSiswaController extends Controller
{
    public function __construct(
        private AksesRekapPoinSiswaService $akses,
        private DokumenPoinSiswaService $dokumen,
        private DokumenRekapPoinService $rekap,
    ) {}

    public function laporan(Request $request, Siswa $siswa): Response
    {
        $data = $this->konteksSiswa($request, $siswa);

        return response()->view('dokumen-poin-siswa.laporan', $this->dokumen->laporan(
            $siswa,
            $data['tahunPelajaran'],
            $data['tanggalMulai'],
            $data['tanggalSelesai'],
        ) + $data + [
            'daftarTahunPelajaran' => TahunPelajaran::orderByDesc('aktif')->orderByDesc('tanggal_mulai')->get(),
            'tanggalCetak' => now()->locale('id')->translatedFormat('d F Y, H:i'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function cetakSiswa(Request $request, Siswa $siswa, PenulisPdfRekapPoinSiswa $penulis): Response
    {
        $data = $this->konteksSiswa($request, $siswa);
        $item = $this->rekap->laporanSiswa($siswa, $data['tahunPelajaran'], $data['tanggalMulai'], $data['tanggalSelesai']);
        $kelas = $item['anggota']?->kelas;
        $pilihan = $this->rekap->penandatangan($kelas, $data['tanggalPembagian']);

        return $this->tanggapanPdf($penulis, $data + [
            'laporan' => collect([$item]),
            'kelasDipilih' => $kelas,
            'penandatangan' => [
                'wali_kelas' => $pilihan['wali_kelas'],
                'guru_bk' => $pilihan['guru_bk']->count() === 1 ? $pilihan['guru_bk']->first() : null,
                'wakil_kesiswaan' => $pilihan['wakil_kesiswaan']->count() === 1 ? $pilihan['wakil_kesiswaan']->first() : null,
            ],
        ], $siswa->nama_lengkap);
    }

    public function kelas(Request $request): Response
    {
        return response()->view('dokumen-poin-siswa.kelas', $this->konteksKelas($request)
            + ['daftarTahunPelajaran' => TahunPelajaran::orderByDesc('aktif')->orderByDesc('tanggal_mulai')->get()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function cetakKelas(Request $request, PenulisPdfRekapPoinSiswa $penulis): Response
    {
        $data = $this->konteksKelas($request, wajibKelas: true);
        if ($data['laporan']->isEmpty()) {
            throw ValidationException::withMessages(['kelas_id' => 'Belum ada siswa aktif yang dapat dicetak untuk kelas ini.']);
        }

        return $this->tanggapanPdf($penulis, $data, $data['kelasDipilih']->nama);
    }

    private function tanggapanPdf(PenulisPdfRekapPoinSiswa $penulis, array $data, string $nama): Response
    {
        $namaBerkas = sprintf('rekap-poin-%s-%s-sd-%s.pdf', str($nama)->slug('-'),
            $data['tanggalMulai']->format('Y-m-d'), $data['tanggalSelesai']->format('Y-m-d'));

        return response($penulis->buat($data), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', $namaBerkas),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function surat(Request $request, Siswa $siswa)
    {
        $data = $request->validate([
            'tahun_pelajaran_id' => ['nullable', 'integer', 'exists:tahun_pelajaran,id'],
        ]);
        $tahunPelajaran = $this->tahunPelajaran($data['tahun_pelajaran_id'] ?? null);
        abort_unless($this->akses->bolehLihat($request->user(), $siswa, $tahunPelajaran->id), 403);
        $dataSurat = $this->dokumen->surat($siswa, $tahunPelajaran);

        return view('dokumen-poin-siswa.surat', $dataSurat + [
            'daftarTahunPelajaran' => TahunPelajaran::orderByDesc('aktif')->orderByDesc('tanggal_mulai')->get(),
            'nilaiAwal' => [
                'jenis_surat' => 'pemberitahuan',
                'tanggal_surat' => today()->toDateString(),
                'nama_penerima' => $dataSurat['namaOrangTua'],
                'alamat_penerima' => $siswa->alamat,
                'tempat_pertemuan' => 'SMP Negeri 2 Padang Panjang',
                'keperluan' => 'Membahas perkembangan pembinaan dan poin siswa.',
            ],
        ]);
    }

    public function cetakSurat(Request $request, Siswa $siswa)
    {
        $data = $request->validate([
            'tahun_pelajaran_id' => ['required', 'integer', 'exists:tahun_pelajaran,id'],
            'jenis_surat' => ['required', Rule::in(['pemberitahuan', 'pemanggilan'])],
            'nomor_surat' => ['nullable', 'string', 'max:100'],
            'tanggal_surat' => ['required', 'date'],
            'nama_penerima' => ['required', 'string', 'max:160'],
            'alamat_penerima' => ['nullable', 'string', 'max:500'],
            'tanggal_pertemuan' => ['nullable', 'required_if:jenis_surat,pemanggilan', 'date'],
            'jam_pertemuan' => ['nullable', 'required_if:jenis_surat,pemanggilan', 'date_format:H:i'],
            'tempat_pertemuan' => ['nullable', 'required_if:jenis_surat,pemanggilan', 'string', 'max:200'],
            'keperluan' => ['nullable', 'required_if:jenis_surat,pemanggilan', 'string', 'max:1000'],
            'catatan_tambahan' => ['nullable', 'string', 'max:1000'],
        ]);
        $tahunPelajaran = $this->tahunPelajaran((int) $data['tahun_pelajaran_id']);
        abort_unless($this->akses->bolehLihat($request->user(), $siswa, $tahunPelajaran->id), 403);

        return view('dokumen-poin-siswa.cetak-surat', $this->dokumen->surat($siswa, $tahunPelajaran) + [
            'dataSurat' => $this->rapikanDataSurat($data),
            'tanggalSurat' => Carbon::parse($data['tanggal_surat']),
            'tanggalPertemuan' => filled($data['tanggal_pertemuan'] ?? null)
                ? Carbon::parse($data['tanggal_pertemuan'])
                : null,
        ]);
    }

    private function tahunPelajaran(?int $tahunPelajaranId): TahunPelajaran
    {
        $tahunPelajaran = $tahunPelajaranId
            ? TahunPelajaran::find($tahunPelajaranId)
            : TahunPelajaran::where('aktif', true)->latest('tanggal_mulai')->first();
        $tahunPelajaran ??= TahunPelajaran::latest('tanggal_mulai')->first();

        abort_unless($tahunPelajaran, 404, 'Tahun pelajaran belum tersedia.');

        return $tahunPelajaran;
    }

    private function konteksSiswa(Request $request, Siswa $siswa): array
    {
        $data = $request->validate([
            'tahun_pelajaran_id' => ['nullable', 'integer', 'exists:tahun_pelajaran,id'],
            'periode' => ['nullable', Rule::in(['semester', 'rentang'])],
            'semester' => ['nullable', Rule::in(['ganjil', 'genap'])],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'tanggal_pembagian' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $tahunPelajaran = $this->tahunPelajaran($data['tahun_pelajaran_id'] ?? null);
        abort_unless($this->akses->bolehLihat($request->user(), $siswa, $tahunPelajaran->id), 403);

        $periode = $data['periode'] ?? 'semester';
        $semester = $data['semester'] ?? $this->semesterSaatIni();
        [$tanggalMulai, $tanggalSelesai] = $this->rentangPeriode($data, $periode, $semester, $tahunPelajaran);
        $labelPeriode = $this->labelPeriode($periode, $semester, $tanggalMulai, $tanggalSelesai);
        $tanggalPembagian = $this->tanggalPembagian($data);

        return compact('tahunPelajaran', 'periode', 'semester', 'tanggalMulai', 'tanggalSelesai', 'labelPeriode', 'tanggalPembagian');
    }

    private function konteksKelas(Request $request, bool $wajibKelas = false): array
    {
        $data = $request->validate([
            'tahun_pelajaran_id' => ['nullable', 'integer', 'exists:tahun_pelajaran,id'],
            'kelas_id' => [$wajibKelas ? 'required' : 'nullable', 'integer', 'min:1'],
            'periode' => ['nullable', Rule::in(['semester', 'rentang'])],
            'semester' => ['nullable', Rule::in(['ganjil', 'genap'])],
            'tanggal_mulai' => ['exclude_unless:periode,rentang', 'required', 'date_format:Y-m-d'],
            'tanggal_selesai' => ['exclude_unless:periode,rentang', 'required', 'date_format:Y-m-d', 'after_or_equal:tanggal_mulai'],
            'tanggal_pembagian' => [$wajibKelas ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'guru_bk_id' => ['nullable', 'integer', 'min:1'],
            'wakil_kesiswaan_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $tahunPelajaran = $this->tahunPelajaran($data['tahun_pelajaran_id'] ?? null);
        $daftarKelas = $this->akses->kelasUntukCetak($request->user(), $tahunPelajaran->id)->orderBy('tingkat')->orderBy('nama')->get();
        $kelasDipilih = $daftarKelas->firstWhere('id', $data['kelas_id'] ?? null);
        abort_if(isset($data['kelas_id']) && ! $kelasDipilih, 403);

        $periode = $data['periode'] ?? 'semester';
        $semester = $data['semester'] ?? $this->semesterSaatIni();
        [$tanggalMulai, $tanggalSelesai] = $this->rentangPeriode($data, $periode, $semester, $tahunPelajaran);
        $labelPeriode = $this->labelPeriode($periode, $semester, $tanggalMulai, $tanggalSelesai);
        $tanggalPembagian = $this->tanggalPembagian($data);
        $laporan = collect();
        $pilihan = [];
        $penandatangan = [];

        if ($kelasDipilih) {
            $pilihan = $this->rekap->penandatangan($kelasDipilih, $tanggalPembagian);
            $penandatangan = [
                'wali_kelas' => $pilihan['wali_kelas'],
                'guru_bk' => $this->pilihPegawai($pilihan['guru_bk'], 'guru_bk_id', $data, $wajibKelas, $pilihan['bk_sesuai_tingkat']),
                'wakil_kesiswaan' => $this->pilihPegawai($pilihan['wakil_kesiswaan'], 'wakil_kesiswaan_id', $data, $wajibKelas),
            ];
            $laporan = $this->rekap->laporanKelas($kelasDipilih, $tanggalMulai, $tanggalSelesai);
        }

        return compact('tahunPelajaran', 'daftarKelas', 'kelasDipilih', 'periode', 'semester', 'tanggalMulai',
            'tanggalSelesai', 'labelPeriode', 'tanggalPembagian', 'laporan', 'pilihan', 'penandatangan');
    }

    private function pilihPegawai(Collection $pilihan, string $kolom, array $data, bool $wajibKelas, bool $pilihOtomatis = true): ?Pegawai
    {
        $pegawai = isset($data[$kolom]) ? $pilihan->firstWhere('id', $data[$kolom])
            : ($pilihOtomatis && $pilihan->count() === 1 ? $pilihan->first() : null);

        if (! $pegawai && (isset($data[$kolom]) || ($wajibKelas && $pilihan->isNotEmpty()))) {
            throw ValidationException::withMessages([$kolom => 'Pilih penandatangan yang tersedia untuk laporan ini.']);
        }

        return $pegawai;
    }

    private function rentangPeriode(
        array $data,
        string $periode,
        string $semester,
        TahunPelajaran $tahunPelajaran,
    ): array {
        $awalTahun = $tahunPelajaran->tanggal_mulai->copy()->startOfDay();
        $akhirTahun = ($tahunPelajaran->tanggal_selesai ?? $awalTahun->copy()->addYear()->subDay())->copy()->endOfDay();

        if ($periode === 'rentang') {
            $mulai = Carbon::parse($data['tanggal_mulai'] ?? $awalTahun)->startOfDay();
            $tanggalSelesaiBawaan = now()->lessThan($akhirTahun) ? now() : $akhirTahun;
            $selesai = Carbon::parse($data['tanggal_selesai'] ?? $tanggalSelesaiBawaan)->endOfDay();
        } elseif ($semester === 'ganjil') {
            $mulai = $awalTahun->copy();
            $selesai = Carbon::create($awalTahun->year, 12, 31)->endOfDay();
        } else {
            $mulai = Carbon::create($awalTahun->year + 1, 1, 1)->startOfDay();
            $selesai = $akhirTahun->copy();
        }

        $mulai = $mulai->lessThan($awalTahun) ? $awalTahun : $mulai;
        $selesai = $selesai->greaterThan($akhirTahun) ? $akhirTahun : $selesai;

        if ($mulai->greaterThan($selesai)) {
            throw ValidationException::withMessages([
                'tanggal_mulai' => 'Rentang tanggal tidak berada dalam tahun pelajaran yang dipilih.',
            ]);
        }

        return [$mulai, $selesai];
    }

    private function semesterSaatIni(): string
    {
        return now()->month >= 7 ? 'ganjil' : 'genap';
    }

    private function tanggalPembagian(array $data): Carbon
    {
        return Carbon::parse($data['tanggal_pembagian'] ?? today('Asia/Jakarta')->toDateString(), 'Asia/Jakarta');
    }

    private function labelPeriode(string $periode, string $semester, Carbon $mulai, Carbon $selesai): string
    {
        $rentang = $this->formatTanggal($mulai).' s.d. '.$this->formatTanggal($selesai);

        return $periode === 'semester' ? 'Semester '.ucfirst($semester).' ('.$rentang.')' : $rentang;
    }

    private function formatTanggal(Carbon $tanggal): string
    {
        return $tanggal->locale('id')->translatedFormat('d M Y');
    }

    private function rapikanDataSurat(array $data): array
    {
        foreach ([
            'nomor_surat',
            'nama_penerima',
            'alamat_penerima',
            'tempat_pertemuan',
            'keperluan',
            'catatan_tambahan',
        ] as $field) {
            $data[$field] = filled($data[$field] ?? null) ? trim((string) $data[$field]) : null;
        }

        return $data;
    }
}
