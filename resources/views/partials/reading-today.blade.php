{{-- $reading: tugasan bacaan yang boleh dibuat hari ini. $hideEmpty: jangan papar apa-apa jika tiada --}}
@if($reading || !$hideEmpty)
@php $r = $reading[0] ?? null; @endphp
<a href="{{ count($reading) === 1 ? route('child.quran.show', $r['id']) : route('child.quran') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">📖</span>
    <span class="flex-grow-1">
        <span class="fw-bold d-block">Bacaan al-Quran{{ $r ? ': ' . $r['ref'] : '' }}</span>
        <span class="small text-muted">@if(!$r)Lihat bacaan kamu @elseif($r['status'] === 'returned')Ayah atau ibu meminta kamu membacanya sekali lagi @elseif(count($reading) > 1)dan {{ count($reading) - 1 }} bacaan lagi @else{{ $r['record_mode'] === 'off' ? 'Jom baca hari ini' : 'Jom baca dan rakam suara kamu' }}@endif</span>
    </span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif
