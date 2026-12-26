@extends('layouts.app', ['title' => 'Semak Hadith'])
@section('content')
@php
    use App\Services\Hadiths;
    use App\Services\Recordings;
    $c = $t['current'];
    $wait = ($c['status'] ?? null) === 'submitted';
    $st = $c ? Hadiths::STAGES[$c['stage']] : null;
    $any = in_array('done', array_column($t['steps'], 'status'), true);
    $past = array_reverse(array_filter($t['steps'], fn ($s) => $s['status'] === 'done'));
@endphp
<a href="{{ route('parent.hadith') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Hadith Nabawi</a>
<div class="g-card mt-2">
    <div class="d-flex align-items-center gap-3">
        <span class="fs-1">{{ $t['avatar'] ?: '👦' }}</span>
        <div class="flex-grow-1"><h1 class="h5 mb-0">{{ $t['title'] }}</h1><div class="small text-muted">{{ $t['child'] }}{{ $t['memorised'] ? ' · dihafal pada ' . tarikh($t['memorised'], false, true) : '' }}</div></div>
    </div>
    <div class="mt-3">@include('partials.hadith-steps')</div>
    @if($c)<span class="g-chip {{ Hadiths::STATES[$c['status']][1] }}">{{ $st[0] }} {{ $st[1] }}: {{ $t['place'] === 'later' ? tarikh($c['due_on'], false, true) : Hadiths::STATES[$c['status']][0] }}</span>@endif
    @if($t['stopped_at'])<span class="g-chip">⏸️ Dihentikan</span>@endif
    @if($t['note'])<div class="small mt-2">💬 {{ $t['note'] }}</div>@endif
    @if($c && $c['status'] === 'returned')<div class="g-principle g-pre mt-2">💌 {{ $c['parent_comment'] }}</div>@endif
    @unless($t['approved_at'])<div class="alert alert-warning mt-3 mb-0">Hadith ini masih draf, jadi anak tidak dapat melihatnya. <a href="{{ route('parent.hadith.edit', $t['hadith_id']) }}">Semak dan luluskan</a></div>@endunless
</div>

@if($c && $c['answer'])<div class="g-card"><div class="g-card-title">🌱 Cara {{ $t['child'] }} akan mengamalkannya</div><div class="g-pre">{{ $c['answer'] }}</div></div>@endif
@if($c && $c['audio_path'])
<div class="g-card g-player">
    <div class="g-card-title justify-content-between"><span>🎙️ Rakaman {{ $t['child'] }}</span><span class="small text-muted">{{ Recordings::duration($c['audio_secs']) }}</span></div>
    <audio controls preload="metadata" class="w-100" data-recording src="{{ rel_route('parent.hadith.audio', $c['id']) }}?v={{ strtotime($c['submitted_at']) }}"></audio>
</div>
@elseif($wait && $c['stage'] !== 'understand')
<div class="g-card small text-muted">Anak menghantar tanpa rakaman. Minta anak {{ $c['stage'] === 'read' ? 'membacanya' : 'menyebutnya tanpa melihat teks' }} di hadapan anda.</div>
@endif

<div class="g-card">
    <div class="d-flex flex-wrap justify-content-end gap-2 mb-2">@include('partials.hadith-tools', ['h' => $t])</div>
    @include('partials.hadith-text', ['h' => $t])
    @if($t['lesson'])<div class="mt-3"><div class="fw-bold small">💡 Pengajaran</div><div class="g-pre small">{{ $t['lesson'] }}</div></div>@endif
</div>

