<?php

namespace App\Support;

use DOMElement;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Frame;
use Dompdf\Options;
use RuntimeException;

class PenulisPdfRekapPoinKelas
{
    private const MARGIN_SAMPING = 38;

    public function buat(array $data): string
    {
        $folderLogo = public_path('images/kartu-pelajar');
        $pdf = new Dompdf(new Options([
            'defaultFont' => 'DejaVu Sans',
            'isFontSubsettingEnabled' => true,
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'chroot' => [$folderLogo],
        ]));
        $pdf->setPaper('a4', 'portrait');
        $pdf->setBasePath($folderLogo);

        $awal = [];
        // Use the rendered page breaks, so wrapped table rows cannot shift a student's footer.
        $pdf->setCallbacks([['event' => 'begin_frame', 'f' => static function (Frame $frame, Canvas $kanvas) use (&$awal): void {
            $node = $frame->get_node();
            if ($node instanceof DOMElement && $node->hasAttribute('data-awal-anggota')) {
                $awal[(int) $node->getAttribute('data-awal-anggota')] ??= $kanvas->get_page_number();
            }
        }]]);
        $pdf->loadHtml(view('dokumen-poin-siswa.kelas-pdf', $data + [
            'marginSamping' => self::MARGIN_SAMPING,
        ])->render(), 'UTF-8');
        $pdf->render();

        $kanvas = $pdf->getCanvas();
        $laporan = $data['laporan']->values();
        $halamanAwal = array_values($awal);
        if (array_keys($awal) !== $laporan->pluck('anggota.id')->map(fn ($id) => (int) $id)->all()
            || ($halamanAwal[0] ?? null) !== 1 || count(array_unique($halamanAwal)) !== $laporan->count()) {
            throw new RuntimeException('Pemisah halaman laporan poin per siswa tidak lengkap.');
        }

        $halamanAwal[] = $kanvas->get_page_count() + 1;
        $kelas = $data['kelasDipilih']->nama;
        $indeksSiswa = 0;
        $kanvas->page_script(function (int $halaman, int $_jumlah, Canvas $kanvas, FontMetrics $font) use ($laporan, $kelas, $halamanAwal, &$indeksSiswa): void {
            if ($halaman >= $halamanAwal[$indeksSiswa + 1]) {
                $indeksSiswa++;
            }

            $anggota = $laporan[$indeksSiswa]['anggota'];
            $nomor = $halaman - $halamanAwal[$indeksSiswa] + 1;
            $jumlahHalamanSiswa = $halamanAwal[$indeksSiswa + 1] - $halamanAwal[$indeksSiswa];
            $this->footer($kanvas, $font, $anggota->siswa->nama_lengkap, $kelas, $anggota->nomor_absen, $nomor, $jumlahHalamanSiswa);
        });

        return $pdf->output();
    }

    private function footer(Canvas $kanvas, FontMetrics $font, string $nama, string $kelas, ?int $absen, int $nomor, int $jumlah): void
    {
        $kiri = self::MARGIN_SAMPING;
        $kanan = $kanvas->get_width() - $kiri;
        $bawah = $kanvas->get_height();
        $normal = $font->getFont('DejaVu Sans');
        $tebal = $font->getFont('DejaVu Sans', 'bold');
        $warna = [0.24, 0.32, 0.38];
        $info = 'Kelas '.$kelas.($absen ? ' | No. absen '.$absen : '');
        $halaman = "Halaman {$nomor} dari {$jumlah}";

        $kanvas->line($kiri, $bawah - 41, $kanan, $bawah - 41, [0.78, 0.83, 0.86], 0.55);
        $kanvas->text($kiri, $bawah - 35, $this->sesuaikanLebar($nama, $font, $tebal, 8.5, $kanan - $kiri), $tebal, 8.5, $warna);
        $xHalaman = $kanan - $font->getTextWidth($halaman, $normal, 8);
        $kanvas->text($kiri, $bawah - 23, $this->sesuaikanLebar($info, $font, $normal, 8, $xHalaman - $kiri - 12), $normal, 8, $warna);
        $kanvas->text($xHalaman, $bawah - 23, $halaman, $normal, 8, $warna);
    }

    private function sesuaikanLebar(string $teks, FontMetrics $font, string $keluarga, float $ukuran, float $lebar): string
    {
        if ($font->getTextWidth($teks, $keluarga, $ukuran) <= $lebar) {
            return $teks;
        }

        while ($teks !== '' && $font->getTextWidth($teks.'...', $keluarga, $ukuran) > $lebar) {
            $teks = mb_substr($teks, 0, -1);
        }

        return rtrim($teks).'...';
    }
}
