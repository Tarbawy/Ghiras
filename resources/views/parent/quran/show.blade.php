@extends('layouts.app', ['title' => 'Semak Bacaan'])
@section('content')
@php use App\Services\QuranTasks; use App\Services\Recordings; [$lbl, $cls] = QuranTasks::STATES[$t['status']]; $wait = $t['status'] === 'submitted'; $done = $t['status'] === 'done'; @endphp
<a href="{{ route('parent.quran') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Bacaan al-Quran</a>
<div class="g-card mt-2">
    <div class="d-flex align-items-center gap-3">
        <span class="fs-1">{{ $t['avatar'] ?: '👦' }}</span>
        <div class="flex-grow-1"><h1 class="h5 mb-0">{{ $t['ref'] }}</h1><div class="small text-muted">{{ $t['child'] }} · {{ tarikh($t['read_on']) }} · {{ $t['points'] }} XP dan GP</div></div>
    </div>
    <span class="g-chip {{ $cls }} mt-2">{{ $lbl }}</span>
    @if($t['note'])<div class="small mt-2">💬 {{ $t['note'] }}</div>@endif
    @if($t['parent_comment'])<div class="g-principle g-pre mt-2">💌 {{ $t['parent_comment'] }}</div>@endif
</div>

@if($t['audio_path'])
<div class="g-card g-player">
    <div class="g-card-title justify-content-between"><span>🎙️ Rakaman {{ $t['child'] }}</span><span class="small text-muted">{{ Recordings::duration($t['audio_secs']) }}</span></div>
    <audio controls preload="metadata" class="w-100" data-recording src="{{ rel_route('parent.quran.audio', $t['id']) }}?v={{ strtotime($t['submitted_at']) }}"></audio>
    @unless($wait)
    <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
        <span class="small text-muted flex-grow-1">{{ $t['keep_audio'] ? '💾 Disimpan sebagai kenangan.' : ($days ? 'Dipadam secara automatik ' . $days . ' hari selepas disemak.' : 'Rakaman tidak dipadam secara automatik.') }}</span>
        @if($days)<form method="post" action="{{ route('parent.quran.keep', $t['id']) }}">@csrf<input type="hidden" name="keep" value="{{ $t['keep_audio'] ? 0 : 1 }}"><button class="btn btn-sm btn-light border">{{ $t['keep_audio'] ? 'Jangan simpan lagi' : 'Simpan' }}</button></form>@endif
        <form method="post" action="{{ route('parent.quran.audio.delete', $t['id']) }}" data-confirm="Padam rakaman ini? Ia tidak boleh dikembalikan.">@csrf<button class="btn btn-sm btn-light border text-danger">Padam rakaman</button></form>
    </div>
    @endunless
</div>
@elseif($wait)
<div class="g-card small text-muted">Anak menghantar bacaan ini tanpa rakaman. Minta anak membacanya di hadapan anda.</div>
@endif

<div class="g-card">
    <div class="d-flex flex-wrap justify-content-end gap-2 mb-2">@include('partials.quran-tools')</div>
    @include('partials.quran-passage')
    @include('partials.quran-no-translation')
</div>

@unless($done)
<form method="post" action="{{ route('parent.quran.review', $t['id']) }}" class="g-card">
    @csrf
    @unless($wait)<div class="small text-muted mb-2">Anak membaca di hadapan anda? Anda boleh mengesahkannya terus tanpa rakaman.</div>@endunless
    <label class="form-label fw-semibold" for="qcm">💌 Ulasan kepada anak{{ $wait ? ' (wajib jika perlu dibaca semula)' : ' (pilihan)' }}</label>
    <textarea class="form-control mb-2" id="qcm" name="comment" rows="3" maxlength="500" placeholder="cth. MasyaAllah, bacaan kamu semakin jelas. Panjangkan sedikit mad pada ayat 14.">{{ old('comment') }}</textarea>
    @if($t['audio_path'] && $days)<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="keep" value="1" id="qkeep"><label class="form-check-label small" for="qkeep">Simpan rakaman ini sebagai kenangan (jika tidak, ia dipadam selepas {{ $days }} hari)</label></div>@endif
    <div class="d-flex gap-2">
        <button name="action" value="approve" class="btn btn-primary btn-lg flex-grow-1">Sahkan bacaan</button>
        @if($wait)<button name="action" value="return" class="btn btn-outline-secondary">Baca semula</button>@endif
    </div>
</form>
<form method="post" action="{{ route('parent.quran.delete', $t['id']) }}" class="text-center mt-3" data-confirm="Padam tugasan bacaan ini{{ $t['audio_path'] ? ' bersama rakamannya' : '' }}?">@csrf<button class="btn btn-link btn-sm text-danger">Padam tugasan ini</button></form>
@else
<form method="post" action="{{ route('parent.quran.reopen', $t['id']) }}" class="text-center mt-3" data-confirm="Batalkan pengesahan ini? {{ $t['points'] }} XP dan GP akan ditarik balik.">@csrf<button class="btn btn-link btn-sm text-danger">Tersilap sahkan? Batalkan pengesahan</button></form>
@endunless
@endsection
@push('scripts')<script src="{{ asset_v('assets/js/bacaan.js') }}"></script>@endpush
