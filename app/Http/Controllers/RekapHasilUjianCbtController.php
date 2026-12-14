<?php

namespace App\Http\Controllers;

use App\Models\UjianCbt;
use App\Services\Cbt\CakupanHasilUjianCbtService;
use App\Services\Cbt\FinalisasiHasilUjianTerpusatService;
use App\Services\Cbt\RekapHasilUjianCbtService;
use App\Services\Cbt\SelesaikanPengerjaanKedaluwarsaCbtService;
use App\Services\Cbt\StatistikNilaiCbtService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RekapHasilUjianCbtController extends Controller
{
    public function index(
        Request $request,
        UjianCbt $ujianCbt,
        FinalisasiHasilUjianTerpusatService $finalisasiHasil,
        SelesaikanPengerjaanKedaluwarsaCbtService $penyelesaianKedaluwarsa,
        CakupanHasilUjianCbtService $cakupanHasil,
        RekapHasilUjianCbtService $rekapHasil,
        StatistikNilaiCbtService $statistik,
    ) {
        $data = $request->validate([
            'kelas_id' => ['nullable', 'integer', 'exists:kelas,id'],
            'sesi_ujian_cbt_id' => ['nullable', 'integer', 'exists:sesi_ujian_cbt,id'],
            'status_hasil' => ['nullable', Rule::in([
                'semua',
                'tuntas',
                'belum_tuntas',
                'perlu_koreksi_otomatis',
                'perlu_koreksi_manual',
                'belum_mengikuti',
                'belum_selesai',
            ])],
        ]);

        $kelasId = isset($data['kelas_id']) ? (int) $data['kelas_id'] : null;
        $sesiUjianCbtId = isset($data['sesi_ujian_cbt_id']) ? (int) $data['sesi_ujian_cbt_id'] : null;
        $statusHasil = $data['status_hasil'] ?? 'semua';

        $kelasDapatDilihat = $cakupanHasil->kelasDapatDilihat($request->user(), $ujianCbt);
        abort_if($kelasDapatDilihat->isEmpty(), 403);

        if ($kelasId) {
            abort_unless($kelasDapatDilihat->contains(
                fn ($kelasUjian) => (int) $kelasUjian->kelas_id === $kelasId,
            ), 403);
        }

        if ($ujianCbt->ujianTerpusat()) {
            $penyelesaianKedaluwarsa->selesaikanUjian($ujianCbt);
            $finalisasiHasil->sinkronkanAlfaOtomatis($request->user(), $ujianCbt);
        }

        $dataTampilan = $rekapHasil->bangun(
            $ujianCbt,
            $kelasDapatDilihat,
            $kelasId,
            $sesiUjianCbtId,
            $statusHasil,
        );
        $dataTampilan['kelasDapatDiekspor'] = $cakupanHasil->kelasDapatDiekspor($request->user(), $ujianCbt);
        $dataTampilan['finalisasiHasil'] = $ujianCbt->ujianTerpusat()
            && $ujianCbt->jadwalUjianCbt->contains(fn ($item) => $item->kegiatanUjianCbt)
                ? $finalisasiHasil->ringkasan($request->user(), $ujianCbt)
                : null;
        $dalamJadwal = $ujianCbt->tanggal_mulai
            && $ujianCbt->tanggal_selesai
            && now()->between($ujianCbt->tanggal_mulai, $ujianCbt->tanggal_selesai, true);
        $pesertaMasihAktif = (int) data_get(
            $dataTampilan,
            'finalisasiHasil.kesiapan.peserta_masih_aktif',
            0,
        ) > 0;
        $dataTampilan['ujianSedangBerlangsung'] = ! $ujianCbt->hasil_difinalisasi_pada
            && ($dalamJadwal || $pesertaMasihAktif);

        if ($ujianCbt->asesmenKelas()) {
            return view('asesmen-kelas-cbt.hasil', $dataTampilan);
        }

        $dataTampilan['hasilTka'] = $ujianCbt->merupakanTka();
        $dataTampilan['statistikNilai'] = null;
        $jadwal = $ujianCbt->jadwalUjianCbt->whereIn('status', ['siap', 'selesai']);
        $now = now();
        if (in_array($ujianCbt->status, StatistikNilaiCbtService::STATUS_PAKET, true) && $jadwal->isNotEmpty()
            && $jadwal->every(fn ($item) => $statistik->jadwalBerakhir($item, $now))) {
            $rekap = $dataTampilan['rekapSemua'];
            $dataTampilan['statistikNilai'] = [
                'ringkasan' => $statistik->ringkas($rekap, $ujianCbt->kkm),
                'rentang' => StatistikNilaiCbtService::RENTANG,
                'peserta' => $statistik->nilaiSiap($rekap)->map(fn ($baris) => [
                    'nama' => $baris['peserta']->anggotaKelas?->siswa?->nama_lengkap ?? '-',
                    'kelas' => $baris['peserta']->kelasUjianCbt?->kelas?->nama ?? '-',
                    'nilai' => $baris['nilai'],
                    'rentang' => $statistik->rentangNilai($baris['nilai']),
                    'status' => $baris['label_status_hasil'],
                ])->all(),
            ];
        }

        return response()->view('ujian-cbt.hasil.index', $dataTampilan)->header('Cache-Control', 'private, no-store');
    }
}
