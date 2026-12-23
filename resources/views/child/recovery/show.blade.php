@extends('layouts.app', ['title' => 'Baiki dan pulih'])
@section('content')
@php
    use App\Services\Recovery;
    [$lbl, $ico, $cls] = Recovery::STATES[$r['state']];
    $gp = abs((int) $r['gp']);
@endphp
<a href="{{ route('child.recovery') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Baiki dan pulih</a>
<div class="g-card mt-2">
    <div class="d-flex gap-3"><h1 class="h5 flex-grow-1 mb-0">{{ $r['reason'] }}</h1><div class="fw-bold text-nowrap {{ $r['state'] === 'done' ? 'text-muted' : 'text-danger' }}">{{ $r['gp'] }} GP</div></div>
    <div class="small text-muted">{{ tarikh($r['deducted_at']) }}</div>
    <span class="g-chip {{ $cls }} mt-2">{{ $ico }} {{ $lbl }}</span>
</div>
<div class="g-card">
    <div class="g-card-title">🔧 Tugasan kamu</div>
    <div class="g-pre fs-5 fw-semibold">{{ $r['task'] }}</div>
    @if($r['guidance'])<div class="g-principle g-pre mt-2">💌 {{ $r['guidance'] }}</div>@endif
    @if($r['due_on'] && $r['state'] !== 'done')<div class="small text-muted mt-2">📅 Sebaiknya siap sebelum {{ tarikh($r['due_on']) }}</div>@endif
</div>
@if($r['parent_comment'])
<div class="g-card g-talk"><div class="fw-bold">💌 Kata-kata ayah atau ibu</div><div class="g-pre">{{ $r['parent_comment'] }}</div></div>
@endif

@if($r['state'] === 'done')
    <div class="g-card text-center">
        <div style="font-size:2.5rem">🌱</div>
        <div class="fw-bold">Alhamdulillah! Kamu telah membetulkannya.</div>
        @if($gp)<div class="small text-muted">{{ $gp }} GP telah dikembalikan.</div>@endif
    </div>
    @if($r['reflection'])<div class="g-card">@include('partials.reflection', ['reflection' => $r['reflection']])</div>@endif
@else
<form method="post" action="{{ route('child.recovery.show', $r['tx_id']) }}" class="g-card">
    @csrf
    @if($r['needs_reflection'])
        <div class="g-card-title">🪞 Selepas membuat tugasan, ceritakan</div>
        @foreach(Recovery::QUESTIONS as $k => [$qi, $q, $eg])
            <label class="form-label fw-semibold" for="q-{{ $k }}">{{ $qi }} {{ $q }}</label>
            <textarea class="form-control mb-3" id="q-{{ $k }}" name="q[{{ $k }}]" rows="2" maxlength="500" dir="auto" required placeholder="{{ $eg }}">{{ old("q.$k", $r['reflection'][$k] ?? '') }}</textarea>
        @endforeach
    @else
        <p class="mb-3">Sudah selesai? Beritahu ayah atau ibu dengan menekan butang ini.</p>
    @endif
    <button class="btn btn-primary btn-lg w-100">{{ $r['state'] === 'submitted' ? 'Kemas kini' : 'Saya sudah siapkan' }}</button>
    <div class="small text-muted mt-2">👀 Ayah dan ibu akan membacanya.{{ $gp ? " Selepas disahkan, $gp GP kamu dikembalikan." : '' }}</div>
</form>
@endif
@endsection
