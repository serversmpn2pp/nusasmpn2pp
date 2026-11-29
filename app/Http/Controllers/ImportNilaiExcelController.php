<?php

namespace App\Http\Controllers;

use App\Models\GuruMataPelajaran;
use App\Services\Nilai\ImportNilaiExcelService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

class ImportNilaiExcelController extends Controller
{
    private const SESI = 'impor_nilai_excel';

    public function __construct(private readonly ImportNilaiExcelService $impor) {}

    public function create(Request $request)
    {
        $data = $request->validate($this->aturanCakupan());
        $penugasan = $this->impor->penugasan($request->user(), (int) $data['guru_mata_pelajaran_id']);
        $semester = $data['semester'];
        $kembali = $this->parameterKolektif($penugasan, $semester);

        return view('input-nilai.impor', compact('penugasan', 'semester', 'kembali'));
    }

    public function unggah(Request $request)
    {
        $data = $request->validate([
            ...$this->aturanCakupan(),
            'berkas_excel' => ['required', 'file', 'extensions:xlsx', 'mimes:xlsx', 'max:5120'],
        ], [
            'berkas_excel.required' => 'Pilih file Excel nilai.',
            'berkas_excel.extensions' => 'File nilai harus berformat .xlsx.',
            'berkas_excel.mimes' => 'File nilai harus berformat .xlsx.',
            'berkas_excel.max' => 'Ukuran file nilai maksimal 5 MB.',
        ]);
        $penugasan = $this->impor->penugasan($request->user(), (int) $data['guru_mata_pelajaran_id']);
        $berkas = $data['berkas_excel'];

        try {
            $pratinjau = $this->impor->tinjau($penugasan, $data['semester'], $berkas->getPathname());
        } catch (RuntimeException $exception) {
            return back()->withErrors(['berkas_excel' => $exception->getMessage()]);
        }

        $token = Str::random(40);
        $request->session()->put(self::SESI, [
            ...$pratinjau,
            'token' => $token,
            'pengguna_id' => $request->user()->id,
            'berlaku_sampai' => now()->addMinutes(30)->timestamp,
            'nama_berkas' => Str::limit($berkas->getClientOriginalName(), 120),
        ]);

        return redirect()->route('input-nilai.impor.pratinjau', $token);
    }

    public function pratinjau(Request $request, string $token)
    {
        $pratinjau = $this->ambilPratinjau($request, $token);
        if (! $pratinjau) {
            return $this->pratinjauHabis();
        }

        $penugasan = $this->impor->penugasan($request->user(), $pratinjau['cakupan']['penugasan']);
        $semester = $pratinjau['cakupan']['semester'];
        $baru = collect($pratinjau['perubahan'])->whereNull('nilai_awal')->count();
        $total = count($pratinjau['perubahan']);
        $halaman = max(1, min((int) $request->query('page', 1), (int) ceil($total / 75)));
        $perubahan = new LengthAwarePaginator(array_slice($pratinjau['perubahan'], ($halaman - 1) * 75, 75), $total, 75, $halaman, ['path' => $request->url()]);

        return response()->view('input-nilai.impor-pratinjau', compact('penugasan', 'semester', 'pratinjau', 'token', 'baru', 'perubahan'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function konfirmasi(Request $request, string $token)
    {
        $pratinjau = $this->ambilPratinjau($request, $token);
        if (! $pratinjau) {
            return $this->pratinjauHabis();
        }

        $hasil = $this->impor->simpan($request->user(), $pratinjau);
        $request->session()->forget(self::SESI);
        $cakupan = $pratinjau['cakupan'];
        $pesan = "{$hasil['jumlah']} nilai dari Excel disimpan sebagai draf.";
        if ($hasil['kembali_draf']) {
            $pesan .= ' Nilai mapel ini perlu dipublikasikan ulang.';
        }

        return redirect()->route('input-nilai.kolektif', [
            'tahun_pelajaran_id' => $cakupan['tahun'],
            'kelas_id' => $cakupan['kelas'],
            'guru_mata_pelajaran_id' => $cakupan['penugasan'],
            'semester' => $cakupan['semester'],
            'komponen' => array_keys($pratinjau['komponenDiubah']),
        ])->with('berhasil', $pesan);
    }

    private function aturanCakupan(): array
    {
        return [
            'guru_mata_pelajaran_id' => ['required', 'integer', 'min:1'],
            'semester' => ['required', Rule::in(['ganjil', 'genap'])],
        ];
    }

    private function parameterKolektif(GuruMataPelajaran $penugasan, string $semester): array
    {
        return [
            'guru_mata_pelajaran_id' => $penugasan->id,
            'kelas_id' => $penugasan->kelas_id,
            'tahun_pelajaran_id' => $penugasan->tahun_pelajaran_id,
            'semester' => $semester,
        ];
    }

    private function ambilPratinjau(Request $request, string $token): ?array
    {
        $data = $request->session()->get(self::SESI);
        if (! $data || $data['token'] !== $token || $data['pengguna_id'] !== $request->user()->id) {
            return null;
        }
        if (now()->timestamp >= $data['berlaku_sampai']) {
            $request->session()->forget(self::SESI);

            return null;
        }

        return $data;
    }

    private function pratinjauHabis()
    {
        return redirect()->route('input-nilai.kolektif')
            ->withErrors(['berkas_excel' => 'Pratinjau impor tidak tersedia atau sudah kedaluwarsa. Unggah ulang file Excel.']);
    }
}
