<nav class="tf-tabs" aria-label="Mode setoran">
    <a href="{{ route('tahfidz.pertemuan.show', [$kelompok, $pertemuan]) }}" @if ($modeSetoran === 'tunggal') aria-current="page" @endif>
        <i data-lucide="{{ $pertemuan->selesai_pada ? 'list' : 'list-plus' }}" aria-hidden="true"></i> {{ $pertemuan->selesai_pada ? 'Setoran pertemuan' : 'Per setoran' }}
    </a>
    @unless ($pertemuan->selesai_pada)
        <a href="{{ route('tahfidz.kolektif.index', [$kelompok, $pertemuan]) }}" @if ($modeSetoran === 'kolektif') aria-current="page" @endif>
            <i data-lucide="table-2" aria-hidden="true"></i> Input kolektif
        </a>
    @endunless
    @if ($jumlahSetoran > 0)
        <a href="{{ route('tahfidz.kolektif.edit', [$kelompok, $pertemuan]) }}" @if ($modeSetoran === 'koreksi') aria-current="page" @endif>
            <i data-lucide="square-pen" aria-hidden="true"></i> Edit nilai kolektif
        </a>
    @endif
</nav>
