<?php

namespace App\Http\Controllers;

use App\Models\SetoranTahfidz;
use App\Models\Siswa;
use App\Models\SurahTahfidz;
use App\Services\Tahfidz\AksesTahfidz;
use App\Services\Tahfidz\CapaianTahfidzService;
use App\Services\Tahfidz\SetoranTahfidzService;
use Illuminate\Http\Request;

class SetoranKolektifTahfidzController extends Controller
{
    public const SISWA_PER_HALAMAN = 15;

    // Each edited grade submits two fields; all 37 surahs must fit under max_input_vars.
    public const SISWA_KOREKSI_PER_HALAMAN = 12;

    private const ATURAN_ANGKA = ['numeric', 'regex:/^\d{1,3}(?:\.\d{1,2})?$/D', 'between:0,100'];

    public function __construct(
        private readonly AksesTahfidz $akses,
        private readonly SetoranTahfidzService $layanan,
        private readonly CapaianTahfidzService $capaian,
    ) {}

    public function index(Request $request, int $kelompok, int $pertemuan)
    {
        return $this->halaman($request, $kelompok, $pertemuan, koreksi: false);
    }

    public function edit(Request $request, int $kelompok, int $pertemuan)
    {
        return $this->halaman($request, $kelompok, $pertemuan, koreksi: true);
    }

