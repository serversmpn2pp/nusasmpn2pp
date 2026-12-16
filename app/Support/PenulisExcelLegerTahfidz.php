<?php

namespace App\Support;

use App\Models\KelompokTahfidz;
use App\Models\TahunPelajaran;
use RuntimeException;
use Throwable;
use XMLWriter;
use ZipArchive;

class PenulisExcelLegerTahfidz
{
    public const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const BARIS_HEADER = 5;

    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public function buat(KelompokTahfidz $kelompok, array $leger): string
    {
        return $this->tulis($leger, implode(' | ', [
            $kelompok->nama, 'Tahun pelajaran '.$kelompok->tahunPelajaran->nama, $kelompok->pembimbing->nama_lengkap,
        ]), perTingkat: false);
    }

    public function buatTingkat(TahunPelajaran $tahun, int $tingkat, array $leger): string
    {
        return $this->tulis($leger, 'Tingkat '.$tingkat.' | Tahun pelajaran '.$tahun->nama, perTingkat: true);
    }

    private function tulis(array $leger, string $konteks, bool $perTingkat): string
    {
        $folder = storage_path('app/exports');
        if (! is_dir($folder) && ! mkdir($folder, 0755, true) && ! is_dir($folder)) {
            throw new RuntimeException('Direktori ekspor belum dapat dibuat.');
        }
        $path = $folder.'/leger-tahfidz-'.bin2hex(random_bytes(12)).'.xlsx';
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Berkas Excel belum dapat dibuat.');
        }

        try {
            foreach ($this->paket($leger, $konteks, $perTingkat) as $nama => $isi) {
                if (! $zip->addFromString($nama, $isi)) {
                    throw new RuntimeException('Isi berkas Excel belum dapat ditulis.');
                }
            }
            if (! $zip->close()) {
                throw new RuntimeException('Berkas Excel belum dapat diselesaikan.');
            }
        } catch (Throwable $e) {
            @$zip->close();
            @unlink($path);
            throw $e;
        }

