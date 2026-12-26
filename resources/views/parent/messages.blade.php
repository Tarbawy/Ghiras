@extends('layouts.app', ['title' => 'Pesanan'])
@section('content')
@php use App\Services\Messages; $picked = array_map('intval', (array) old('children', $only ? [$only] : (count($kids) === 1 ? [reset($kids)['id']] : []))); $kind = old('kind', 'hargai'); @endphp
<h1 class="h4 mb-1">💌 Pesanan kepada anak</h1>
<p class="small text-muted mb-3">Satu ayat yang ikhlas dan khusus lebih bermakna daripada pujian umum. Sebut usaha yang anda nampak.</p>
@if($kids)
<form method="post" action="{{ route('parent.messages') }}" class="g-card" data-letter>
    @csrf
    <div class="fw-semibold mb-1">Kepada</div>
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach($kids as $c)<span><input type="checkbox" class="btn-check" name="children[]" value="{{ $c['id'] }}" id="k{{ $c['id'] }}" @checked(in_array((int) $c['id'], $picked, true))><label class="btn btn-outline-primary" for="k{{ $c['id'] }}">{{ $c['avatar'] ?: '👦' }} {{ $c['name'] }}</label></span>@endforeach
    </div>
    <div class="fw-semibold mb-1">Jenis</div>
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach(Messages::KINDS as $k => [$i, $label])<span><input type="radio" class="btn-check" name="kind" value="{{ $k }}" id="j-{{ $k }}" @checked($kind === $k)><label class="btn btn-outline-primary" for="j-{{ $k }}">{{ $i }} {{ $label }}</label></span>@endforeach
    </div>
    <label class="form-label fw-semibold" for="body">Pesanan</label>
    <textarea class="form-control" id="body" name="body" rows="4" maxlength="800" required dir="auto">{{ old('body') }}</textarea>
    <div class="form-text"><b>{nama}</b> akan diganti dengan nama setiap anak.</div>
    @foreach(Messages::KINDS as $k => [$i, $label, $lines])
        <div class="my-2" data-starters="{{ $k }}" @if($k !== $kind) hidden @endif><div class="small text-muted mb-1">Idea untuk bermula:</div>
            @foreach($lines as $l)<button type="button" class="g-starter" data-starter>{{ $l }}</button>@endforeach</div>
    @endforeach
    <button class="btn btn-primary mt-2"><i class="bi bi-send"></i> Hantar</button>
</form>
@endif

<div class="g-section-title"><span>Telah dihantar</span>@if($only)<a href="{{ route('parent.messages') }}" class="small">Lihat semua anak</a>@endif</div>
@forelse($items as $m)
<div class="g-card">
    <div class="d-flex justify-content-between align-items-start gap-2">
        <div class="small text-muted">{{ $m['avatar'] ?: '👦' }} <b>{{ $m['child'] }}</b> · {{ Messages::KINDS[$m['kind']][0] ?? '' }} {{ Messages::from($m) }} · {{ tarikh($m['created_at'], false, true) }}</div>
        <form method="post" action="{{ route('parent.messages.delete', $m['id']) }}" data-confirm="Padam pesanan ini? Anak tidak akan melihatnya lagi.">@csrf<button class="btn btn-sm text-muted py-0" aria-label="Padam pesanan"><i class="bi bi-trash"></i></button></form>
    </div>
    <div class="g-pre my-1" dir="auto">{{ $m['body'] }}</div>
    <div class="small {{ $m['read_at'] ? 'text-emerald fw-bold' : 'text-muted' }}">@if($m['read_at']){{ Messages::REACTIONS[$m['reaction']][0] ?? '✓' }} {{ Messages::REACTIONS[$m['reaction']][1] ?? 'Dibaca' }}@else Belum dibalas @endif</div>
</div>
@empty
<div class="g-card g-empty"><div class="e">💌</div><div class="fw-bold">Belum ada pesanan</div></div>
@endforelse
@endsection
