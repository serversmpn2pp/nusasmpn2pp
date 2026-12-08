@extends('layouts.app')
@section('admin-module', 'akademik')
@section('title', ($koreksi ? 'Edit Nilai Kolektif Tahfidz' : 'Input Kolektif Tahfidz').' - NUSA')
@include('tahfidz._assets')
@push('scripts')
    <script src="{{ asset('js/tahfidz-kolektif.js') }}?v={{ filemtime(public_path('js/tahfidz-kolektif.js')) }}" defer></script>
@endpush

@section('content')
    <div class="tf-page">
        <div class="page-header">
            <div>
                <p class="eyebrow">Tahfidz / Pertemuan</p>
                <h1 class="page-title">{{ $koreksi ? 'Edit Nilai Kolektif Tahfidz' : 'Input Kolektif Tahfidz' }}</h1>
                <p class="page-subtitle">{{ $kelompok->nama }} &middot; {{ $pertemuan->tanggal->locale('id')->translatedFormat('l, j F Y') }} &middot; {{ $kelompok->tahunPelajaran->nama }}</p>
            </div>
            <div class="actions">
                <a href="{{ route('tahfidz.show', $kelompok) }}" class="button button-muted"><i data-lucide="arrow-left" aria-hidden="true"></i> Kelompok</a>
            </div>
        </div>
        @include('tahfidz._pesan')
        @include('tahfidz._status-pertemuan', ['bolehCatat' => true])
        @include('tahfidz._mode-setoran', ['modeSetoran' => $koreksi ? 'koreksi' : 'kolektif'])

        <form method="GET" action="{{ route($koreksi ? 'tahfidz.kolektif.edit' : 'tahfidz.kolektif.index', [$kelompok, $pertemuan]) }}" class="tf-surface tf-section" data-tf-batch-filter>
            <div class="tf-form-body tf-kolektif-filter">
                <div class="field">
                    <label for="tf-filter-siswa">Siswa</label>
                    <select class="select" name="siswa" id="tf-filter-siswa">
                        <option value="">Semua siswa</option>
                        @foreach ($peserta as $item)
                            <option value="{{ $item->id }}" @selected($siswaDipilih === $item->id)>{{ $item->siswa->nama_lengkap }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="tf-kolektif-summary">
                    <span>{{ $peserta->count() }} {{ $koreksi ? 'siswa dengan setoran' : 'siswa aktif' }}</span>
                </div>
            </div>
            <details class="tf-kolektif-surah" @if ($surahDipilih->isEmpty()) open @endif>
                <summary>Surah Juz 30 <span data-tf-surah-count>{{ $surahDipilih->count() }}/{{ $surah->count() }}</span></summary>
                <label class="tf-surah-semua" data-tf-surah-all-row hidden>
                    <input type="checkbox" data-tf-surah-all>
                    <span>Centang semua surah</span>
                </label>
                <div class="tf-target-options">
                    @foreach ($surah as $item)
                        <label>
                            <input type="checkbox" name="surah[]" value="{{ $item->nomor }}" @checked($surahDipilih->contains('nomor', $item->nomor))>
                            <span>{{ $item->nomor }}. {{ $item->nama }}</span>
                        </label>
                    @endforeach
                </div>
            </details>
            <div class="tf-save">
                <button type="submit" class="button button-primary"><i data-lucide="table-2" aria-hidden="true"></i> Buka tabel</button>
            </div>
        </form>

        @if ($surahDipilih->isEmpty())
            <p class="empty-state">Belum ada surah yang dipilih.</p>
        @elseif ($anggota->isEmpty())
            <p class="empty-state">{{ $koreksi ? 'Tidak ada setoran untuk pilihan ini.' : 'Tidak ada siswa aktif pada halaman ini.' }}</p>
            <div class="tf-pagination">{{ $anggota->links() }}</div>
        @else
            @php
                $tokenBatch = old('token_batch');
                $tokenBatch = is_string($tokenBatch) && \Illuminate\Support\Str::isUuid($tokenBatch)
                    ? $tokenBatch : (string) \Illuminate\Support\Str::uuid();
            @endphp
            <section class="tf-surface tf-section" id="tabel-nilai-tahfidz" aria-labelledby="tf-tabel-kolektif" data-bulk-workspace>
                <header class="tf-band tf-kolektif-band">
                    <div class="tf-kolektif-heading">
                        <h2 id="tf-tabel-kolektif">{{ $koreksi ? 'Nilai setoran terakhir pada pertemuan ini' : 'Nilai setoran baru' }}</h2>
                        <p class="tf-kolektif-fullscreen-context">{{ $kelompok->nama }} &middot; {{ $pertemuan->tanggal->locale('id')->translatedFormat('j F Y') }}</p>
                    </div>
                    <div class="tf-kolektif-actions">
                        <span>{{ $anggota->firstItem() }}-{{ $anggota->lastItem() }} dari {{ $anggota->total() }} siswa</span>
                        <x-tombol-layar-penuh-tabel target="tabel-nilai-tahfidz" />
                    </div>
                </header>
                <form method="POST" action="{{ route($koreksi ? 'tahfidz.kolektif.update' : 'tahfidz.kolektif.store', [$kelompok, $pertemuan]) }}"
                    class="tf-kolektif-form" data-tf-batch-form data-tf-mode="{{ $koreksi ? 'koreksi' : 'baru' }}">
                    @csrf
                    @if ($koreksi)
                        @method('PATCH')
                    @else
                        <input type="hidden" name="token_batch" value="{{ $tokenBatch }}">
                    @endif
                    <input type="hidden" name="siswa" value="{{ $siswaDipilih }}">
                    <input type="hidden" name="page" value="{{ $anggota->currentPage() }}">
                    @foreach ($surahDipilih as $item)
                        <input type="hidden" name="surah[]" value="{{ $item->nomor }}">
                    @endforeach
                    <div class="tf-kolektif-scroll" tabindex="0" role="region" aria-label="{{ $koreksi ? 'Tabel koreksi setoran' : 'Tabel setoran baru' }}">
                        <table class="tf-kolektif-table">
                            <thead>
                                <tr>
                                    <th scope="col" class="tf-kolektif-student">Siswa</th>
                                    @foreach ($surahDipilih as $item)
                                        <th scope="col" id="tf-kolom-{{ $item->nomor }}">{{ $item->nama }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($anggota as $pesertaBaris)
                                    <tr>
                                        <th scope="row" class="tf-kolektif-student">
                                            <span>{{ $pesertaBaris->siswa->nama_lengkap }}</span>
                                            <a class="tf-kolektif-history" href="{{ route('tahfidz.anggota.riwayat', [$kelompok, $pesertaBaris]) }}">Riwayat <i data-lucide="arrow-up-right" aria-hidden="true"></i></a>
                                        </th>
                                        @foreach ($surahDipilih as $item)
                                            @php
                                                $key = $pesertaBaris->id.'.'.$item->nomor;
                                                $acuan = $terakhir->get($pesertaBaris->id)?->get($item->nomor);
                                                $inputId = 'tf-nilai-'.$pesertaBaris->id.'-'.$item->nomor;
                                                $kolomNilai = $koreksi ? 'koreksi.'.$acuan?->id.'.nilai' : 'nilai.'.$key;
                                                $namaNilai = $koreksi ? 'koreksi['.$acuan?->id.'][nilai]' : 'nilai['.$pesertaBaris->id.']['.$item->nomor.']';
                                                $nilaiBaru = old($kolomNilai, $koreksi ? $acuan?->labelNilai() : null);
                                                $nilaiAwal = $koreksi ? old('koreksi.'.$acuan?->id.'.nilai_awal', $acuan?->nilai) : null;
                                                $nilaiAwal = is_numeric($nilaiAwal) ? $nilaiAwal : $acuan?->nilai;
                                            @endphp
                                            <td>
                                                @if ($koreksi && ! $acuan)
                                                    <span class="tf-kolektif-reference">Tidak ada setoran</span>
                                                @else
                                                    @if ($koreksi)
                                                        <input type="hidden" name="koreksi[{{ $acuan->id }}][nilai_awal]" value="{{ $nilaiAwal }}">
                                                    @endif
                                                    <label class="tf-kolektif-label" for="{{ $inputId }}">Nilai {{ $item->nama }} - {{ $pesertaBaris->siswa->nama_lengkap }}</label>
                                                    <input id="{{ $inputId }}" class="input @error($kolomNilai) is-invalid @enderror"
                                                        type="text" inputmode="decimal" maxlength="6" pattern="[0-9]{1,3}([,.][0-9]{1,2})?"
                                                        name="{{ $namaNilai }}" @if ($koreksi) data-tf-nilai-awal="{{ $nilaiAwal }}" @endif
                                                        value="{{ is_scalar($nilaiBaru) ? $nilaiBaru : '' }}" autocomplete="off" placeholder="-"
                                                        aria-describedby="{{ $inputId }}-acuan{{ $errors->has($kolomNilai) ? ' '.$inputId.'-error' : '' }}"
                                                        @error($kolomNilai) aria-invalid="true" @enderror data-tf-batch-cell>
                                                    <span id="{{ $inputId }}-acuan" class="tf-kolektif-reference">
                                                        @if ($koreksi)
                                                            Tersimpan: <strong>{{ $acuan->labelNilai() }}</strong>
                                                        @elseif ($acuan)
                                                            Terakhir: <strong>{{ $acuan->labelNilai() }}</strong>
                                                            <span>{{ \Illuminate\Support\Carbon::parse($acuan->tanggal_setoran)->format('d/m/Y') }}</span>
                                                        @else
                                                            Belum ada setoran
                                                        @endif
                                                    </span>
                                                    @error($kolomNilai)
                                                        <span id="{{ $inputId }}-error" class="tf-kolektif-error">{{ $message }}</span>
                                                    @enderror
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($koreksi)
                        <div class="tf-form-body tf-kolektif-reason">
                            <div class="field">
                                <label for="tf-alasan-koreksi">Alasan koreksi</label>
                                <textarea id="tf-alasan-koreksi" name="alasan" class="textarea" rows="2" maxlength="500" required>{{ is_string(old('alasan')) ? old('alasan') : '' }}</textarea>
                            </div>
                        </div>
                    @endif
                    <div class="tf-save tf-kolektif-save">
                        <span role="status" aria-live="polite" data-tf-batch-count>0 {{ $koreksi ? 'nilai diubah' : 'setoran baru' }}</span>
                        <button type="submit" class="button button-primary" data-tf-batch-save><i data-lucide="save" aria-hidden="true"></i> {{ $koreksi ? 'Simpan koreksi' : 'Simpan kolektif' }}</button>
                    </div>
                </form>
            </section>
            <div class="tf-pagination">{{ $anggota->links() }}</div>
        @endif
    </div>
@endsection
