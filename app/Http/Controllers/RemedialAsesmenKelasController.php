<?php

namespace App\Http\Controllers;

use App\Models\KomponenNilai;
use App\Models\RiwayatRemedialAsesmenKelas;
use App\Services\Nilai\InputNilaiService;
use App\Services\Nilai\NilaiPenggantiCbtService;
use App\Services\Nilai\RemedialAsesmenKelasService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RemedialAsesmenKelasController extends Controller
{
    private const ATURAN_SIDIK = ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'];

    private const ATURAN_ALASAN = ['required', 'string', 'max:500'];

    public function __construct(
        private readonly InputNilaiService $inputNilai,
        private readonly NilaiPenggantiCbtService $kebijakanCbt,
        private readonly RemedialAsesmenKelasService $remedial,
    ) {}

    public function index(Request $request, KomponenNilai $komponenNilai)
    {
        $data = $request->validate(['anggota_id' => ['nullable', 'integer', 'min:1']]);
        $komponen = $this->inputNilai->ambilKomponenDalamCakupan($request->user(), $komponenNilai->id);
        abort_unless($komponen->guruMataPelajaran?->aktif, 404);
        $konteks = $this->kebijakanCbt->acuanAsesmenKelas($komponen);
        abort_unless($konteks !== null, 404);
        $baris = $this->remedial->daftar($komponen, $konteks);
        $dipilih = null;
        $riwayat = null;
        if (isset($data['anggota_id'])) {
            $dipilih = $baris->firstWhere('anggota.id', (int) $data['anggota_id']);
            abort_unless($dipilih, 404);
            $riwayat = RiwayatRemedialAsesmenKelas::query()->with('dicatatOleh:id,nama')
                ->where('komponen_nilai_id', $komponen->id)->where('siswa_id', $dipilih['anggota']->siswa_id)
                ->orderByDesc('id')->paginate(10)->withQueryString()->fragment('riwayat-remedial');
        }

        return response()->view('input-nilai.remedial-asesmen-kelas', compact('komponen', 'konteks', 'baris', 'dipilih', 'riwayat'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, KomponenNilai $komponenNilai)
    {
        if (is_array($siswa = $request->input('siswa'))) {
            $request->merge(['siswa' => array_map(function ($row) {
                if (is_array($row) && array_key_exists('nilai_remedial', $row)) {
                    $row['nilai_remedial'] = $this->inputNilai->normalisasiNilaiMasukan([$row['nilai_remedial']])[0];
                }

                return $row;
            }, $siswa)]);
        }
        $data = $request->validate([
            'siswa' => ['required', 'array', 'min:1', 'max:250'],
            'siswa.*' => ['required', 'array:nilai_remedial,sidik'],
            'siswa.*.nilai_remedial' => ['present', ...$this->inputNilai->aturanIsiNilai(false)],
            'siswa.*.sidik' => self::ATURAN_SIDIK,
            'tanggal_remedial' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'alasan' => self::ATURAN_ALASAN,
        ], [
            'siswa.*.nilai_remedial.numeric' => 'Nilai remedial harus berupa angka.',
            'siswa.*.nilai_remedial.regex' => 'Nilai remedial maksimal dua angka desimal.',
            'siswa.*.nilai_remedial.min' => 'Nilai remedial minimal 0.',
            'siswa.*.nilai_remedial.max' => 'Nilai remedial maksimal 100.',
            'tanggal_remedial.before_or_equal' => 'Tanggal remedial tidak boleh di masa depan.',
            'alasan.required' => 'Isi alasan pencatatan remedial.',
        ]);
        $perSiswa = [];
        foreach ($data['siswa'] as $id => $row) {
            if (! is_int($id) || $id < 1) {
                throw ValidationException::withMessages(['remedial' => 'Identitas siswa tidak valid. Muat ulang halaman.']);
            }
            if ($row['nilai_remedial'] !== null && $row['nilai_remedial'] !== '') {
                $perSiswa[$id] = $row;
            }
        }
        $hasil = $this->remedial->simpanKolektif($request->user(), $komponenNilai->id, $perSiswa, $data['tanggal_remedial'], $data['alasan']);
        $pesan = "Remedial dicatat untuk {$hasil['jumlah']} siswa. {$hasil['jumlah_berubah']} nilai yang dipakai berubah.";

        return redirect()->route('input-nilai.remedial-asesmen-kelas.index', $komponenNilai)->with('berhasil', $this->pesanPublikasi($pesan, $hasil));
    }

    public function batalkan(Request $request, KomponenNilai $komponenNilai, string $anggotaId)
    {
        $data = $request->validate(['sidik' => self::ATURAN_SIDIK, 'alasan' => self::ATURAN_ALASAN], [
            'alasan.required' => 'Isi alasan pembatalan remedial.',
        ]);
        $hasil = $this->remedial->batalkan($request->user(), $komponenNilai->id, (int) $anggotaId, $data['sidik'], $data['alasan']);

        return redirect()->route('input-nilai.remedial-asesmen-kelas.index', [$komponenNilai, 'anggota_id' => $anggotaId])
            ->with('berhasil', $this->pesanPublikasi('Remedial dibatalkan. Nilai CBT asli kembali digunakan.', $hasil));
    }

    private function pesanPublikasi(string $pesan, array $hasil): string
    {
        return $pesan.($hasil['kembali_draf'] ? ' Nilai mapel kembali menjadi draf dan perlu dipublikasikan ulang.' : '');
    }
}
