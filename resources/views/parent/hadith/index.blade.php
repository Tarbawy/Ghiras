@extends('layouts.app', ['title' => 'Hadith Nabawi'])
@section('content')
@php
    use App\Services\Hadiths;
    use App\Services\Recordings;
    $line = fn ($t) => ($t['current'] ? Hadiths::STAGES[$t['current']['stage']][0] . ' ' . Hadiths::STAGES[$t['current']['stage']][1] : '');
@endphp
<h1 class="h4 mb-1">📜 Hadith Nabawi</h1>
<p class="small text-muted">Anak membaca hadith pendek, memahami maksudnya, kemudian menghafalnya. Hadith yang sudah dihafal masuk ke koleksinya dan muncul semula sekali-sekala untuk diulang.</p>
<div class="d-flex flex-wrap gap-2 mb-3">
    @if($approved)<a href="{{ route('parent.hadith.assign') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Beri hadith</a>@endif
    <a href="{{ route('parent.hadith.library') }}" class="btn {{ $approved ? 'btn-light border' : 'btn-primary' }}"><i class="bi bi-collection"></i> Koleksi keluarga ({{ $approved }} diluluskan)</a>
</div>
@if($drafts)
<a href="{{ route('parent.hadith.library') }}" class="g-principle d-block text-decoration-none text-body mb-3">🔎 <strong>{{ $drafts }} hadith menunggu semakan anda.</strong> Terjemahan dan pengajarannya masih draf. Anak hanya melihat hadith yang telah anda luluskan.</a>
@endif

@if($board['sent'])
<div class="g-section-title">🎧 Menunggu semakan ({{ count($board['sent']) }})</div>
@foreach($board['sent'] as $t)
<a href="{{ route('parent.hadith.show', $t['id']) }}" class="g-card g-talk d-flex align-items-center gap-3 text-decoration-none text-body">
    <span class="fs-2">{{ $t['avatar'] ?: '👦' }}</span>
    <span class="flex-grow-1 min-w-0"><span class="fw-bold d-block">{{ $t['title'] }}</span><span class="small text-muted">{{ $t['child'] }} · {{ $line($t) }} · {{ tarikh($t['current']['submitted_at'], true, true) }}{{ $t['current']['audio_path'] ? ' · 🎙️ ' . Recordings::duration($t['current']['audio_secs']) : '' }}</span></span>
    <span class="btn btn-sm btn-primary">{{ $t['current']['audio_path'] ? 'Dengar' : 'Semak' }}</span>
</a>
@endforeach
@endif

<div class="g-section-title">📅 Sedang berjalan</div>
@php $running = array_merge($board['now'], array_filter($board['later'], fn ($t) => !$t['memorised'])); @endphp
@forelse($running as $t)
<a href="{{ route('parent.hadith.show', $t['id']) }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span class="fs-3">{{ $t['avatar'] ?: '👦' }}</span>
    <span class="flex-grow-1 min-w-0"><span class="fw-bold d-block">{{ $t['title'] }}</span><span class="small text-muted">{{ $t['child'] }} · {{ $line($t) }}{{ $t['place'] === 'later' ? ' · ' . tarikh($t['current']['due_on'], true, true) : '' }}</span></span>
    @if(!$t['approved_at'])<span class="g-chip g-chip-fire">Draf, tersembunyi</span>@elseif($t['current']['status'] === 'returned')<span class="g-chip g-chip-fire">{{ Hadiths::STATES['returned'][0] }}</span>@endif
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@empty
<div class="g-card g-empty"><div class="e">📜</div><div class="fw-bold">Tiada latihan hadith sekarang</div><p class="small mb-0">Mulakan dengan satu hadith yang paling pendek.</p></div>
@endforelse

<div class="g-section-title">🌟 Koleksi hafazan anak</div>
@php $known = array_filter(array_merge(...array_values($board)), fn ($t) => $t['memorised']); @endphp
@foreach($children as $c)
@php $mine = array_filter($known, fn ($t) => (int) $t['child_id'] === (int) $c['id']); @endphp
<details class="g-card">
    <summary class="fw-bold">{{ $c['avatar'] }} {{ $c['name'] }} <span class="small text-muted fw-normal">· {{ count($mine) }} dihafal, {{ $counts[$c['id']]['learning'] ?? 0 }} sedang dipelajari</span></summary>
    @forelse($mine as $t)
    <a href="{{ route('parent.hadith.show', $t['id']) }}" class="d-flex align-items-center gap-2 py-2 border-top text-decoration-none text-body {{ $loop->first ? 'mt-2' : '' }}">
        <span class="fs-4">{{ $t['icon'] ?: '📜' }}</span>
        <span class="small flex-grow-1"><span class="fw-semibold d-block">{{ $t['title'] }}</span><span class="text-muted">Dihafal {{ tarikh($t['memorised'], false, true) }}{{ $t['stopped_at'] ? ' · ulangan dihentikan' : ($t['place'] === 'later' ? ' · ulang ' . tarikh($t['current']['due_on'], false, true) : ' · sedang diulang') }}</span></span>
        <i class="bi bi-chevron-right text-muted"></i>
    </a>
    @empty
    <p class="small text-muted mt-2 mb-0">Belum ada hadith yang disahkan hafazannya.</p>
    @endforelse
</details>
@endforeach

@php $stopped = array_filter($board['stopped'], fn ($t) => !$t['memorised']); @endphp
@if($stopped)
<details class="g-card mt-3">
    <summary class="fw-bold">⏸️ Latihan yang dihentikan ({{ count($stopped) }})</summary>
    @foreach($stopped as $t)<a href="{{ route('parent.hadith.show', $t['id']) }}" class="d-block small py-2 border-top text-decoration-none text-body {{ $loop->first ? 'mt-2' : '' }}">{{ $t['avatar'] }} {{ $t['child'] }} · {{ $t['title'] }}</a>@endforeach
</details>
@endif
<p class="small text-muted mt-3">Rakaman hadith dipadam mengikut tempoh yang sama seperti rakaman al-Quran. <a href="{{ route('parent.quran') }}">Ubah tempoh di halaman Bacaan al-Quran</a>.</p>
@endsection