    private function halaman(Request $request, int $kelompok, int $pertemuan, bool $koreksi)
    {
        [$kelompok, $pertemuan] = $this->konteks($request, $kelompok, $pertemuan);
        if (! $koreksi && $pertemuan->selesai_pada) {
            return redirect()->route('tahfidz.pertemuan.show', [$kelompok, $pertemuan])
                ->with('berhasil', 'Pertemuan sudah selesai. Riwayat setoran tetap tersedia.');
        }
        $filter = $request->validate($this->aturanFilter());
        $pesertaQuery = $this->layanan->peserta($kelompok)->getQuery();
        if ($koreksi) {
            $pesertaQuery->whereHas('setoran', fn ($q) => $q->where('pertemuan_tahfidz_id', $pertemuan->id));
        }
        $peserta = (clone $pesertaQuery)->with('siswa:id,nama_lengkap')->get()
            ->sortBy(fn ($anggota) => $anggota->siswa->nama_lengkap, SORT_NATURAL | SORT_FLAG_CASE)->values();
        $siswaDipilih = isset($filter['siswa']) ? (int) $filter['siswa'] : null;
        abort_if($siswaDipilih && ! $peserta->contains('id', $siswaDipilih), 404);
        $surah = SurahTahfidz::whereBetween('nomor', [78, 114])->orderBy('nomor')->get();
        $nomorDipilih = $koreksi && ! $request->hasAny(['surah', 'siswa'])
            ? $pertemuan->setoran()->distinct()->pluck('nomor_surah')->all()
            : ($filter['surah'] ?? []);
        $surahDipilih = $surah->whereIn('nomor', $nomorDipilih)->values();
        $anggota = $surahDipilih->isEmpty() ? null : $pesertaQuery
            ->when($koreksi, fn ($q) => $q->whereHas('setoran', fn ($setoran) => $setoran
                ->where('pertemuan_tahfidz_id', $pertemuan->id)->whereIn('nomor_surah', $surahDipilih->pluck('nomor'))))
            ->when($siswaDipilih, fn ($q) => $q->whereKey($siswaDipilih))
            ->orderBy(Siswa::select('nama_lengkap')->whereColumn('siswa.id', 'anggota_tahfidz.siswa_id'))
            ->orderBy('anggota_tahfidz.id')
            ->select('anggota_tahfidz.*')->with('siswa:id,nama_lengkap')
            ->paginate($koreksi ? self::SISWA_KOREKSI_PER_HALAMAN : self::SISWA_PER_HALAMAN)->withQueryString();
        $terakhir = collect();
        if ($koreksi && $anggota?->isNotEmpty()) {
            $terakhir = $this->layanan->setoranTerakhirPertemuan($pertemuan)
                ->whereIn('anggota_tahfidz_id', $anggota->pluck('id'))->whereIn('nomor_surah', $surahDipilih->pluck('nomor'))
                ->get(['id', 'anggota_tahfidz_id', 'nomor_surah', 'nilai'])->groupBy('anggota_tahfidz_id')->map(fn ($nilai) => $nilai->keyBy('nomor_surah'));
        } elseif ($anggota?->isNotEmpty()) {
            $peringkat = $this->capaian->setoranTahun($kelompok->tahun_pelajaran_id, $anggota->pluck('siswa_id')->all())
                ->whereDate('pertemuan.tanggal', '<=', $pertemuan->tanggal->toDateString())
                ->whereIn('setoran_tahfidz.nomor_surah', $surahDipilih->pluck('nomor'))
                ->select('anggota.siswa_id', 'nomor_surah', 'nilai', 'pertemuan.tanggal as tanggal_setoran')
                ->selectRaw('ROW_NUMBER() OVER (PARTITION BY anggota.siswa_id, nomor_surah ORDER BY pertemuan.tanggal DESC, setoran_tahfidz.id DESC) AS urutan');
            $perSiswa = SetoranTahfidz::query()->fromSub($peringkat, 'peringkat_setoran')->where('urutan', 1)->get()
                ->groupBy('siswa_id')->map(fn ($nilai) => $nilai->keyBy('nomor_surah'));
            $terakhir = $anggota->getCollection()->mapWithKeys(fn ($item) => [$item->id => $perSiswa->get($item->siswa_id, collect())]);
        }

        $jumlahSetoran = $pertemuan->setoran()->count();

        return response()->view('tahfidz.kolektif', compact(
            'kelompok', 'pertemuan', 'peserta', 'siswaDipilih', 'surah', 'surahDipilih', 'anggota', 'terakhir', 'jumlahSetoran', 'koreksi'
        ))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, int $kelompok, int $pertemuan)
    {
        [$kelompok, $pertemuan] = $this->konteks($request, $kelompok, $pertemuan);
        $api = $request->is('api/*');
        $nilai = $request->input('nilai');
        if (is_array($nilai)) {
            $request->merge(['nilai' => array_map(fn ($daftar) => is_array($daftar)
                ? array_map(fn ($angka) => is_string($angka) ? str_replace(',', '.', trim($angka)) : $angka, $daftar)
                : $daftar, $nilai)]);
        }
        $data = $request->validate([
            ...$this->aturanFilter(),
            'surah' => ['required', 'array', 'list', 'min:1', 'max:37'],
            'siswa' => [$api ? 'required' : 'nullable', 'integer', 'min:1'],
            'token_batch' => ['required', 'uuid'],
            'nilai' => ['required', 'array', 'min:1', 'max:'.($api ? 1 : self::SISWA_PER_HALAMAN)],
            'nilai.*' => ['required', 'array', 'min:1', 'max:37'],
            'nilai.*.*' => ['nullable', ...self::ATURAN_ANGKA],
        ], [
            'nilai.*.*.regex' => 'Masukkan nilai 0-100 dengan maksimal dua angka desimal.',
            'nilai.*.*.between' => 'Nilai harus antara 0 dan 100.',
            'nilai.*.*.numeric' => 'Isian nilai harus berupa angka.',
        ]);
        $jumlah = $this->layanan->simpanKolektif($request->user(), $kelompok, $pertemuan->id, $data);
        $pesan = $jumlah.' setoran berhasil disimpan. Riwayat sebelumnya tetap tersimpan.';
        if ($api) {
            return response()->json(['data' => ['jumlah_setoran' => $jumlah], 'pesan' => $pesan])
                ->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('tahfidz.kolektif.index', [
            'kelompok' => $kelompok, 'pertemuan' => $pertemuan,
            'surah' => $data['surah'], 'siswa' => $data['siswa'] ?? null, 'page' => $data['page'] ?? null,
        ])->with('berhasil', $pesan);
    }

    public function update(Request $request, int $kelompok, int $pertemuan)
    {
        [$kelompok, $pertemuan] = $this->konteks($request, $kelompok, $pertemuan);
        if (is_array($koreksi = $request->input('koreksi'))) {
            $request->merge(['koreksi' => array_map(fn ($sel) => is_array($sel) ? array_map(
                fn ($nilai) => is_string($nilai) ? str_replace(',', '.', trim($nilai)) : $nilai,
                $sel,
            ) : $sel, $koreksi)]);
        }
        $data = $request->validate([
            ...$this->aturanFilter(),
            'surah' => ['required', 'array', 'list', 'min:1', 'max:37'],
            'alasan' => ['required', 'string', 'max:500'],
            'koreksi' => ['required', 'array', 'min:1', 'max:'.(self::SISWA_KOREKSI_PER_HALAMAN * 37)],
            'koreksi.*' => ['required', 'array:nilai,nilai_awal'],
            'koreksi.*.nilai' => ['present', 'nullable', ...self::ATURAN_ANGKA],
            'koreksi.*.nilai_awal' => ['required', ...self::ATURAN_ANGKA],
        ], [
            'alasan.required' => 'Isi alasan koreksi nilai.',
            'koreksi.*.nilai.regex' => 'Masukkan nilai 0-100 dengan maksimal dua angka desimal.',
            'koreksi.*.nilai.between' => 'Nilai harus antara 0 dan 100.',
            'koreksi.*.nilai.numeric' => 'Isian nilai harus berupa angka.',
        ]);
        $jumlah = $this->layanan->koreksiKolektif($request->user(), $kelompok, $pertemuan->id, $data);

        return redirect()->route('tahfidz.kolektif.edit', [
            'kelompok' => $kelompok, 'pertemuan' => $pertemuan,
            'surah' => $data['surah'], 'siswa' => $data['siswa'] ?? null, 'page' => $data['page'] ?? null,
        ])->with('berhasil', $jumlah.' nilai berhasil dikoreksi. Riwayat koreksi tersimpan.');
    }

    private function aturanFilter(): array
    {
        return [
            'surah' => ['nullable', 'array', 'list', 'max:37'],
            'surah.*' => ['required', 'integer', 'between:78,114', 'distinct', 'exists:surah_tahfidz,nomor'],
            'siswa' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    private function konteks(Request $request, int $kelompok, int $pertemuan): array
    {
        $kelompok = $this->akses->cakupan($request->user())->with('tahunPelajaran')->findOrFail($kelompok);
        abort_unless($this->akses->catat($request->user(), $kelompok), 403);

        return [$kelompok, $kelompok->pertemuan()->findOrFail($pertemuan)];
    }
}
