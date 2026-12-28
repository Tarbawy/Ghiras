@extends('layouts.app', ['title' => 'Permainan'])
@section('content')
@php $play = $g['state'] === 'play'; $left = sprintf('%d:%02d', intdiv($g['left'], 60), $g['left'] % 60); @endphp
<a href="{{ route('child.shop') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Kedai GP</a>
<h1 class="h4 my-2">🎮 Permainan</h1>

<div class="g-hero mb-3">
    <div class="muted small">Baki masa bermain kamu</div>
    <div class="fs-2 fw-bold">⏱️ {{ $left }}</div>
    <div class="muted small">{{ $play ? 'Masa hanya berjalan semasa kamu bermain. Tekan jeda apabila dipanggil atau masuk waktu solat.' : 'Masa ini disimpan. ' . \App\Services\Games::hours($g) }}</div>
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
