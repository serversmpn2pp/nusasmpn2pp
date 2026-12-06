<?php

namespace App\Http\Controllers;

use App\Services\Monitoring\CacheMonitoringTv;
use App\Services\Monitoring\MonitoringUjianTvService;
use Illuminate\Http\Request;

class MonitoringUjianTvController extends Controller
{
    public function index()
    {
        return view('monitoring-ujian-tv.index');
    }

    public function data(Request $request, MonitoringUjianTvService $service)
    {
        $data = $request->validate([
            'mode' => ['nullable', 'in:aktif'],
            'jadwal_id' => ['prohibited_if:mode,aktif', 'nullable', 'integer', 'min:1'],
            'sesi_id' => ['prohibited_if:mode,aktif', 'nullable', 'integer', 'min:1'],
            'ruang_id' => ['prohibited_unless:mode,aktif', 'nullable', 'integer', 'min:1'],
        ]);
        $kegiatanId = (int) $request->attributes->get('monitor_tv')->kegiatan_ujian_cbt_id;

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
