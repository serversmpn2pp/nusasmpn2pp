<?php

namespace App\Services\Pembinaan;

use App\Models\AnggotaKelas;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\PenugasanGuruBkTingkat;
use App\Models\TransaksiPoinSiswa;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DokumenPoinKelasService
{
    public function laporan(Kelas $kelas, CarbonInterface $mulai, CarbonInterface $selesai): Collection
    {
        $anggota = $kelas->anggotaKelas()->where('tahun_pelajaran_id', $kelas->tahun_pelajaran_id)
            ->where('status_keanggotaan', 'aktif')->whereRelation('siswa', 'aktif', true)
            ->with('siswa:id,nama_lengkap,nis')->orderByRaw('nomor_absen IS NULL')->orderBy('nomor_absen')->orderBy('id')
            ->get()->unique('siswa_id')->values();
        if ($anggota->isEmpty()) {
            return collect();
        }

        $transaksi = TransaksiPoinSiswa::query()->where('tahun_pelajaran_id', $kelas->tahun_pelajaran_id)
            ->whereIn('siswa_id', $anggota->pluck('siswa_id'));
        $saldoAwal = (clone $transaksi)->where('tercatat_pada', '<', $mulai)
            ->selectRaw('siswa_id, SUM(poin) AS saldo')->groupBy('siswa_id')->pluck('saldo', 'siswa_id');
        $riwayat = $transaksi->whereBetween('tercatat_pada', [$mulai, $selesai])->where('poin', '!=', 0)
            ->with([
                'laporanPembinaanSiswa' => fn ($query) => $query
                    ->select('id', 'siswa_id', 'tanggal_kejadian')->where('tahun_pelajaran_id', $kelas->tahun_pelajaran_id)
                    ->where('jenis_laporan', 'pelanggaran')->where('status_verifikasi', 'disahkan')
                    ->where('status', '!=', 'dibatalkan')->with('butirPelanggaranLaporan:id,laporan_pembinaan_siswa_id,nama_pelanggaran'),
                'penguranganPoinSiswa' => fn ($query) => $query
                    ->select('id', 'siswa_id', 'jenis_kegiatan')->where('tahun_pelajaran_id', $kelas->tahun_pelajaran_id)
                    ->where('status', 'disetujui'),
            ])
            ->orderBy('tercatat_pada')->orderBy('id')->get(['siswa_id', 'laporan_pembinaan_siswa_id',
                'pengurangan_poin_siswa_id', 'jenis', 'poin', 'tercatat_pada'])->groupBy('siswa_id');

        return $anggota->map(function (AnggotaKelas $item) use ($saldoAwal, $riwayat) {
            $aktivitas = $riwayat->get($item->siswa_id, collect());
            $awal = (int) $saldoAwal->get($item->siswa_id, 0);

            return [
                'anggota' => $item,
                'transaksi' => $aktivitas->map(fn (TransaksiPoinSiswa $poin) => $this->baris($poin)),
                'saldo_awal' => max(0, $awal),
                'bertambah' => $aktivitas->where('poin', '>', 0)->sum('poin'),
                'berkurang' => -$aktivitas->where('poin', '<', 0)->sum('poin'),
                'saldo_akhir' => max(0, $awal + $aktivitas->sum('poin')),
            ];
        });
    }

    public function penandatangan(Kelas $kelas, CarbonInterface $tanggal): array
    {
        $waliKelas = $kelas->waliKelas()->where('aktif', true)->first(['id', 'nama_lengkap', 'nip']);
        $guruBk = $this->pegawaiDenganPeran('bk')->get();
        $ditugaskan = PenugasanGuruBkTingkat::query()->where('tahun_pelajaran_id', $kelas->tahun_pelajaran_id)
            ->where('tingkat', $kelas->tingkat)->where('aktif', true)
            ->whereDate('tanggal_mulai', '<=', $tanggal->toDateString())
            ->where(fn (Builder $query) => $query->whereNull('tanggal_selesai')->orWhereDate('tanggal_selesai', '>=', $tanggal->toDateString()))
            ->pluck('pegawai_id');
        $bkTingkat = $guruBk->whereIn('id', $ditugaskan)->values();

        return [
            'wali_kelas' => $waliKelas,
            'guru_bk' => $bkTingkat->isNotEmpty() ? $bkTingkat : $guruBk,
            'bk_sesuai_tingkat' => $bkTingkat->isNotEmpty(),
            'wakil_kesiswaan' => $this->pegawaiDenganPeran('wakil_pimpinan_kesiswaan')->get(),
        ];
    }

    private function pegawaiDenganPeran(string $peran): Builder
    {
        return Pegawai::query()->select('id', 'nama_lengkap', 'nip')->where('aktif', true)
            ->whereHas('pengguna', fn (Builder $query) => $query->where('aktif', true)
                ->whereHas('daftarPeran', fn (Builder $query) => $query->where('peran.kode', $peran)->where('peran.aktif', true)))
            ->orderBy('nama_lengkap')->orderBy('id');
    }

    private function baris(TransaksiPoinSiswa $transaksi): array
    {
        // Never print the ledger's private notes or the narrative of a reported incident.
        $label = 'Penyesuaian poin resmi';
        $rincian = collect();
        $tanggalKejadian = null;
        $laporan = $transaksi->laporanPembinaanSiswa;
        $pengurangan = $transaksi->penguranganPoinSiswa;

        if ($transaksi->jenis === 'pelanggaran' && $laporan && (int) $laporan->siswa_id === (int) $transaksi->siswa_id) {
            $label = 'Pelanggaran disahkan';
            $tanggalKejadian = $laporan->tanggal_kejadian;
            $rincian = $laporan->butirPelanggaranLaporan->pluck('nama_pelanggaran');
        } elseif ($transaksi->jenis === 'pengurangan' && $pengurangan && (int) $pengurangan->siswa_id === (int) $transaksi->siswa_id) {
            $label = 'Pengurangan poin disetujui';
            $rincian = collect([$pengurangan->jenis_kegiatan]);
        } elseif ($transaksi->jenis === 'pembatalan') {
            $label = 'Koreksi poin resmi';
        }

        return [
            'tanggal' => $transaksi->tercatat_pada,
            'label' => $label,
            'rincian' => $rincian->map(fn ($teks) => Str::squish(strip_tags((string) $teks)))->filter()->unique()->values(),
            'tanggal_kejadian' => $tanggalKejadian,
            'poin' => $transaksi->poin,
        ];
    }
}
