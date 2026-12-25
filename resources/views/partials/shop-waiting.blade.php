@if($shopWaiting['pending'] || $shopWaiting['owed'])
<a href="{{ route('parent.shop') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">🛍️</span>
    <span class="flex-grow-1">
        <span class="fw-bold d-block">{{ $shopWaiting['pending'] ? $shopWaiting['pending'] . ' permohonan kedai ganjaran' : $shopWaiting['owed'] . ' ganjaran kedai belum diserahkan' }}</span>
        <span class="small text-muted">{{ $shopWaiting['pending'] ? 'Anak menunggu jawapan anda' . ($shopWaiting['owed'] ? '. ' . $shopWaiting['owed'] . ' lagi belum diserahkan' : '') : 'GP telah ditolak, jadi tunaikan segera' }}</span>
    </span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif
