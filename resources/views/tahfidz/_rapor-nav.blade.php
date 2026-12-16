@php($pilihanKelompok = isset($kelompok) ? ['kelompok' => $kelompok->id] : [])
@php($pilihanTingkat = array_filter(['tahun' => $kelompok->tahun_pelajaran_id ?? $tahunDipilih->id ?? $terpilih ?? null, 'tingkat' => $tingkat ?? null]))
<nav class="tf-tabs" aria-label="Menu Rapor Tahfidz">
    <a href="{{ route('tahfidz.rapor.index', $pilihanKelompok) }}" @if(request()->routeIs('tahfidz.rapor.index')) aria-current="page" @endif><i data-lucide="users" aria-hidden="true"></i> Rapor kelompok</a>
    <a href="{{ route('tahfidz.rapor.leger', $pilihanKelompok) }}" @if(request()->routeIs('tahfidz.rapor.leger')) aria-current="page" @endif><i data-lucide="table-2" aria-hidden="true"></i> Leger nilai</a>
    @if (app(\App\Services\Tahfidz\AksesTahfidz::class)->kelola(auth()->user()))
        <a href="{{ route('tahfidz.rapor.leger.tingkat', $pilihanTingkat) }}" @if(request()->routeIs('tahfidz.rapor.leger.tingkat')) aria-current="page" @endif><i data-lucide="list-ordered" aria-hidden="true"></i> Leger per tingkat</a>
        <a href="{{ route('tahfidz.rapor.pengaturan', $pilihanTingkat) }}" @if(request()->routeIs('tahfidz.rapor.pengaturan')) aria-current="page" @endif><i data-lucide="settings-2" aria-hidden="true"></i> Target rapor</a>
    @endif
</nav>
