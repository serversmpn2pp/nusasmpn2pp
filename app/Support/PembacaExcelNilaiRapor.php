<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;
use RuntimeException;
use ZipArchive;

class PembacaExcelNilaiRapor
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const RELASI_DOKUMEN = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const RELASI_PAKET = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private const MAKS_XML = 4 * 1024 * 1024;

    private const PESAN_TEMPLATE = 'File ini bukan hasil ekspor nilai NUSA yang dapat diimpor. Unduh ulang Excel dari halaman Input Nilai.';

    public function baca(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Berkas Excel tidak dapat dibuka. Gunakan file .xlsx dari NUSA.');
        }

        try {
            $lokasi = $this->lokasiLembar($zip);
            $teks = $this->teksBersama($zip);
            $metadata = $this->bacaMetadata($this->baris($zip, $lokasi[FormatExcelNilai::LEMBAR_METADATA], $teks));

            return ['metadata' => $metadata, 'baris' => $this->baris($zip, $lokasi[FormatExcelNilai::LEMBAR_NILAI], $teks)];
        } finally {
            $zip->close();
        }
    }

    private function lokasiLembar(ZipArchive $zip): array
    {
        $workbook = $this->bacaXml($zip, 'xl/workbook.xml');
        $relasi = $this->bacaXml($zip, 'xl/_rels/workbook.xml.rels');
        $target = [];
        foreach ($relasi->getElementsByTagNameNS(self::RELASI_PAKET, 'Relationship') as $item) {
            if ($item->getAttribute('Type') === self::RELASI_DOKUMEN.'/worksheet' && $item->getAttribute('TargetMode') !== 'External') {
                $path = $item->getAttribute('Target');
                $path = str_starts_with($path, '/') ? substr($path, 1) : 'xl/'.$path;
                if (preg_match('~\Axl/worksheets/[a-zA-Z0-9_-]+\.xml\z~', $path)) {
                    $target[$item->getAttribute('Id')] = $path;
                }
            }
        }

        $lembar = [];
        foreach ($workbook->getElementsByTagNameNS(self::NS, 'sheet') as $item) {
            $nama = $item->getAttribute('name');
            if (in_array($nama, [FormatExcelNilai::LEMBAR_NILAI, FormatExcelNilai::LEMBAR_METADATA], true)) {
                $lembar[$nama] = $target[$item->getAttributeNS(self::RELASI_DOKUMEN, 'id')] ?? null;
            }
        }
        if (! isset($lembar[FormatExcelNilai::LEMBAR_NILAI], $lembar[FormatExcelNilai::LEMBAR_METADATA])) {
            throw new RuntimeException(self::PESAN_TEMPLATE);
        }

        return $lembar;
    }

    private function bacaXml(ZipArchive $zip, string $path): DOMDocument
    {
        // Only bounded, internal workbook parts are read; nothing is extracted or evaluated.
        $size = $zip->statName($path)['size'] ?? 0;
        if ($size < 1 || $size > self::MAKS_XML) {
            throw new RuntimeException('Isi workbook tidak lengkap atau terlalu besar untuk diimpor.');
        }
        $isi = $zip->getFromName($path, self::MAKS_XML + 1);
        $dokumen = new DOMDocument;
        if ($isi === false || $isi === '' || strlen($isi) > self::MAKS_XML
            || ! $dokumen->loadXML($isi, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $dokumen->doctype) {
            throw new RuntimeException('Struktur workbook Excel tidak valid.');
        }

        return $dokumen;
    }

    private function teksBersama(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }
        $doc = $this->bacaXml($zip, 'xl/sharedStrings.xml');
        $xpath = $this->xpath($doc);
        $teks = [];
        foreach ($xpath->query('/x:sst/x:si') as $item) {
            $teks[] = $this->teksSel($xpath, $item);
        }

        return $teks;
    }

    private function baris(ZipArchive $zip, string $path, array $teksBersama): array
    {
        $doc = $this->bacaXml($zip, $path);
        $xpath = $this->xpath($doc);
        $hasil = [];
        $jumlahSel = 0;
        foreach ($xpath->query('/x:worksheet/x:sheetData/x:row') as $baris) {
            $ref = $baris->getAttribute('r');
            if (! preg_match('/\A[1-9][0-9]{0,6}\z/', $ref) || $ref > 1048576 || isset($hasil[$ref])) {
                throw new RuntimeException('Susunan baris Excel tidak valid.');
            }
            $hasil[$ref] = [];
            if (count($hasil) > 1200) {
                throw new RuntimeException('Terlalu banyak baris dalam file Excel.');
            }
            foreach ($xpath->query('x:c', $baris) as $sel) {
                if (++$jumlahSel > 100000 || ! preg_match('/\A([A-Z]{1,3})'.$ref.'\z/', $sel->getAttribute('r'), $cocok)
                    || isset($hasil[$ref][$cocok[1]])) {
                    throw new RuntimeException('Susunan sel Excel tidak valid atau terlalu besar.');
                }
                $tipe = $sel->getAttribute('t');
                $nilai = $xpath->evaluate('string(x:v)', $sel);
                $literal = ! $xpath->evaluate('boolean(x:f)', $sel) && in_array($tipe, ['', 'n', 's', 'inlineStr', 'str'], true);
                if ($tipe === 'inlineStr') {
                    $inline = $xpath->query('x:is', $sel)->item(0);
                    $nilai = $inline ? $this->teksSel($xpath, $inline) : '';
                } elseif ($tipe === 's') {
                    $literal = $literal && strlen($nilai) <= 9 && ctype_digit($nilai) && isset($teksBersama[(int) $nilai]);
                    $nilai = $literal ? $teksBersama[(int) $nilai] : '';
                } elseif ($literal && ($tipe === '' || $tipe === 'n') && is_numeric($nilai)) {
                    // Excel can serialize a two-decimal number with floating-point noise.
                    $angka = (float) $nilai;
                    $duaDesimal = round($angka, 2);
                    if ($duaDesimal >= 0 && $duaDesimal <= 100 && abs($angka - $duaDesimal) < 1e-10) {
                        $nilai = rtrim(rtrim(number_format($duaDesimal, 2, '.', ''), '0'), '.');
                    }
                }
                $hasil[$ref][$cocok[1]] = ['nilai' => trim($nilai), 'literal' => $literal];
            }
        }

        return $hasil;
    }

    private function bacaMetadata(array $baris): array
    {
        if (($baris[1]['A'] ?? null) !== ['nilai' => FormatExcelNilai::VERSI, 'literal' => true]) {
            throw new RuntimeException(self::PESAN_TEMPLATE);
        }
        unset($baris[1]);
        ksort($baris, SORT_NUMERIC);
        $enkode = '';
        foreach ($baris as $item) {
            if (! ($item['A']['literal'] ?? false)) {
                throw new RuntimeException(self::PESAN_TEMPLATE);
            }
            $enkode .= $item['A']['nilai'];
        }

        try {
            $metadata = json_decode(Crypt::decryptString($enkode), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw new RuntimeException(self::PESAN_TEMPLATE);
        }
        if (! is_array($metadata) || ($metadata['versi'] ?? null) !== FormatExcelNilai::VERSI) {
            throw new RuntimeException(self::PESAN_TEMPLATE);
        }

        return $metadata;
    }

    private function xpath(DOMDocument $doc): DOMXPath
    {
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('x', self::NS);

        return $xpath;
    }

    private function teksSel(DOMXPath $xpath, DOMElement $elemen): string
    {
        $teks = '';
        foreach ($xpath->query('x:t | x:r/x:t', $elemen) as $bagian) {
            $teks .= $bagian->textContent;
        }

        return $teks;
    }
}
