@extends('layouts.app', ['title' => 'Ganjaran saya'])
@section('content')
<h1 class="h4 mb-3">🎁 Ganjaran saya</h1>

@if($board['waiting'])
<div class="g-section-title">🎉 Sudah tercapai</div>
@foreach($board['waiting'] as $u)
<div class="g-card">@include('partials.reward-progress', ['forChild' => (int) $c['id']])</div>
@endforeach
@endif

<div class="g-section-title">🎯 Sedang diusahakan</div>
@forelse($board['running'] as $u)
<div class="g-card">@include('partials.reward-progress', ['forChild' => (int) $c['id']])</div>
@empty
<div class="g-card g-empty small"><div class="e">🌱</div>Tiada sasaran ganjaran buat masa ini. Teruskan kebaikan, setiap usaha kamu dilihat Allah.</div>
@endforelse

@if($board['upcoming'])
<div class="g-section-title">📅 Akan datang</div>
@foreach($board['upcoming'] as $u)
<div class="g-card">@include('partials.reward-progress', ['forChild' => (int) $c['id']])</div>
@endforeach
@endif

@if($given)
<div class="g-section-title">🏆 Ganjaran yang telah diterima</div>
<div class="g-card">
    @foreach($given as $w)
    <div class="d-flex gap-3 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
        <span class="fs-3">{{ $w['icon'] }}</span>
        <div class="small flex-grow-1">
            <div class="fw-bold">{{ $w['reward'] }}</div>
            <div class="text-muted">{{ $w['title'] }} · {{ num($w['gp']) }} GP{{ $w['scope'] === 'group' ? ' bersama kumpulan' : '' }} · {{ tarikh(substr($w['created_at'], 0, 10), false) }}</div>
            @if($w['message'])<div class="mt-1">💌 {{ $w['message'] }}</div>@endif
        </div>
    </div>
    @endforeach
</div>
@endif

<p class="g-principle mt-3">Ganjaran ini tanda kasih dan penghargaan ayah dan ibu. GP dan XP kamu tidak berkurang apabila menerimanya. Ganjaran yang paling besar ialah reda Allah. 🤲</p>
@endsection
