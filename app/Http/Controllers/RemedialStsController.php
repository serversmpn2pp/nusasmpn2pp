<?php

namespace App\Http\Controllers;

use App\Models\KomponenNilai;
use App\Models\RiwayatRemedialSts;
use App\Services\Nilai\InputNilaiService;
use App\Services\Nilai\RemedialStsService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RemedialStsController extends Controller
{
    private const ATURAN_SIDIK = ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'];

    private const ATURAN_TANGGAL = ['required', 'date_format:Y-m-d', 'before_or_equal:today'];

    public function __construct(private readonly InputNilaiService $inputNilai, private readonly RemedialStsService $remedial) {}

    public function index(Request $request, KomponenNilai $komponenNilai)
    {
        $data = $request->validate([
            'anggota_id' => ['nullable', 'integer', 'min:1'],
            'mode' => ['nullable', Rule::in(['per-siswa', 'kolektif'])],
        ]);
        $kolektif = ($data['mode'] ?? null) === 'kolektif';
        $komponen = $this->inputNilai->ambilKomponenDalamCakupan($request->user(), $komponenNilai->id);
        $konteks = $this->remedial->konteks($komponen);
        abort_unless($konteks !== null, 404);
        $baris = isset($konteks['tautan'])
            ? $this->remedial->daftar($komponen, $konteks, denganSidik: $kolektif || isset($data['anggota_id']))
            : collect();
        $dipilih = null;
        $riwayat = null;
        $terakhir = null;
        $sidik = null;
        $tanggalAwal = null;
        if (! $kolektif && isset($konteks['tautan'], $data['anggota_id'])) {
            $dipilih = $baris->firstWhere('anggota.id', (int) $data['anggota_id']);
            abort_unless($dipilih, 404);
            if ($dipilih['boleh']) {
                $query = RiwayatRemedialSts::query()->where('komponen_nilai_id', $komponen->id)
                    ->where('siswa_id', $dipilih['anggota']->siswa_id)->orderByDesc('id');
                $terakhir = (clone $query)->where('nilai_siswa_id', $dipilih['nilai']->id)->first();
                $riwayat = $query->with('dicatatOleh:id,nama')->paginate(10)->withQueryString()->fragment('riwayat-remedial');
                $sidik = $dipilih['sidik'];
                $tanggalAwal = $dipilih['tanggal_awal'];
            }
        }

        return response()->view('input-nilai.remedial-sts', compact('komponen', 'konteks', 'baris', 'dipilih', 'riwayat', 'terakhir', 'sidik', 'tanggalAwal', 'kolektif'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, KomponenNilai $komponenNilai, string $anggotaId)
    {
        $request->merge(['nilai_remedial' => $this->inputNilai->normalisasiNilaiMasukan([$request->input('nilai_remedial')])[0]]);
        $data = $request->validate([
            'aksi' => ['required', Rule::in(['simpan', 'batalkan'])],
            'sidik' => self::ATURAN_SIDIK,
            'nilai_remedial' => ['exclude_if:aksi,batalkan', 'required', ...$this->inputNilai->aturanIsiNilai(false)],
            'tanggal_remedial' => ['exclude_if:aksi,batalkan', ...self::ATURAN_TANGGAL],
            'alasan' => ['required', 'string', 'max:500'],
        ], $this->pesanValidasi('nilai_remedial'));
        $hasil = $this->remedial->simpan($request->user(), $komponenNilai->id, (int) $anggotaId, $data);
        $nilai = number_format((float) $hasil['nilai_dipakai'], 2, ',', '');
        $pesan = $data['aksi'] === 'batalkan'
            ? "Remedial dibatalkan. Nilai STS kembali ke nilai awal: {$nilai}."
            : "Remedial disimpan. Nilai STS yang dipakai: {$nilai}.";
        if ($hasil['kembali_draf']) {
            $pesan .= ' Nilai mapel kembali menjadi draf dan perlu dipublikasikan ulang.';
        }

        return redirect()->route('input-nilai.remedial-sts.index', [$komponenNilai, 'anggota_id' => $anggotaId])->with('berhasil', $pesan);
    }

    public function storeKolektif(Request $request, KomponenNilai $komponenNilai)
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
            'tanggal_remedial' => self::ATURAN_TANGGAL,
            'alasan' => ['required', 'string', 'max:500'],
        ], $this->pesanValidasi('siswa.*.nilai_remedial'));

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
        $pesan = "Remedial dicatat untuk {$hasil['jumlah']} siswa. {$hasil['jumlah_berubah']} nilai STS berubah.";
        if ($hasil['kembali_draf']) {
            $pesan .= ' Nilai mapel kembali menjadi draf dan perlu dipublikasikan ulang.';
        }

        return redirect()->route('input-nilai.remedial-sts.index', [$komponenNilai, 'mode' => 'kolektif'])->with('berhasil', $pesan);
    }

    private function pesanValidasi(string $kolom): array
    {
        return [
            "{$kolom}.required" => 'Isi nilai remedial.',
            "{$kolom}.numeric" => 'Nilai remedial harus berupa angka.',
            "{$kolom}.regex" => 'Nilai remedial maksimal dua angka desimal.',
            "{$kolom}.min" => 'Nilai remedial minimal 0.',
            "{$kolom}.max" => 'Nilai remedial maksimal 100.',
            'tanggal_remedial.required' => 'Isi tanggal pelaksanaan remedial.',
            'tanggal_remedial.date_format' => 'Tanggal remedial tidak valid.',
            'tanggal_remedial.before_or_equal' => 'Tanggal remedial tidak boleh di masa depan.',
            'alasan.required' => 'Tuliskan alasan pencatatan atau pembatalan remedial.',
            'alasan.max' => 'Alasan maksimal 500 karakter.',
        ];
    }
}
