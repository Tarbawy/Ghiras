{{-- $hadiths: hadith yang boleh dibuat hari ini. $hideEmpty: jangan papar apa-apa jika tiada --}}
@if($hadiths || !$hideEmpty)
@php $r = $hadiths[0] ?? null; $n = count($hadiths); $st = $r ? \App\Services\Hadiths::STAGES[$r['current']['stage']] : null; @endphp
<a href="{{ $n === 1 ? route('child.hadith.show', $r['id']) : route('child.hadith') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">📜</span>
    <span class="flex-grow-1">
        <span class="fw-bold d-block">Hadith{{ $r ? ': ' . $r['title'] : ' Nabawi' }}</span>
        <span class="small text-muted">@if(!$r)Lihat koleksi hadith kamu @elseif($r['current']['status'] === 'returned')Ayah atau ibu meminta kamu mencuba sekali lagi @elseif($n > 1){{ $st[0] }} {{ $st[1] }}, dan {{ $n - 1 }} hadith lagi @else{{ $st[0] }} {{ ['read' => 'Jom baca hadith ini', 'understand' => 'Jom fahami maksudnya', 'memorise' => 'Jom hafal sedikit demi sedikit', 'revise' => 'Masih ingat? Jom ulang'][$r['current']['stage']] }}@endif</span>
    </span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif
