<?php

namespace App\Http\Controllers;

use App\Services\Monitoring\CacheMonitoringTv;
use App\Services\Monitoring\MonitoringUjianTvService;
use App\Services\Monitoring\StatistikUjianTvService;
use Illuminate\Http\Request;

class MonitoringUjianTvController extends Controller
{
    public function index()
    {
        return view('monitoring-ujian-tv.index');
    }

    public function peringkat(Request $request, MonitoringUjianTvService $service, StatistikUjianTvService $statistik)
    {
        $pengguna = $request->user();
        abort_unless($pengguna->aktif && ! $pengguna->akunSiswa() && ! $pengguna->akunOrangTua()
            && ($pengguna->pegawai_id ? $pengguna->pegawai?->aktif : $pengguna->administrator()), 403);

        $data = $request->validate([
            'ujian_nilai' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'jadwal_id' => ['required', 'integer', 'min:1'],
            'kelas_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $kegiatan = $service->kegiatan((int) $request->attributes->get('monitor_tv')->kegiatan_ujian_cbt_id);

        return response()->json($statistik->peringkat(
            $kegiatan, $pengguna, $data['ujian_nilai'], (int) $data['jadwal_id'],
            isset($data['kelas_id']) ? (int) $data['kelas_id'] : null,
        ))->header('Cache-Control', 'private, no-store');
    }

    public function data(Request $request, MonitoringUjianTvService $service, StatistikUjianTvService $statistik)
    {
        $data = $request->validate([
            'mode' => ['nullable', 'in:aktif,statistik'],
            'jadwal_id' => ['prohibited_if:mode,aktif,statistik', 'nullable', 'integer', 'min:1'],
            'sesi_id' => ['prohibited_if:mode,aktif,statistik', 'nullable', 'integer', 'min:1'],
            'ruang_id' => ['prohibited_unless:mode,aktif', 'nullable', 'integer', 'min:1'],
            'ujian_nilai' => ['prohibited_unless:mode,statistik', 'nullable', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
        ]);
        $kegiatanId = (int) $request->attributes->get('monitor_tv')->kegiatan_ujian_cbt_id;

        if (($data['mode'] ?? null) === 'statistik') {
            return response()->json($statistik->bangun($service->kegiatan($kegiatanId), $data['ujian_nilai'] ?? null));
        }

        if (($data['mode'] ?? null) === 'aktif') {
            $kegiatan = $service->kegiatan($kegiatanId);
            [$snapshot, $rincian] = CacheMonitoringTv::ingat('ujian:aktif:'.$kegiatanId, 5, fn () => $service->bangunAktif($kegiatan));

            return response()->json([...$snapshot, 'rincian' => $rincian[$data['ruang_id'] ?? 0] ?? null]);
        }

        // Validate ownership before looking up any shared snapshot.
        [$kegiatan, $jadwal, $sesi, $pilihan] = $service->pilih($kegiatanId, $data['jadwal_id'] ?? null, $data['sesi_id'] ?? null);
        $konteks = 'ujian:'.$kegiatanId.':'.($jadwal?->id ?? 0).':'.($sesi?->id ?? 0);
        $snapshot = CacheMonitoringTv::ingat($konteks, 5, fn () => $service->bangun($kegiatan, $jadwal, $sesi));

        return response()->json([...$snapshot, ...$pilihan]);
    }
}
