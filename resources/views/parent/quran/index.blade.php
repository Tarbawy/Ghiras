@extends('layouts.app', ['title' => 'Bacaan al-Quran'])
@section('content')
@php use App\Services\QuranTasks; use App\Services\QuranText; use App\Services\Recordings; use App\Support\Surah; @endphp
<h1 class="h4 mb-1">📖 Bacaan al-Quran</h1>
<p class="small text-muted">Pilih petikan pendek daripada mana-mana surah. Anak membaca dan merakam suaranya, kemudian anda mendengar, mengulas dan mengesahkannya.</p>
<a href="{{ route('parent.quran.create') }}" class="btn btn-primary mb-3"><i class="bi bi-plus-lg"></i> Beri bacaan</a>

@if($board['submitted'])
<div class="g-section-title">🎧 Menunggu semakan ({{ count($board['submitted']) }})</div>
@foreach($board['submitted'] as $t)
<a href="{{ route('parent.quran.show', $t['id']) }}" class="g-card g-talk d-flex align-items-center gap-3 text-decoration-none text-body">
    <span class="fs-2">{{ $t['avatar'] ?: '👦' }}</span>
    <span class="flex-grow-1 min-w-0"><span class="fw-bold d-block">{{ $t['ref'] }}</span><span class="small text-muted">{{ $t['child'] }} · {{ tarikh($t['submitted_at'], true, true) }}{{ $t['audio_path'] ? ' · 🎙️ ' . Recordings::duration($t['audio_secs']) : ' · tanpa rakaman' }}</span></span>
    <span class="btn btn-sm btn-primary">{{ $t['audio_path'] ? 'Dengar' : 'Semak' }}</span>
</a>
@endforeach
@endif

<div class="g-section-title">📅 Sedang berjalan</div>
@forelse($board['open'] as $t)
<a href="{{ route('parent.quran.show', $t['id']) }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span class="fs-3">{{ $t['avatar'] ?: '👦' }}</span>
    <span class="flex-grow-1 min-w-0"><span class="fw-bold d-block">{{ $t['ref'] }}</span><span class="small text-muted">{{ $t['child'] }} · {{ $t['read_on'] === today_str() ? 'Hari ini' : tarikh($t['read_on'], true, true) }}</span></span>
    @if($t['status'] === 'returned')<span class="g-chip g-chip-fire">{{ QuranTasks::STATES['returned'][0] }}</span>@endif
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@empty
<div class="g-card g-empty"><div class="e">📖</div><div class="fw-bold">Tiada bacaan sekarang</div><p class="small mb-0">Mulakan dengan petikan yang pendek. Sedikit tetapi berterusan.</p></div>
@endforelse

@php $more = array_filter($children, fn ($c) => isset($next[$c['id']])); @endphp
@if($more)
<div class="g-section-title">➡️ Sambung bacaan</div>
<div class="g-card d-flex flex-wrap gap-2">
    @foreach($more as $c)@php $x = $next[$c['id']]; @endphp
    <a class="btn btn-sm btn-light border" href="{{ route('parent.quran.create', ['anak' => $c['id'], 'surah' => $x['surah'], 'dari' => $x['from']]) }}">{{ $c['avatar'] }} {{ $c['name'] }}: {{ Surah::name($x['surah']) }} dari ayat {{ $x['from'] }}</a>
    @endforeach
</div>
@endif

@if($board['done'])
<details class="g-card mt-3">
    <summary class="fw-bold">Bacaan yang telah disahkan</summary>
    @foreach($board['done'] as $t)
    <a href="{{ route('parent.quran.show', $t['id']) }}" class="d-flex align-items-center gap-2 py-2 border-top text-decoration-none text-body {{ $loop->first ? 'mt-2' : '' }}">
        <span class="fs-4">{{ $t['avatar'] ?: '👦' }}</span>
        <span class="small flex-grow-1"><span class="fw-semibold d-block">{{ $t['ref'] }}</span><span class="text-muted">{{ $t['child'] }} · {{ tarikh($t['reviewed_at'], false, true) }}{{ $t['audio_path'] ? ($t['keep_audio'] ? ' · 💾 disimpan' : ' · 🎙️') : '' }}</span></span>
        <i class="bi bi-chevron-right text-muted"></i>
    </a>
    @endforeach
</details>
@endif

<details class="g-card mt-3">
    <summary class="fw-bold">⚙️ Had bacaan dan simpanan rakaman</summary>
    <form method="post" action="{{ route('parent.quran.settings') }}" class="mt-3" style="max-width:520px">
        @csrf
        <div class="small text-muted mb-2">Had satu sesi diukur mengikut panjang teks, kerana ada ayat yang sangat panjang.</div>
        @foreach($children as $c)
        <div class="d-flex align-items-center gap-2 mb-2">
            <label class="flex-grow-1 fw-semibold" for="ql{{ $c['id'] }}">{{ $c['avatar'] }} {{ $c['name'] }}</label>
            <select class="form-select w-auto" id="ql{{ $c['id'] }}" name="limit[{{ $c['id'] }}]">@foreach(QuranText::LIMITS as $k => $l)<option value="{{ $k }}" @selected((int) $c['quran_limit'] === $k)>{{ $l }}</option>@endforeach</select>
        </div>
        @endforeach
        <div class="d-flex align-items-center gap-2 my-3">
            <label class="flex-grow-1 fw-semibold" for="qdays">Padam rakaman selepas disemak <span class="small text-muted fw-normal">(al-Quran dan hadith)</span></label>
            <select class="form-select w-auto" id="qdays" name="audio_days">@foreach(QuranTasks::AUDIO_DAYS as $k => $l)<option value="{{ $k }}" @selected($days === $k)>{{ $l }}</option>@endforeach</select>
        </div>
        <button class="btn btn-primary">Simpan</button>
    </form>
</details>
@endsection
