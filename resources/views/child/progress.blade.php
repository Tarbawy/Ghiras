@extends('layouts.app', ['title' => 'Prestasi saya'])
@section('content')
<h1 class="h4 mb-1">📊 Prestasi saya</h1>
<p class="small text-muted mb-3">Bandingkan diri kamu dengan diri kamu yang dahulu, bukan dengan orang lain.</p>
<div class="g-tabs">
    @foreach(['minggu' => 'Minggu', 'bulan' => 'Bulan'] as $k => $label)<a href="?jenis={{ $k }}" class="{{ $k === $r['type'] ? 'active' : '' }}" @if($k === $r['type']) aria-current="page" @endif>{{ $label }}</a>@endforeach
</div>
@include('partials.report-body', ['r' => $r, 'kid' => true])
@php $top = array_slice(array_filter($r['acts'], fn ($a) => $a['pct'] > 0), 0, 3); @endphp
@if($top)
<div class="g-card"><div class="g-card-title">💪 Paling istiqamah</div><ul class="g-list">
    @foreach($top as $a)<li class="g-item"><div class="emoji">{{ $a['icon'] }}</div><div class="body"><div class="name">{{ $a['name'] }}</div></div><b>{{ $a['pct'] }}%</b></li>@endforeach
</ul></div>
@endif
@include('partials.report-wins')
<a href="{{ route('child.reflections') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body"><span style="font-size:2rem">🌙</span><span class="flex-grow-1"><span class="fw-bold d-block">Muhasabah</span><span class="small text-muted">Apa satu perkara kecil yang boleh kamu perbaiki esok?</span></span><i class="bi bi-chevron-right text-muted"></i></a>
<p class="g-principle mt-3">Nombor ini hanya membantu kamu melihat usaha. Allah melihat niat dan kesungguhan kamu.</p>
@endsection
