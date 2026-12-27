@extends('layouts.app', ['title' => 'Permainan'])
@section('content')
@php $play = $g['state'] === 'play'; $left = sprintf('%d:%02d', intdiv($g['left'], 60), $g['left'] % 60); @endphp
<a href="{{ route('child.shop') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Kedai ganjaran</a>
<h1 class="h4 my-2">🎮 Permainan</h1>

<div class="g-hero mb-3">
    @if($g['left'] > 0)
    <div class="muted small">Baki masa bermain kamu</div>
    <div class="fs-2 fw-bold">⏱️ {{ $left }}</div>
    <div class="muted small">{{ $play ? 'Masa hanya berjalan semasa kamu bermain. Tekan jeda apabila dipanggil atau masuk waktu solat.' : 'Masa ini disimpan. ' . \App\Services\Games::hours($g) }}</div>
    @elseif($g['state'] === 'open')
    <div class="muted small">Tebus masa bermain</div>
    <div class="fs-3 fw-bold">{{ $g['minutes'] }} minit · 🪙 {{ num($g['price']) }} GP</div>
    <form method="post" action="{{ route('child.games') }}" class="my-2" data-confirm="Tebus {{ $g['minutes'] }} minit dengan {{ num($g['price']) }} GP?">@csrf<button class="btn btn-gold btn-lg w-100">Tebus sekarang</button></form>
    <div class="muted small">Baki kamu {{ num($g['free']) }} GP, tinggal {{ num($g['free'] - $g['price']) }} GP selepas ini. Boleh ditebus {{ $g['remaining'] }} kali lagi hari ini.</div>
    @elseif($g['state'] === 'short')
    <div class="fs-5 fw-bold">Kumpul {{ num($g['short']) }} GP lagi</div>
    <div class="muted small">{{ $g['minutes'] }} minit bermain memerlukan {{ num($g['price']) }} GP. Kamu boleh!</div>
    @elseif($g['state'] === 'limit')
    <div class="fs-5 fw-bold">Cukup untuk hari ini 🌿</div>
    <div class="muted small">Jumpa lagi esok, in sya Allah.</div>
    @else
    <div class="fs-5 fw-bold">Sekarang bukan waktu bermain 🌙</div>
    <div class="muted small">{{ \App\Services\Games::hours($g) }}</div>
    @endif
</div>

<div class="g-games">
    @foreach($g['games'] as $code)
    @php [$icon, $name, $about] = \App\Services\Games::LIST[$code]; @endphp
    <{{ $play ? 'a' : 'div' }} @if($play) href="{{ route('child.games.play', $code) }}" @endif class="g-game is-{{ $code }} {{ $play ? '' : 'is-off' }}">
        <span class="e">{{ $icon }}</span><span class="fw-bold d-block">{{ $name }}</span><span class="small text-muted">{{ $about }}</span>
    </{{ $play ? 'a' : 'div' }}>
    @endforeach
</div>
<p class="g-principle mt-3">Bermain itu rehat selepas berusaha. Dahulukan solat, belajar dan membantu ibu bapa. 🤲</p>
@endsection
