<?php

namespace App\Http\Controllers;

use App\Models\AnggotaKelas;
use App\Models\Kelas;
use App\Models\KomponenNilai;
use App\Models\NilaiSiswa;
use App\Models\PublikasiNilaiSiswa;
use App\Models\TahunPelajaran;
use App\Services\Nilai\InputNilaiService;
use App\Services\Nilai\NilaiPenggantiCbtService;
use App\Services\Nilai\PublikasiNilaiService;
use App\Services\Nilai\RemedialStsService;
use App\Services\Nilai\StsManualService;
use App\Support\FilterInputNilai;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class InputNilaiController extends Controller
{
    public function __construct(private InputNilaiService $inputNilai) {}

    public function index(Request $request, PublikasiNilaiService $layananPublikasi, NilaiPenggantiCbtService $pengganti, RemedialStsService $remedial)
    {
        $request->validate(['komponen_nilai_id' => ['nullable', 'integer', 'min:1']]);
        $komponenNilaiId = old('komponen_nilai_id', $request->input('komponen_nilai_id'));
        $komponenNilaiId = is_scalar($komponenNilaiId) && ctype_digit((string) $komponenNilaiId) ? (int) $komponenNilaiId : null;
        $komponenDipilih = $komponenNilaiId ? $this->ambilKomponenDipilih($request, $komponenNilaiId) : null;
        $filter = FilterInputNilai::validasi($request);
        $filterLama = old('filter');
        if (is_array($filterLama) && Validator::make($filterLama, FilterInputNilai::aturan())->passes()) {
            $filter = array_replace($filter, Validator::make($filterLama, FilterInputNilai::aturan())->validated());
        }
        $penugasan = $this->inputNilai->queryGuruMataPelajaranDalamCakupan($request->user())->where('aktif', true);
        $tahunPelajaran = TahunPelajaran::whereIn('id', (clone $penugasan)->select('tahun_pelajaran_id'))
            ->orderByDesc('aktif')->orderByDesc('tanggal_mulai')->orderByDesc('id')->get();
        $filter = array_replace([
            'tahun_pelajaran_id' => $komponenDipilih?->guruMataPelajaran?->tahun_pelajaran_id ?? $tahunPelajaran->first()?->id,
            'semester' => $komponenDipilih?->semester ?? (now()->month >= 7 ? 'ganjil' : 'genap'),
            'kelas_id' => $komponenDipilih?->guruMataPelajaran?->kelas_id,
            'jenis_komponen' => $komponenDipilih?->jenis_komponen ?? 'semua',
        ], $filter);
        $filter['semester'] ??= 'semua';
        $filter['jenis_komponen'] ??= 'semua';
        $filter['urut_tanggal'] ??= 'terbaru';
        $kelas = Kelas::whereIn('id', (clone $penugasan)
            ->when($filter['tahun_pelajaran_id'], fn ($q, $id) => $q->where('tahun_pelajaran_id', $id))->select('kelas_id'))
            ->orderBy('tingkat')->orderBy('nama')->orderBy('id')->get();
        abort_if($filter['tahun_pelajaran_id'] && ! $tahunPelajaran->contains('id', $filter['tahun_pelajaran_id']), 404);
        abort_if($filter['kelas_id'] && ! $kelas->contains('id', $filter['kelas_id']), 404);
        $daftarKomponenNilai = $this->ambilDaftarKomponenNilai($request, $filter);
        if ($komponenDipilih && ! $daftarKomponenNilai->contains('id', $komponenDipilih->id)) {
            $komponenDipilih = null;
            $komponenNilaiId = null;
        }
        $anggotaKelas = collect();
        $nilaiTersimpan = collect();
        $penilaianPredikat = false;
        $publikasiNilai = null;
        $jumlahKomponenPublikasi = 0;
        $jumlahNilaiPublikasi = 0;
        $targetNilaiPublikasi = 0;
        $stsManual = null;

        if ($komponenNilaiId) {
            $penilaianPredikat = $komponenDipilih
                ->guruMataPelajaran?->mataPelajaran?->menggunakanPredikat() ?? false;
            $kelasId = $komponenDipilih->guruMataPelajaran?->kelas_id;

            if ($kelasId) {
                $anggotaKelas = $this->ambilAnggotaKelas($kelasId);
                $siswaIds = $anggotaKelas->pluck('siswa_id');
                $nilaiTersimpan = NilaiSiswa::query()
                    ->where('komponen_nilai_id', $komponenDipilih->id)
                    ->whereIn('siswa_id', $siswaIds)
                    ->get()
                    ->keyBy('siswa_id');
            }

            $penugasanDipilih = $komponenDipilih->guruMataPelajaran;
            $semester = $komponenDipilih->semester;
            $publikasiNilai = PublikasiNilaiSiswa::query()
                ->where('guru_mata_pelajaran_id', $penugasanDipilih->id)
                ->where('semester', $semester)
                ->first();
            $jumlahKomponenPublikasi = $layananPublikasi->komponenAktif($penugasanDipilih, $semester)->count();
            $jumlahNilaiPublikasi = $layananPublikasi->nilaiTerisi($penugasanDipilih, $semester)->count();
            $targetNilaiPublikasi = $jumlahKomponenPublikasi * $anggotaKelas->count();
        }

        $jumlahSiswa = $anggotaKelas->count();
        $jumlahTerisi = $nilaiTersimpan
            ->filter(fn (NilaiSiswa $nilaiSiswa) => $penilaianPredikat
                ? filled($nilaiSiswa->predikat)
                : $nilaiSiswa->nilai !== null)
            ->count();
        $rataRata = $penilaianPredikat
            ? null
            : $nilaiTersimpan
                ->filter(fn (NilaiSiswa $nilaiSiswa) => $nilaiSiswa->nilai !== null)
                ->avg(fn (NilaiSiswa $nilaiSiswa) => (float) $nilaiSiswa->nilaiAkademik());
        if ($komponenDipilih?->jenis_komponen === 'sts' && ! $penilaianPredikat) {
            $stsManual = app(StsManualService::class)->respons(app(StsManualService::class)->konteks($komponenDipilih, $anggotaKelas, $nilaiTersimpan));
        }

        $konteksCbt = $komponenDipilih ? $pengganti->konteks($komponenDipilih, $anggotaKelas) : null;
        $remedialSts = $konteksCbt !== null ? $remedial->konteks($komponenDipilih) : null;
        $alasanKunciCbt = $konteksCbt === null ? collect() : $anggotaKelas->mapWithKeys(fn (AnggotaKelas $anggota) => [
            $anggota->siswa_id => $pengganti->alasanTerkunci($konteksCbt, $anggota->siswa_id, $nilaiTersimpan->get($anggota->siswa_id)),
        ]);

        return view('input-nilai.index', compact(
            'daftarKomponenNilai',
            'komponenNilaiId',
            'komponenDipilih',
            'anggotaKelas',
            'nilaiTersimpan',
            'jumlahSiswa',
            'jumlahTerisi',
            'rataRata',
            'penilaianPredikat',
            'publikasiNilai',
            'jumlahKomponenPublikasi',
            'jumlahNilaiPublikasi',
            'targetNilaiPublikasi',
            'filter',
            'tahunPelajaran',
            'kelas',
            'stsManual',
            'konteksCbt',
            'alasanKunciCbt',
            'remedialSts',
        ));
    }

    public function store(Request $request)
    {
        $filter = FilterInputNilai::validasi($request, true);
        $request->validate([
            'komponen_nilai_id' => ['required', 'exists:komponen_nilai,id'],
        ]);

        $komponenDipilih = $this->inputNilai->ambilKomponenDalamCakupan(
            $request->user(),
            $request->input('komponen_nilai_id'),
        );
        $request->merge([
            'nilai' => $this->inputNilai->normalisasiNilaiMasukan($request->input('nilai')),
        ]);
        $data = $request->validate(
            $this->inputNilai->aturanValidasi($komponenDipilih) + ['asesmen_kelas_id' => ['sometimes', 'required', 'integer', 'min:1']],
            $this->inputNilai->pesanValidasi(),
        );
        $sebelumnyaFinalSts = $komponenDipilih->sts_manual_difinalisasi_pada !== null;
        $publikasiDibatalkan = $this->inputNilai->simpan(
            $request->user(),
            $komponenDipilih,
            $data,
        );
        $finalStsDibatalkan = $sebelumnyaFinalSts && $komponenDipilih->fresh()->sts_manual_difinalisasi_pada === null;
        $pesan = $publikasiDibatalkan
            ? 'Nilai siswa berhasil disimpan. Karena ada perubahan, nilai kembali menjadi draf dan perlu dipublikasikan ulang.'
            : 'Nilai siswa berhasil disimpan sebagai draf.';
        if ($finalStsDibatalkan) {
            $pesan .= ' Nilai STS manual perlu difinalisasi ulang sebelum digunakan pada rapor.';
        }

        return redirect()
            ->route('input-nilai.index', ['komponen_nilai_id' => $komponenDipilih->id, ...$filter])
            ->with('berhasil', $pesan);
    }

    public function stsManual(Request $request, KomponenNilai $komponenNilai, StsManualService $service)
    {
        $filter = FilterInputNilai::validasi($request, true);
        $komponen = $this->inputNilai->ambilKomponenDalamCakupan($request->user(), $komponenNilai->id);
        $data = $request->validate(['sidik' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'], 'difinalisasi' => ['required', 'boolean']]);
        $service->tetapkan($request->user(), $komponen, $data['sidik'], $request->boolean('difinalisasi'));

        return redirect()->route('input-nilai.index', ['komponen_nilai_id' => $komponen->id, ...$filter])
            ->with('berhasil', $request->boolean('difinalisasi')
                ? 'Nilai STS manual difinalisasi untuk rapor dan leger. Publikasi kepada siswa tetap terpisah.'
                : 'Finalisasi STS manual dibatalkan. Nilai tidak digunakan pada rapor sampai difinalisasi ulang.');
    }

    private function ambilDaftarKomponenNilai(Request $request, array $filter)
    {
        return $this->queryKomponenDalamCakupan($request)
            ->with([
                'guruMataPelajaran.tahunPelajaran',
                'guruMataPelajaran.kelas',
                'guruMataPelajaran.mataPelajaran',
                'guruMataPelajaran.pegawai',
            ])
            ->where('aktif', true)
            ->whereHas('guruMataPelajaran', function ($query) {
                $query->where('aktif', true);
            })
            ->when($filter['tahun_pelajaran_id'], fn ($q, $id) => $q->whereHas('guruMataPelajaran', fn ($q) => $q->where('tahun_pelajaran_id', $id)))
            ->when($filter['kelas_id'], fn ($q, $id) => $q->whereHas('guruMataPelajaran', fn ($q) => $q->where('kelas_id', $id)))
            ->when($filter['semester'] !== 'semua', fn ($q) => $q->where('semester', $filter['semester']))
            ->when($filter['jenis_komponen'] !== 'semua', fn ($q) => $q->where('jenis_komponen', $filter['jenis_komponen']))
            ->urutTanggal($filter['urut_tanggal'])
            ->get();
    }

    private function ambilKomponenDipilih(Request $request, int|string $komponenNilaiId): KomponenNilai
    {
        return $this->queryKomponenDalamCakupan($request)
            ->with([
                'guruMataPelajaran.tahunPelajaran',
                'guruMataPelajaran.kelas',
                'guruMataPelajaran.mataPelajaran',
                'guruMataPelajaran.pegawai',
            ])
            ->where('aktif', true)
            ->whereKey($komponenNilaiId)
            ->firstOrFail();
    }

    private function queryKomponenDalamCakupan(Request $request)
    {
        $query = KomponenNilai::query();
        $pengguna = $request->user();

        if (
            $pengguna
            && ! $pengguna->administrator()
            && $pengguna->memilikiPeran('guru_mapel')
            && ! $pengguna->memilikiPeran(['pimpinan', 'wakil_pimpinan_kurikulum'])
        ) {
            $query->whereHas('guruMataPelajaran', function ($query) use ($pengguna) {
                $query->where('pegawai_id', $pengguna->pegawai_id ?: 0);
            });
        }

        return $query;
    }

    private function ambilAnggotaKelas(int $kelasId)
    {
        return AnggotaKelas::query()
            ->with('siswa')
            ->where('kelas_id', $kelasId)
            ->where('status_keanggotaan', 'aktif')
            ->orderByRaw('nomor_absen IS NULL')
            ->orderBy('nomor_absen')
            ->orderBy('id')
            ->get();
    }
}
