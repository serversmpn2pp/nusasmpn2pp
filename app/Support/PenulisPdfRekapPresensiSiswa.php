<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;

class PenulisPdfRekapPresensiSiswa
{
    public function buat(array $laporan): string
    {
        $pdf = new Dompdf(new Options([
            'defaultFont' => 'DejaVu Sans',
            'isFontSubsettingEnabled' => true,
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
        ]));
        $pdf->setPaper('a4');
        $pdf->loadHtml(view('laporan-absensi.rekap-sia', [
            ...$laporan,
            'waktuCetak' => now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i'),
        ])->render(), 'UTF-8');
        $pdf->render();

        $kanvas = $pdf->getCanvas();
        $kanvas->page_text(
            42,
            $kanvas->get_height() - 28,
            'NUSA | Kelas '.str($laporan['kelasDipilih']->nama)->limit(45).' | Halaman {PAGE_NUM} dari {PAGE_COUNT}',
            $pdf->getFontMetrics()->getFont('DejaVu Sans'),
            8,
            [0.29, 0.36, 0.42],
        );

        return $pdf->output();
    }
}
