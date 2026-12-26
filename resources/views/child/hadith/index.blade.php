@extends('layouts.app', ['title' => 'Hadith saya'])
@section('content')
@php use App\Services\Hadiths; @endphp
<h1 class="h4 mb-3">📜 Hadith saya</h1>
@foreach(['now' => null, 'sent' => '⏳ Menunggu ayah atau ibu', 'later' => '📅 Akan datang'] as $k => $title)
    @if($title && $board[$k])<div class="g-section-title">{{ $title }}</div>@endif
    @foreach($board[$k] as $t)
    @php $c = $t['current']; $st = Hadiths::STAGES[$c['stage']]; @endphp
    <a href="{{ route('child.hadith.show', $t['id']) }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body {{ $k === 'later' ? 'opacity-75' : '' }} {{ $c['status'] === 'returned' ? 'g-talk' : '' }}">
        <span class="fs-2">{{ $t['icon'] ?: '📜' }}</span>
        <span class="flex-grow-1 min-w-0">
            <span class="fw-bold d-block">{{ $t['title'] }}</span>
            <span class="small text-muted">{{ $st[0] }} {{ $st[1] }} · @if($c['status'] === 'returned')cuba sekali lagi, lihat pesanan ayah atau ibu @elseif($k === 'later'){{ tarikh($c['due_on'], true, true) }} @elseif($k === 'sent')sudah dihantar @elseif($c['stage'] === 'revise')masa untuk mengulang @else peringkat {{ $c['seq'] }} daripada 3 @endif</span>
        </span>
        <i class="bi bi-chevron-right text-muted"></i>
    </a>
    @endforeach
    @if($k === 'now' && !$board['now'])
    <div class="g-card g-empty"><div class="e">🌿</div><div class="fw-bold">Tiada latihan hadith yang menunggu kamu</div><p class="small mb-0">{{ $board['memorised'] ? 'Kamu boleh membuka koleksi di bawah dan mengulang bila-bila masa.' : 'Ayah atau ibu akan memilih hadith pertama untuk kamu.' }}</p></div>
    @endif
@endforeach

@if($board['memorised'])
<div class="g-section-title">🌟 Koleksi hadith saya ({{ count($board['memorised']) }})</div>
@foreach($board['memorised'] as $t)
<a href="{{ route('child.hadith.show', $t['id']) }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span class="fs-2">{{ $t['icon'] ?: '📜' }}</span>
    <span class="flex-grow-1 min-w-0"><span class="fw-bold d-block">{{ $t['title'] }}</span><span class="small text-muted">Dihafal pada {{ tarikh($t['memorised'], false, true) }}{{ $t['place'] === 'later' ? ' · ulang pada ' . tarikh($t['current']['due_on'], false, true) : '' }}</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endforeach
@endif
@endsection
