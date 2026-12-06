<?php

namespace App\Http\Controllers;

use App\Models\Kelas;
use App\Models\NilaiSiswa;
use App\Models\TahunPelajaran;
use App\Services\Nilai\InputNilaiKolektifService;
use App\Services\Nilai\InputNilaiService;
use App\Services\Nilai\NilaiPenggantiCbtService;
use App\Services\Nilai\RekapNilaiRaporService;
use App\Support\PenulisExcelNilaiRapor;
use App\Support\UrutanKolomNilai;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InputNilaiKolektifController extends Controller
{
    public function __construct(
        private readonly InputNilaiService $inputNilai,
        private readonly InputNilaiKolektifService $kolektif,
        private readonly NilaiPenggantiCbtService $nilaiPengganti,
    ) {}

    public function index(Request $request)
    {
        $filter = $request->validate([
            'tahun_pelajaran_id' => ['nullable', 'integer', 'min:1'],
            'kelas_id' => ['nullable', 'integer', 'min:1'],
            'guru_mata_pelajaran_id' => ['nullable', 'integer', 'min:1'],
            'semester' => ['nullable', Rule::in(['ganjil', 'genap'])],
            'urut_tanggal' => ['nullable', Rule::in(['terbaru', 'terlama', 'tersimpan'])],
            'komponen' => ['nullable', 'array', 'list', 'max:'.InputNilaiKolektifService::MAKS_KOMPONEN],
            'komponen.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        $cakupan = $this->inputNilai->queryGuruMataPelajaranDalamCakupan($request->user())->where('aktif', true);
        $daftarTahun = TahunPelajaran::query()->whereIn('id', (clone $cakupan)->select('tahun_pelajaran_id'))
            ->orderByDesc('aktif')->orderByDesc('tanggal_mulai')->orderByDesc('id')->get();
        $tahunId = $daftarTahun->firstWhere('id', $filter['tahun_pelajaran_id'] ?? null)?->id ?? $daftarTahun->first()?->id;
        $semester = $filter['semester'] ?? (now()->month >= 7 ? 'ganjil' : 'genap');
        $cakupan->where('tahun_pelajaran_id', $tahunId);
        $daftarKelas = Kelas::query()->whereIn('id', (clone $cakupan)->select('kelas_id'))
            ->orderBy('tingkat')->orderBy('nama')->orderBy('id')->get();
        $kelasId = $daftarKelas->firstWhere('id', $filter['kelas_id'] ?? null)?->id;
        $daftarPenugasan = $kelasId
            ? $cakupan->where('kelas_id', $kelasId)->with(['kelas', 'mataPelajaran', 'pegawai'])->get()->sortBy('mataPelajaran.nama')
            : collect();
        $penugasan = $daftarPenugasan->firstWhere('id', $filter['guru_mata_pelajaran_id'] ?? null);

        $daftarKomponen = $penugasan
            ? $penugasan->komponenNilai()->where('aktif', true)->where('semester', $semester)
                ->with('kelasUjianCbt.ujianCbt')->withExists(['kelasUjianCbt', 'nilaiRemedialAsesmenKelas'])
                ->urutTanggal($filter['urut_tanggal'] ?? 'terbaru')->get()
            : collect();
        if ($penugasan) {
            $daftarKomponen->each(fn ($item) => $item->setRelation('guruMataPelajaran', $penugasan));
        }
        $urutanTersimpan = UrutanKolomNilai::tersimpan($daftarKomponen);
        $urutTanggal = $filter['urut_tanggal'] ?? ($urutanTersimpan ? 'tersimpan' : 'terbaru');
        if ($urutTanggal === 'tersimpan' && ! $urutanTersimpan) {
            $urutTanggal = 'terbaru';
        }
        $komponenTerurut = UrutanKolomNilai::susun($daftarKomponen);
        if ($urutTanggal === 'tersimpan') {
            $daftarKomponen = $komponenTerurut;
        }
        $komponenBisaDigeser = $komponenTerurut->whereIn('jenis_komponen', array_keys(UrutanKolomNilai::BISA_DIGESER));
        $grupUrutan = $komponenBisaDigeser->groupBy('jenis_komponen');
        $bolehAturUrutan = $komponenBisaDigeser->count() <= UrutanKolomNilai::MAKS_KOMPONEN
            && $grupUrutan->contains(fn ($grup) => $grup->count() > 1);
        $sidikUrutan = $bolehAturUrutan ? UrutanKolomNilai::sidik($komponenBisaDigeser) : null;
        $alasanTerkunci = $daftarKomponen->mapWithKeys(fn ($item) => [$item->id => $this->kolektif->alasanTerkunci($item)]);
        $komponenAsesmenKelas = $daftarKomponen->toBase()->filter(fn ($item) => $this->nilaiPengganti->asesmenKelasDapatDitampilkan($item))->keyBy('id');
        $alasanPilih = $alasanTerkunci->map(fn ($alasan, $id) => $komponenAsesmenKelas->has($id) ? null : $alasan);
        $komponenDipilih = $daftarKomponen->whereIn('id', $filter['komponen'] ?? [])
            ->reject(fn ($item) => $alasanPilih->get($item->id))->values();
        $komponenIds = $komponenDipilih->pluck('id')->all();

        $anggota = $komponenDipilih->isEmpty() ? collect() : $this->inputNilai->ambilAnggotaKelas($kelasId)
            ->where('tahun_pelajaran_id', $tahunId)->unique('siswa_id');
        $nilaiSiswa = $anggota->isEmpty() ? collect() : NilaiSiswa::query()
            ->whereIn('komponen_nilai_id', $komponenIds)->whereIn('siswa_id', $anggota->pluck('siswa_id'))
            ->get()->groupBy('siswa_id')->map(fn ($nilai) => $nilai->keyBy('komponen_nilai_id'));
        $selAsesmenKelas = $komponenAsesmenKelas->only($komponenIds)->map(function ($komponen) use ($anggota, $nilaiSiswa) {
            $konteks = $this->nilaiPengganti->konteks($komponen, $anggota);

            return [
                'ujian_cbt_id' => $konteks['ujian_cbt_id'] ?? null,
                'per_siswa' => $anggota->mapWithKeys(function ($anggotaKelas) use ($konteks, $komponen, $nilaiSiswa) {
                    $siswaId = (int) $anggotaKelas->siswa_id;
                    $nilai = $nilaiSiswa->get($siswaId)?->get($komponen->id);

                    return [$siswaId => [
                        'alasan' => $this->nilaiPengganti->alasanTerkunci($konteks, $siswaId, $nilai),
                        'status' => $this->nilaiPengganti->statusAsesmenKelas($konteks, $siswaId, $nilai),
                    ]];
                }),
            ];
        });
        $predikat = $penugasan?->mataPelajaran?->menggunakanPredikat() ?? false;
        $dipublikasikan = $penugasan?->publikasiNilaiSiswa()->where('semester', $semester)->where('dipublikasikan', true)->exists() ?? false;

        return view('input-nilai.kolektif', compact(
            'daftarTahun', 'tahunId', 'semester', 'urutTanggal', 'daftarKelas', 'kelasId', 'daftarPenugasan', 'penugasan',
            'daftarKomponen', 'alasanTerkunci', 'komponenDipilih', 'anggota', 'nilaiSiswa', 'predikat', 'dipublikasikan',
            'urutanTersimpan', 'grupUrutan', 'bolehAturUrutan', 'sidikUrutan',
            'komponenAsesmenKelas', 'alasanPilih', 'selAsesmenKelas',
        ));
    }

    public function urutan(Request $request)
    {
        $data = $request->validate([
            'guru_mata_pelajaran_id' => ['required', 'integer', 'min:1'],
            'semester' => ['required', Rule::in(['ganjil', 'genap'])],
            'sidik' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'urutan' => ['required', 'array', 'list', 'min:2', 'max:'.UrutanKolomNilai::MAKS_KOMPONEN],
            'urutan.*' => ['required', 'integer', 'min:1', 'distinct'],
            'komponen_dipilih' => ['nullable', 'array', 'list', 'max:'.InputNilaiKolektifService::MAKS_KOMPONEN],
            'komponen_dipilih.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);
        $penugasan = $this->kolektif->simpanUrutan(
            $request->user(), (int) $data['guru_mata_pelajaran_id'], $data['semester'], $data['urutan'], $data['sidik'],
        );

        return redirect()->route('input-nilai.kolektif', [
            'tahun_pelajaran_id' => $penugasan->tahun_pelajaran_id, 'kelas_id' => $penugasan->kelas_id,
            'guru_mata_pelajaran_id' => $penugasan->id, 'semester' => $data['semester'],
            'urut_tanggal' => 'tersimpan', 'komponen' => $data['komponen_dipilih'] ?? null,
        ])->with('berhasil', 'Urutan komponen berhasil disimpan.');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'guru_mata_pelajaran_id' => ['required', 'integer', 'min:1'],
            'semester' => ['required', Rule::in(['ganjil', 'genap'])],
            'perubahan' => ['required', 'array', 'list', 'min:1', 'max:5000'],
            'perubahan.*' => ['required', 'array:komponen_nilai_id,siswa_id,nilai,nilai_awal,asesmen_kelas_id,alasan_ujian_manual,alasan_ujian_manual_awal'],
            'perubahan.*.komponen_nilai_id' => ['required', 'integer', 'min:1'],
            'perubahan.*.siswa_id' => ['required', 'integer', 'min:1'],
            'perubahan.*.nilai' => ['present', 'nullable', 'string', 'max:16'],
            'perubahan.*.nilai_awal' => ['present', 'nullable', 'string', 'max:16'],
            'perubahan.*.asesmen_kelas_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'perubahan.*.alasan_ujian_manual' => ['sometimes', 'nullable', 'string', 'max:255'],
            'perubahan.*.alasan_ujian_manual_awal' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $hasil = $this->kolektif->simpan(
            $request->user(),
            (int) $data['guru_mata_pelajaran_id'],
            $data['semester'],
            $data['perubahan'],
            izinkanUjianManual: true,
        );
        $pesan = $hasil['jumlah'] === 0 ? 'Tidak ada nilai yang berubah.' : "{$hasil['jumlah']} nilai disimpan sebagai draf.";
        if ($hasil['kembali_draf']) {
            $pesan .= ' Nilai mapel ini perlu dipublikasikan ulang.';
        }

        return response()->json([...$hasil, 'message' => $pesan]);
    }

    public function export(Request $request, RekapNilaiRaporService $rekap, PenulisExcelNilaiRapor $penulis)
    {
        $data = $request->validate([
            'guru_mata_pelajaran_id' => ['required', 'integer', 'min:1'],
            'semester' => ['required', Rule::in(['ganjil', 'genap'])],
        ]);
        $penugasan = $this->inputNilai->queryGuruMataPelajaranDalamCakupan($request->user())
            ->where('aktif', true)->with(['kelas', 'mataPelajaran', 'tahunPelajaran'])
            ->findOrFail($data['guru_mata_pelajaran_id']);
        $laporan = $rekap->untukPenugasan($penugasan, $data['semester']);
        abort_if($laporan['komponenNilai']->isEmpty(), 404, 'Belum ada komponen nilai aktif yang dapat diekspor.');

        $nama = str(implode(' ', [
            'Nilai', $penugasan->mataPelajaran?->nama, $penugasan->kelas?->nama, $data['semester'], $penugasan->tahunPelajaran?->nama,
        ]))->slug()->limit(140, '')->toString().'.xlsx';
        $berkas = $penulis->buat($laporan);

        return response()->streamDownload(static function () use ($berkas) {
            echo $berkas;
        }, $nama, [
            'Content-Type' => PenulisExcelNilaiRapor::MIME,
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
