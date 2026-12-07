<?php

namespace App\Http\Controllers;

use App\Models\KelompokTahfidz;
use App\Models\PerpindahanTahfidz;
use App\Models\TahunPelajaran;
use App\Services\Tahfidz\AksesTahfidz;
use App\Services\Tahfidz\KelompokTahfidzService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PerpindahanTahfidzController extends Controller
{
    public function __construct(private readonly AksesTahfidz $akses, private readonly KelompokTahfidzService $layanan) {}

    public function index(Request $request)
    {
        abort_unless($this->akses->pindah($request->user()), 403);
        $filter = $request->validate([
            'tahun' => ['nullable', 'integer', 'exists:tahun_pelajaran,id'],
            'mode' => ['nullable', Rule::in(['pindah', 'tukar'])],
            'kelompok_asal_id' => ['nullable', 'integer', 'min:1'],
            'kelompok_tujuan_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $tahun = TahunPelajaran::orderByDesc('aktif')->orderByDesc('tanggal_mulai')->orderByDesc('id')->get(['id', 'nama']);
        $tahunId = isset($filter['tahun']) ? (int) $filter['tahun'] : $tahun->first()?->id;
        $mode = $filter['mode'] ?? 'pindah';
        $kelompok = KelompokTahfidz::where('tahun_pelajaran_id', $tahunId)->where('aktif', true)
            ->with('pembimbing:id,nama_lengkap')->orderBy('nama')->orderBy('id')->get()->keyBy('id');
        $asal = $kelompok->get((int) ($filter['kelompok_asal_id'] ?? 0));
        $tujuan = $kelompok->get((int) ($filter['kelompok_tujuan_id'] ?? 0));
        $duaKelompok = $asal && $tujuan && ! $asal->is($tujuan);
        $anggotaAsal = $duaKelompok ? $this->layanan->calonPindah($asal) : collect();
        $anggotaTujuan = $duaKelompok && $mode === 'tukar' ? $this->layanan->calonPindah($tujuan) : collect();
        $riwayat = PerpindahanTahfidz::where('tahun_pelajaran_id', $tahunId)
            ->with(['kelompokAsal:id,nama', 'kelompokTujuan:id,nama', 'siswa:id,nama_lengkap', 'siswaPenukar:id,nama_lengkap'])
            ->latest('id')->paginate(15, ['*'], 'riwayat')->withQueryString();

        return response()->view('tahfidz.perpindahan', compact(
            'tahun', 'tahunId', 'mode', 'kelompok', 'asal', 'tujuan', 'duaKelompok', 'anggotaAsal', 'anggotaTujuan', 'riwayat',
        ))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        abort_unless($this->akses->pindah($request->user()), 403);
        $data = $request->validate([
            'tahun' => ['required', 'integer', 'exists:tahun_pelajaran,id'],
            'mode' => ['required', Rule::in(['pindah', 'tukar'])],
            'kelompok_asal_id' => ['required', 'integer', 'min:1'],
            'kelompok_tujuan_id' => ['required', 'integer', 'min:1', 'different:kelompok_asal_id'],
            'versi_asal' => ['required', 'integer', 'min:1'],
            'versi_tujuan' => ['required', 'integer', 'min:1'],
            'siswa_id' => ['required', 'integer', 'min:1'],
            'siswa_penukar_id' => ['required_if:mode,tukar', 'prohibited_unless:mode,tukar', 'nullable', 'integer', 'min:1', 'different:siswa_id'],
            'alasan' => ['nullable', 'string', 'max:500'],
        ], [
            'kelompok_tujuan_id.different' => 'Kelompok tujuan harus berbeda dari kelompok asal.',
            'siswa_id.required' => 'Pilih siswa dari kelompok asal.',
            'siswa_penukar_id.required_if' => 'Pilih siswa dari kelompok tujuan untuk ditukar.',
            'siswa_penukar_id.different' => 'Pilih dua siswa yang berbeda.',
        ]);
        $this->layanan->pindahkan($request->user(), $data);

        return redirect()->route('tahfidz.perpindahan.index', [
            'tahun' => $data['tahun'], 'mode' => $data['mode'],
            'kelompok_asal_id' => $data['kelompok_asal_id'], 'kelompok_tujuan_id' => $data['kelompok_tujuan_id'],
        ])->with('berhasil', $data['mode'] === 'tukar'
            ? 'Kedua siswa berhasil ditukar. Riwayat setoran tetap tersimpan.'
            : 'Siswa berhasil dipindahkan. Riwayat setoran tetap tersimpan.');
    }
}
