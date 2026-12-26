@extends('layouts.app', ['title' => 'Laporan'])
@section('content')
<h1 class="h4 mb-1">📊 Laporan</h1>
<p class="small text-muted mb-3">{{ \App\Services\Reports::label('bulan', date('Y-m-01'), date('Y-m-t')) }}. Setiap anak dibandingkan dengan dirinya sendiri sahaja.</p>
@forelse($items as [$c, $r])
<a href="{{ route('parent.reports.show', $c['id']) }}" class="g-card g-child-card d-flex align-items-center gap-3">
    <div class="g-avatar">{{ $c['avatar'] ?: '👦' }}</div>
    <div class="flex-grow-1"><div class="fw-bold">{{ $c['name'] }}</div>
        <div class="small text-muted">@if($r['pct'] === null)Belum ada rekod bulan ini @elseif($r['delta'] !== null)@include('partials.delta', ['v' => $r['delta']]) berbanding bulan lalu @else Bulan pertama direkod @endif</div></div>
    <div class="g-ring" style="--p: {{ $r['pct'] ?? 0 }}; --s: 56px"><span>{{ $r['pct'] === null ? '–' : $r['pct'] . '%' }}</span></div>
</a>
@empty
<div class="g-card g-empty"><div class="e">🌰</div><div class="fw-bold">Belum ada profil anak</div><a href="{{ route('parent.children.create') }}" class="btn btn-primary mt-2">Tambah anak</a></div>
@endforelse
@endsection