@if($c && $t['approved_at'] && !$t['stopped_at'])
<form method="post" action="{{ route('parent.hadith.review', $c['id']) }}" class="g-card">
    @csrf
    <div class="fw-bold mb-1">{{ $st[0] }} Peringkat {{ $st[1] }} · {{ $c['points'] }} XP dan GP</div>
    @unless($wait)<div class="small text-muted mb-2">{{ $c['stage'] === 'understand' ? 'Sudah berbincang maksudnya dengan anak?' : 'Anak ' . ($c['stage'] === 'read' ? 'membaca' : 'menyebut hafazannya') . ' di hadapan anda?' }} Anda boleh mengesahkannya terus.</div>@endunless
    <label class="form-label fw-semibold" for="hcm">💌 Ulasan kepada anak{{ $wait ? ' (wajib jika perlu dicuba semula)' : ' (pilihan)' }}</label>
    <textarea class="form-control mb-2" id="hcm" name="comment" rows="3" maxlength="500" placeholder="cth. MasyaAllah, bacaan kamu jelas.">{{ old('comment') }}</textarea>
    @if($c['audio_path'] && $days)<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="keep" value="1" id="hkeep"><label class="form-check-label small" for="hkeep">Simpan rakaman ini sebagai kenangan (jika tidak, ia dipadam selepas {{ $days }} hari)</label></div>@endif
    <div class="d-flex gap-2">
        <button name="action" value="approve" class="btn btn-primary btn-lg flex-grow-1">Sahkan {{ mb_strtolower($st[1]) }}</button>
        @if($wait)<button name="action" value="return" class="btn btn-outline-secondary">Cuba lagi</button>@endif
    </div>
</form>
@endif

@if($past)
<div class="g-section-title">Peringkat yang disahkan</div>
@foreach($past as $s)
<div class="g-card">
    <div class="d-flex justify-content-between"><span class="fw-bold">{{ Hadiths::STAGES[$s['stage']][0] }} {{ Hadiths::STAGES[$s['stage']][1] }}</span><span class="small text-muted">{{ tarikh($s['reviewed_at'], false, true) }} · {{ $s['points'] }} XP dan GP</span></div>
    @if($s['answer'])<div class="g-pre small mt-2">🌱 {{ $s['answer'] }}</div>@endif
    @if($s['parent_comment'])<div class="g-pre small mt-2">💌 {{ $s['parent_comment'] }}</div>@endif
    @if($s['audio_path'])
    <audio controls preload="metadata" class="w-100 mt-2" data-recording src="{{ rel_route('parent.hadith.audio', $s['id']) }}?v={{ strtotime($s['submitted_at']) }}"></audio>
    <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
        <span class="small text-muted flex-grow-1">{{ $s['keep_audio'] ? '💾 Disimpan sebagai kenangan.' : ($days ? "Dipadam secara automatik $days hari selepas disemak." : 'Rakaman tidak dipadam secara automatik.') }}</span>
        @if($days)<form method="post" action="{{ route('parent.hadith.keep', $s['id']) }}">@csrf<input type="hidden" name="keep" value="{{ $s['keep_audio'] ? 0 : 1 }}"><button class="btn btn-sm btn-light border">{{ $s['keep_audio'] ? 'Jangan simpan lagi' : 'Simpan' }}</button></form>@endif
        <form method="post" action="{{ route('parent.hadith.audio.delete', $s['id']) }}" data-confirm="Padam rakaman ini? Ia tidak boleh dikembalikan.">@csrf<button class="btn btn-sm btn-light border text-danger">Padam rakaman</button></form>
    </div>
    @endif
    @if($undo && $undo['id'] === $s['id'])<form method="post" action="{{ route('parent.hadith.reopen', $s['id']) }}" class="mt-2" data-confirm="Batalkan pengesahan ini? {{ $s['points'] }} XP dan GP akan ditarik balik.">@csrf<button class="btn btn-link btn-sm text-danger p-0">Tersilap sahkan? Batalkan pengesahan</button></form>@endif
</div>
@endforeach
@endif

<div class="text-center mt-3">
    <form method="post" action="{{ route('parent.hadith.stop', $t['id']) }}" class="d-inline">@csrf<input type="hidden" name="on" value="{{ $t['stopped_at'] ? 0 : 1 }}"><button class="btn btn-link btn-sm text-muted">{{ $t['stopped_at'] ? 'Sambung semula' : ($t['memorised'] ? 'Hentikan ulangan' : 'Hentikan latihan') }}</button></form>
    @unless($any)<form method="post" action="{{ route('parent.hadith.delete', $t['id']) }}" class="d-inline" data-confirm="Padam tugasan hadith ini bersama rakamannya?">@csrf<button class="btn btn-link btn-sm text-danger">Padam tugasan ini</button></form>@endunless
</div>
@endsection
@push('scripts')<script src="{{ asset_v('assets/js/bacaan.js') }}"></script>@endpush
