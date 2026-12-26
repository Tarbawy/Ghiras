@extends('layouts.app', ['title' => 'Pesanan'])
@section('content')
@php use App\Services\Messages; @endphp
<h1 class="h4 mb-1">💌 Pesanan untuk kamu</h1>
<p class="small text-muted mb-3">Kata-kata daripada ayah dan ibu. Balas dengan satu sentuhan supaya mereka tahu kamu sudah membacanya.</p>
@forelse($items as $m)
<div class="g-card {{ $m['read_at'] ? '' : 'g-talk' }}">
    <div class="d-flex justify-content-between small text-muted"><span>{{ Messages::KINDS[$m['kind']][0] ?? '💌' }} {{ Messages::KINDS[$m['kind']][1] ?? 'Pesanan' }} daripada <b>{{ Messages::from($m) }}</b></span><span>{{ tarikh($m['created_at'], false, true) }}</span></div>
    <div class="g-pre fs-5 my-2" dir="auto">{{ $m['body'] }}</div>
    <form method="post" action="{{ route('child.messages.react', $m['id']) }}" class="d-flex flex-wrap gap-2">@csrf
        @foreach(Messages::REACTIONS as $k => [$e, $label])<button name="reaction" value="{{ $k }}" class="btn btn-sm {{ $m['reaction'] === $k ? 'btn-primary' : 'btn-outline-secondary' }}" @if($m['reaction'] === $k) aria-pressed="true" @endif>{{ $e }} {{ $label }}</button>@endforeach
    </form>
</div>
@empty
<div class="g-card g-empty"><div class="e">💌</div><div class="fw-bold">Belum ada pesanan</div><div class="small">Pesanan daripada ayah dan ibu akan muncul di sini.</div></div>
@endforelse
@endsection