        return $path;
    }

    private function paket(array $leger, string $konteks, bool $perTingkat): array
    {
        return [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<workbook xmlns="'.self::NS.'" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<bookViews><workbookView/></bookViews><sheets><sheet name="Leger Tahfidz" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => $this->gaya(),
            'xl/worksheets/sheet1.xml' => $this->lembar($leger, $konteks, $perTingkat),
        ];
    }

    private function lembar(array $leger, string $konteks, bool $perTingkat): string
    {
        $surah = $leger['surah'];
        $header = [
            $perTingkat ? 'Peringkat' : 'No.', 'Nama siswa', 'Kelas', ...($perTingkat ? ['Kelompok Tahfidz'] : []),
            'Target surah', 'Nilai akhir', 'Predikat / status', 'Mode target', 'Tanggal rapor', ...$surah->pluck('nama')->all(),
        ];
        $kolomAkhir = $this->kolom(count($header));
        $barisAkhir = self::BARIS_HEADER + $leger['baris']->count();
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8', 'yes');
        $xml->startElement('worksheet');
        $xml->writeAttribute('xmlns', self::NS);
        $xml->startElement('dimension');
        $xml->writeAttribute('ref', 'A1:'.$kolomAkhir.$barisAkhir);
        $xml->endElement();
        $xml->writeRaw('<sheetViews><sheetView showGridLines="0" workbookViewId="0">'
            .'<pane xSplit="2" ySplit="'.self::BARIS_HEADER.'" topLeftCell="C'.(self::BARIS_HEADER + 1).'" activePane="bottomRight" state="frozen"/>'
            .'</sheetView></sheetViews><sheetFormatPr defaultRowHeight="18"/>');
        $xml->startElement('cols');
        $lebarKolom = [$perTingkat ? 12 : 6, 36, 15, ...($perTingkat ? [27] : []), 14, 14, 24, 14, 16, ...array_fill(0, $surah->count(), 15)];
        foreach ($lebarKolom as $i => $lebar) {
            $xml->startElement('col');
            $xml->writeAttribute('min', (string) ($i + 1));
            $xml->writeAttribute('max', (string) ($i + 1));
            $xml->writeAttribute('width', (string) $lebar);
            $xml->writeAttribute('customWidth', '1');
            $xml->endElement();
        }
        $xml->endElement();
        $xml->startElement('sheetData');
        $this->baris($xml, 1, ['Leger Nilai Tahfidz'], 1, tinggi: 25);
        $this->baris($xml, 2, [$konteks]);
        $this->baris($xml, 3, [($perTingkat ? 'Nilai akhir yang sama berbagi peringkat. ' : '')
            .'Hijau: surah masuk rapor. Sel nilai kosong: belum ada setoran dalam cakupan rapor.']);
        $this->baris($xml, self::BARIS_HEADER, $header, 2, tinggi: 31);
        foreach ($leger['baris'] as $i => $item) {
            $target = $item['target'];
            $nilai = [
                $perTingkat ? $item['peringkat'] : $i + 1, $item['anggota']->siswa->nama_lengkap, $item['kelas']?->nama,
                ...($perTingkat ? [$item['anggota']->kelompok->nama] : []), $target?->target,
                $item['nilai_akhir'], $item['label_hasil'], $target ? ($target->mode === 'tetap' ? 'Tetap' : 'Bebas') : null,
                $target?->tanggal_rapor->toDateString(),
            ];
            $gaya = [($perTingkat ? 5 : 4) => 5];
            foreach ($surah as $dataSurah) {
                $setoran = $item['setoran_terbaik']->get($dataSurah->nomor);
                $gaya[count($nilai)] = $item['surah_rapor']->has($dataSurah->nomor) ? 4 : 3;
                $nilai[] = $setoran ? (float) $setoran->nilai : null;
            }
            $this->baris($xml, self::BARIS_HEADER + $i + 1, $nilai, gayaKolom: $gaya);
        }
        $xml->endElement();
        $xml->startElement('autoFilter');
        $xml->writeAttribute('ref', 'A'.self::BARIS_HEADER.':'.$kolomAkhir.$barisAkhir);
        $xml->endElement();
        $xml->startElement('mergeCells');
        $xml->writeAttribute('count', '3');
        foreach ([1, 2, 3] as $baris) {
            $xml->startElement('mergeCell');
            $xml->writeAttribute('ref', 'A'.$baris.':'.$kolomAkhir.$baris);
            $xml->endElement();
        }
        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    private function baris(XMLWriter $xml, int $baris, array $nilai, int $gaya = 0, array $gayaKolom = [], ?int $tinggi = null): void
    {
        $xml->startElement('row');
        $xml->writeAttribute('r', (string) $baris);
        if ($tinggi !== null) {
            $xml->writeAttribute('ht', (string) $tinggi);
            $xml->writeAttribute('customHeight', '1');
        }
        foreach ($nilai as $i => $isi) {
            $xml->startElement('c');
            $xml->writeAttribute('r', $this->kolom($i + 1).$baris);
            $xml->writeAttribute('s', (string) ($gayaKolom[$i] ?? $gaya));
            if (is_int($isi) || is_float($isi)) {
                $xml->writeElement('v', (string) $isi);
            } elseif ($isi !== null) {
                // Keep names and other input literal, even if they start with an equals sign.
                $xml->writeAttribute('t', 'inlineStr');
                $xml->startElement('is');
                $xml->startElement('t');
                $xml->writeAttribute('xml:space', 'preserve');
                $xml->text(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $isi) ?? '');
                $xml->endElement();
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endElement();
    }

    private function kolom(int $nomor): string
    {
        $huruf = '';
        while ($nomor > 0) {
            $huruf = chr(65 + ($nomor - 1) % 26).$huruf;
            $nomor = intdiv($nomor - 1, 26);
        }

        return $huruf;
    }

    private function gaya(): string
    {
        return <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
                <fonts count="4">
                    <font><sz val="10"/><color rgb="FF183247"/><name val="Calibri"/></font>
                    <font><b/><sz val="14"/><color rgb="FF15477A"/><name val="Calibri"/></font>
                    <font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
                    <font><b/><sz val="10"/><color rgb="FF0B5D56"/><name val="Calibri"/></font>
                </fonts>
                <fills count="4">
                    <fill><patternFill patternType="none"/></fill>
                    <fill><patternFill patternType="gray125"/></fill>
                    <fill><patternFill patternType="solid"><fgColor rgb="FF15477A"/><bgColor indexed="64"/></patternFill></fill>
                    <fill><patternFill patternType="solid"><fgColor rgb="FFE5F3EF"/><bgColor indexed="64"/></patternFill></fill>
                </fills>
                <borders count="2">
                    <border><left/><right/><top/><bottom/><diagonal/></border>
                    <border><left/><right/><top/><bottom style="thin"><color rgb="FFD5E1ED"/></bottom><diagonal/></border>
                </borders>
                <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
                <cellXfs count="6">
                    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
                    <xf numFmtId="0" fontId="1" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
                    <xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>
                    <xf numFmtId="2" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
                    <xf numFmtId="2" fontId="3" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
                    <xf numFmtId="2" fontId="3" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
                </cellXfs>
                <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
            </styleSheet>
            XML;
    }
}
