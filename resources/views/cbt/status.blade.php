@extends('cbt.layout')

@section('title', 'Periksa Status Ujian - CBT NUSA')

@section('body')
    <header class="cbt-topbar">
        <div class="topbar-inner">
            <div class="brand">
                <span class="brand-mark"><img src="{{ asset('images/logo-nusa.png') }}" alt="Logo NUSA"></span>
                <span>
                    <span class="brand-title">CBT NUSA</span>
                    <span class="brand-subtitle">SMP Negeri 2 Padang Panjang</span>
                </span>
            </div>
            <a href="{{ route('ujian-saya.index') }}" class="button button-muted">Kembali ke Ujian Saya</a>
        </div>
    </header>

    <main class="cbt-shell">
        <div class="page-header">
            <div>
                <p class="eyebrow">{{ $peserta->ujianCbt->nama }}</p>
                <h1 class="page-title">Periksa Status Ujian</h1>
            </div>
            <span id="recoveryBadge" class="badge {{ $peserta->status === 'terblokir' ? 'badge-warning' : 'badge-success' }}">
                {{ $peserta->status === 'terblokir' ? 'Menunggu pengawas' : 'Dapat dilanjutkan' }}
            </span>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        <section class="panel panel-pad">
            <p id="recoveryMessage" class="muted" role="status">
                {{ $peserta->status === 'terblokir'
                    ? 'Mode Aman masih menahan ujian. Minta pengawas membuka akses, lalu periksa status lagi.'
                    : 'Periksa status untuk melanjutkan sesi ujian yang sama.' }}
            </p>
            <p>Sisa waktu: <strong id="recoveryExamTimer" data-seconds="{{ $sisaDetik }}">{{ sprintf('%02d:%02d:%02d', intdiv($sisaDetik, 3600), intdiv($sisaDetik, 60) % 60, $sisaDetik % 60) }}</strong></p>
            <form action="{{ route('cbt.ujian.periksa-status') }}" method="POST" class="actions">
                @csrf
                <button type="submit" class="button button-primary">Periksa Status Ujian</button>
            </form>
        </section>
    </main>
@endsection

@push('scripts')
    <script>
        (() => {
            const timer = document.getElementById('recoveryExamTimer');
            const deadline = Date.now() + Number(timer.dataset.seconds) * 1000;
            const tick = setInterval(() => {
                const seconds = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
                timer.textContent = [Math.floor(seconds / 3600), Math.floor(seconds / 60) % 60, seconds % 60]
                    .map(value => String(value).padStart(2, '0')).join(':');
                if (!seconds) clearInterval(tick);
            }, 1000);

            @if ($peserta->ujianCbt->deteksi_pindah_tab)
                const badge = document.getElementById('recoveryBadge');
                const message = document.getElementById('recoveryMessage');
                let checking = false;
                setInterval(async () => {
                    if (document.hidden || checking || Date.now() >= deadline) return;
                    checking = true;
                    try {
                        const response = await fetch(@json(route('cbt.ujian.aktivitas-keamanan')), {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            },
                            body: JSON.stringify({peristiwa: 'heartbeat', metadata: {pemicu: 'halaman-status'}}),
                        });
                        if (!response.ok) return;
                        const {data} = await response.json();
                        if (!['pengerjaan', 'ditahan'].includes(data?.mode)) return;
                        const held = data.mode === 'ditahan' || data.keamanan?.ditahan === true;
                        badge.classList.toggle('badge-warning', held);
                        badge.classList.toggle('badge-success', !held);
                        badge.textContent = held ? 'Menunggu pengawas' : 'Dapat dilanjutkan';
                        message.textContent = held
                            ? 'Mode Aman masih menahan ujian. Minta pengawas membuka akses, lalu periksa status lagi.'
                            : 'Periksa status untuk melanjutkan sesi ujian yang sama.';
                    } catch (_) {
                        // The form remains available when connectivity returns.
                    } finally {
                        checking = false;
                    }
                }, 15000);
            @endif
        })();
    </script>
@endpush
