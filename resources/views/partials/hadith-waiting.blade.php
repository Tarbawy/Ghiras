@if($hadithWaiting)
<a href="{{ route('parent.hadith') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">📜</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">{{ $hadithWaiting }} latihan hadith menunggu anda</span><span class="small text-muted">Dengar atau baca, beri ulasan dan sahkan</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif
