@extends('layouts.app')
@section('admin-module', 'akademik')
@section('title', 'Perpindahan Tahfidz - NUSA')
@include('tahfidz._assets')

@section('content')
    @php
        $parameter = array_filter(['tahun' => $tahunId, 'kelompok_asal_id' => $asal?->id, 'kelompok_tujuan_id' => $tujuan?->id]);
        $tukar = $mode === 'tukar';
        $bisaDisimpan = $duaKelompok && $anggotaAsal->isNotEmpty() && (! $tukar || $anggotaTujuan->isNotEmpty());
    @endphp
    <div class="tf-page">
        <div class="page-header">
            <div><p class="eyebrow">Tahfidz / Kelompok</p><h1 class="page-title">Perpindahan Tahfidz</h1></div>
        </div>
        @include('tahfidz._pesan')

        <nav class="tf-tabs" aria-label="Jenis perpindahan">
            <a href="{{ route('tahfidz.perpindahan.index', $parameter + ['mode' => 'pindah']) }}" @if(! $tukar) aria-current="page" @endif><i data-lucide="arrow-right" aria-hidden="true"></i> Pindah siswa</a>
            <a href="{{ route('tahfidz.perpindahan.index', $parameter + ['mode' => 'tukar']) }}" @if($tukar) aria-current="page" @endif><i data-lucide="arrow-right-left" aria-hidden="true"></i> Tukar siswa</a>
        </nav>

        <form method="GET" action="{{ route('tahfidz.perpindahan.index') }}" class="feature-filter tf-filters tf-transfer-filters">
            <input type="hidden" name="mode" value="{{ $mode }}">
            <div class="field">
                <label for="tf-transfer-year">Tahun pelajaran</label>
                <select id="tf-transfer-year" name="tahun" class="select">
                    @forelse ($tahun as $item)
                        <option value="{{ $item->id }}" @selected($item->id === $tahunId)>{{ $item->nama }}</option>
                    @empty
                        <option value="">Belum ada tahun pelajaran</option>
                    @endforelse
                </select>
            </div>
            @foreach (['asal' => $asal, 'tujuan' => $tujuan] as $arah => $dipilih)
                <div class="field">
                    <label for="tf-transfer-{{ $arah }}">Kelompok {{ $arah }}</label>
                    <select id="tf-transfer-{{ $arah }}" name="kelompok_{{ $arah }}_id" class="select">
                        <option value="">Pilih kelompok {{ $arah }}</option>
                        @foreach ($kelompok as $item)
                            <option value="{{ $item->id }}" @selected($dipilih?->is($item))>{{ $item->nama }} &middot; {{ $item->pembimbing->nama_lengkap }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
            <button type="submit" class="button button-muted"><i data-lucide="users" aria-hidden="true"></i> Pilih anggota</button>
        </form>

        @if ($duaKelompok)
            <form action="{{ route('tahfidz.perpindahan.store') }}" method="POST" class="tf-surface tf-section" aria-labelledby="tf-transfer-confirm">
                @csrf
                <input type="hidden" name="tahun" value="{{ $tahunId }}">
                <input type="hidden" name="mode" value="{{ $mode }}">
                <input type="hidden" name="kelompok_asal_id" value="{{ $asal->id }}">
                <input type="hidden" name="kelompok_tujuan_id" value="{{ $tujuan->id }}">
                <input type="hidden" name="versi_asal" value="{{ $asal->versi }}">
                <input type="hidden" name="versi_tujuan" value="{{ $tujuan->versi }}">
                <header class="tf-band"><h2 id="tf-transfer-confirm">{{ $tukar ? 'Konfirmasi pertukaran' : 'Konfirmasi perpindahan' }}</h2></header>
                <div class="tf-form-body">
                    <div class="tf-transfer-fields">
                        @foreach ([
                            ['kelompok' => $asal, 'label' => 'Siswa dari kelompok asal', 'nama' => 'siswa_id', 'pilihan' => $anggotaAsal],
                            ['kelompok' => $tujuan, 'label' => 'Siswa penukar dari kelompok tujuan', 'nama' => 'siswa_penukar_id', 'pilihan' => $anggotaTujuan],
                        ] as $baris)
                            <div class="tf-transfer-group">
                                <p class="person-name">{{ $baris['kelompok']->nama }}</p>
                                <p class="person-meta">{{ $baris['kelompok']->pembimbing->nama_lengkap }}</p>
                                @if ($loop->first || $tukar)
                                    <div class="field">
                                        <label for="tf-{{ $baris['nama'] }}">{{ $baris['label'] }}</label>
                                        <select id="tf-{{ $baris['nama'] }}" name="{{ $baris['nama'] }}" class="select" required @disabled($baris['pilihan']->isEmpty())>
                                            <option value="">{{ $baris['pilihan']->isEmpty() ? 'Tidak ada anggota yang dapat dipindahkan' : 'Pilih siswa' }}</option>
                                            @foreach ($baris['pilihan'] as $siswa)
                                                @php($kelas = $siswa->anggotaKelas->firstWhere('status_keanggotaan', 'aktif')?->kelas?->nama)
                                                <option value="{{ $siswa->id }}" @selected(filter_var(old($baris['nama']), FILTER_VALIDATE_INT) === (int) $siswa->id)>{{ $siswa->nama_lengkap }}{{ $kelas ? ' ('.$kelas.')' : '' }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @else
                                    <p class="person-meta">Kelompok tujuan</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <div class="field tf-transfer-reason">
                        <label for="tf-alasan-pindah">Alasan (opsional)</label>
                        <textarea id="tf-alasan-pindah" name="alasan" class="input" rows="2" maxlength="500">{{ is_string(old('alasan')) ? old('alasan') : '' }}</textarea>
                    </div>
                </div>
                <div class="tf-save">
                    <p class="person-meta">Kelas dan riwayat setoran tidak berubah.</p>
                    <button type="submit" class="button button-primary" @disabled(! $bisaDisimpan)>
                        <i data-lucide="{{ $tukar ? 'arrow-right-left' : 'arrow-right' }}" aria-hidden="true"></i> {{ $tukar ? 'Tukar kedua siswa' : 'Pindahkan siswa' }}
                    </button>
                </div>
            </form>
        @elseif ($asal && $tujuan)
            <p class="alert alert-warning tf-pesan" role="status">Kelompok tujuan harus berbeda dari kelompok asal.</p>
        @elseif ($kelompok->count() < 2)
            <p class="empty-state">Belum ada dua kelompok aktif pada tahun pelajaran ini.</p>
        @endif

        <section class="tf-surface tf-section" aria-labelledby="tf-transfer-history">
            <header class="tf-band"><h2 id="tf-transfer-history">Riwayat perpindahan</h2><span>{{ $riwayat->total() }} catatan</span></header>
            <ul class="tf-list">
                @forelse ($riwayat as $catatan)
                    <li class="tf-transfer-log">
                        <div>
                            <p class="person-name">{{ $catatan->siswa->nama_lengkap }}</p>
                            <p class="person-meta">{{ $catatan->kelompokAsal->nama }} &rarr; {{ $catatan->kelompokTujuan->nama }}</p>
                            @if ($catatan->siswaPenukar)
                                <p class="person-name">{{ $catatan->siswaPenukar->nama_lengkap }}</p>
                                <p class="person-meta">{{ $catatan->kelompokTujuan->nama }} &rarr; {{ $catatan->kelompokAsal->nama }}</p>
                            @endif
                            @if ($catatan->alasan)<p class="tf-setoran-note">{{ $catatan->alasan }}</p>@endif
                        </div>
                        <div>
                            <span class="badge {{ $catatan->siswa_penukar_id ? 'badge-active' : 'badge-muted' }}">{{ $catatan->siswa_penukar_id ? 'Tukar siswa' : 'Pindah siswa' }}</span>
                            <p class="person-meta">{{ $catatan->created_at->format('d/m/Y H:i') }} &middot; {{ $catatan->nama_petugas }}</p>
                        </div>
                    </li>
                @empty
                    <li class="empty-state">Belum ada perpindahan pada tahun pelajaran ini.</li>
                @endforelse
            </ul>
        </section>
        @if ($riwayat->hasPages())<div class="tf-pagination">{{ $riwayat->links() }}</div>@endif
    </div>
@endsection
