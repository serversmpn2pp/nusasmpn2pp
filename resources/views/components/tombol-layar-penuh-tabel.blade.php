@props(['target'])

@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/tabel-layar-penuh.css') }}?v={{ filemtime(public_path('css/tabel-layar-penuh.css')) }}">
    @endpush
    @push('scripts')
        <script src="{{ asset('js/tabel-layar-penuh.js') }}?v={{ filemtime(public_path('js/tabel-layar-penuh.js')) }}" defer></script>
    @endpush
@endonce

<button type="button" class="button button-muted button-sm" title="Layar penuh" aria-controls="{{ $target }}" data-bulk-fullscreen-toggle hidden>
    <span data-bulk-expand-label><i data-lucide="maximize" aria-hidden="true"></i> Layar penuh</span>
    <span data-bulk-exit-label hidden><i data-lucide="minimize" aria-hidden="true"></i> Keluar layar penuh</span>
</button>
