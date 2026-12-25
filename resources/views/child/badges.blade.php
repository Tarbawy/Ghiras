@extends('layouts.app', ['title' => 'Lencana saya'])
@section('content')
@php $bright = array_filter($badges, fn ($b) => !$b['dim']); $dim = array_filter($badges, fn ($b) => $b['dim']); @endphp
<h1 class="h4 mb-3">🏅 Lencana saya</h1>

<div class="g-section-title">💎 Sifat baik saya</div>
@forelse($bright as $b)
<details class="g-card g-badge-card">
    <summary>@include('partials.badge', ['b' => $b, 'plain' => true])
        <span class="flex-grow-1"><span class="fw-bold d-block">{{ $b['name'] }} <span class="g-chip">{{ \App\Services\Badges::LEVELS[$b['level']] }}</span></span><span class="small">{{ end($b['events'])['note'] }}</span></span>
        <i class="bi bi-chevron-down text-muted"></i></summary>
    <div class="mt-2 border-top">@include('partials.badge-story', ['events' => array_reverse($b['events'])])</div>
</details>
@empty
<div class="g-card g-empty small"><div class="e">🌱</div>{{ $dim ? 'Lencana kamu sedang menunggu untuk bersinar semula.' : 'Apabila ayah atau ibu melihat sifat baik kamu, lencananya akan muncul di sini.' }}</div>
@endforelse

@if($dim)
<div class="g-section-title">✨ Jom hidupkan semula</div>
@foreach($dim as $b)
<details class="g-card g-badge-card">
    <summary>@include('partials.badge', ['b' => $b, 'plain' => true])
        <span class="flex-grow-1"><span class="fw-bold d-block">{{ $b['name'] }} <span class="g-chip">{{ \App\Services\Badges::LEVELS[$b['level']] }}</span></span><span class="small d-block">{{ end($b['events'])['note'] }}</span><span class="small text-emerald fw-bold">Lencana ini masih milik kamu. Tunjukkan lagi sifat ini supaya ia bersinar.</span></span>
        <i class="bi bi-chevron-down text-muted"></i></summary>
    <div class="mt-2 border-top">@include('partials.badge-story', ['events' => array_reverse($b['events'])])</div>
</details>
@endforeach
@endif

<div class="g-section-title">🎯 Pencapaian saya</div>
<div class="g-card">
    @foreach($auto as $a)
    <div class="d-flex align-items-center gap-3 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
        @include('partials.badge', ['b' => $a, 'plain' => true, 'locked' => !$a['level']])
        <div class="flex-grow-1 small">
            <div class="fw-bold">{{ $a['name'] }}@if($a['level']) <span class="g-chip">{{ \App\Services\Badges::LEVELS[$a['level']] }}</span>@endif</div>
            <div class="text-muted">{{ $a['desc'] }}</div>
            @if($a['next'])
            <div class="progress mt-1" style="height:.5rem"><div class="progress-bar" style="width: {{ $a['pct'] }}%"></div></div>
            <div class="text-muted">{{ min($a['value'], $a['next']) }}/{{ $a['next'] }} {{ $a['unit'] }} untuk {{ \App\Services\Badges::LEVELS[$a['level'] + 1] }}</div>
            @else
            <div class="text-emerald fw-bold">MasyaAllah, tahap tertinggi!</div>
            @endif
        </div>
    </div>
    @endforeach
</div>

<p class="g-principle mt-3">Lencana ini tanda kebaikan yang ayah dan ibu lihat. Allah melihat semua kebaikan kamu, termasuk yang tiada lencana. 🤲</p>
@endsection
