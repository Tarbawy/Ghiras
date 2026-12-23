@if($recoveryWaiting)
<a href="{{ route('parent.recovery') }}" class="g-card g-talk d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">🔧</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">{{ $recoveryWaiting }} tugasan pemulihan menunggu semakan</span><span class="small text-muted">Baca renungan anak dan kembalikan GP</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif
