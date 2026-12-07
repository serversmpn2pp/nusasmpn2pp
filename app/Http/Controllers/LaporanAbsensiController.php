<?php

namespace App\Http\Controllers;

use App\Models\AnggotaKelas;
use App\Services\Absensi\LaporanPresensiSiswaService;
use App\Support\PenulisExcelLaporanAbsensi;
use App\Support\PenulisPdfRekapPresensiSiswa;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\HeaderUtils;

class LaporanAbsensiController extends Controller
{
    public function __construct(private readonly LaporanPresensiSiswaService $laporan) {}

    public function index(Request $request)
    {
        return view('laporan-absensi.index', $this->laporan->bangun($request));
    }

    public function show(Request $request, AnggotaKelas $anggotaKelas)
    {
        $data = $request->validate(['status_rincian' => ['nullable', Rule::in(['semua', 'hadir', 'sakit', 'izin', 'alfa', 'terlambat', 'belum_scan', 'pengecualian'])]]);
        $detail = $this->laporan->rincian($request, $anggotaKelas);
        $statusRincian = $data['status_rincian'] ?? 'semua';
        $semuaRincian = $detail['rincian'];
        $rincian = $semuaRincian->filter(fn ($baris) => match ($statusRincian) {
            'semua' => true, 'terlambat' => $baris['terlambat'], default => $baris['status'] === $statusRincian,
        })->sortByDesc('tanggal')->values();

        return response()->view('laporan-absensi.show', [
            ...$detail, 'rincian' => $rincian, 'statusRincian' => $statusRincian,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function exportExcel(Request $request, PenulisExcelLaporanAbsensi $penulis)
    {
        $laporan = $this->laporan->bangun($request);
        $lokasiBerkas = $penulis->buat($laporan);

        return response()
            ->download($lokasiBerkas, $this->laporan->namaBerkas($laporan), [
                'Content-Type' => PenulisExcelLaporanAbsensi::MIME,
            ])
            ->deleteFileAfterSend(true);
    }

    public function cetakRekapSia(Request $request, PenulisPdfRekapPresensiSiswa $penulis): Response
    {
        $laporan = $this->laporan->bangun($request, wajibKelas: true);
        $kelas = str($laporan['kelasDipilih']->nama)->slug('-');
        $namaBerkas = sprintf('rekap-presensi-sia-%s-%s-sd-%s.pdf', $kelas, $laporan['tanggalMulai'], $laporan['tanggalSelesai']);

        return response($penulis->buat($laporan), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', $namaBerkas),
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
