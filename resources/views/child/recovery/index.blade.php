@extends('layouts.app', ['title' => 'Baiki dan pulih'])
@section('content')
@php use App\Services\Recovery; @endphp
<h1 class="h4 mb-1">🔧 Baiki dan pulih</h1>
<p class="small text-muted">Semua orang pernah tersilap. Kita mengaku, meminta maaf dan membetulkannya. Di sini kamu boleh melihat GP yang ditolak, sebabnya, dan cara mendapatkannya semula.</p>
@forelse($items as $r)
    @php
        [$lbl, $ico, $cls] = Recovery::STATES[$r['state']];
        $todo = in_array($r['state'], ['assigned', 'returned'], true);
    @endphp
    <div class="g-card {{ $todo ? 'g-talk' : '' }}">
        <div class="d-flex align-items-start gap-3">
            <div class="flex-grow-1" style="min-width:0">
                <div class="fw-bold">{{ $r['reason'] }}</div>
                <div class="small text-muted">{{ tarikh($r['deducted_at']) }}@if($r['giver']) · daripada {{ $r['giver'] }}@endif</div>
            </div>
            <div class="fw-bold text-nowrap {{ in_array($r['state'], ['done', 'cancelled'], true) ? 'text-muted' : 'text-danger' }}">{{ $r['gp'] }} GP</div>
        </div>
        <span class="g-chip {{ $cls }} mt-2">{{ $ico }} {{ $lbl }}</span>
        @if($r['task'])<div class="mt-2 g-pre">🔧 {{ $r['task'] }}</div>@endif
        @if($r['state'] === 'none')<div class="small text-muted mt-2">Belum ada tugasan. Berbincanglah dengan ayah atau ibu tentang cara membetulkannya.</div>@endif
        @if((int) $r['gp'] === 0)<div class="small text-muted mt-2">GP kamu 0 ketika itu, jadi tiada mata yang ditolak.</div>@endif
        @if($r['parent_comment'])<div class="small mt-2 g-pre">💌 {{ $r['parent_comment'] }}</div>@endif
        @if($r['id'] && $r['state'] !== 'cancelled')<a href="{{ route('child.recovery.show', $r['tx_id']) }}" class="btn {{ $todo ? 'btn-primary' : 'btn-light border' }} w-100 mt-3">{{ $todo ? 'Buka tugasan' : 'Lihat' }}</a>@endif
    </div>
@empty
    <div class="g-card g-empty"><div class="e">🌿</div><div class="fw-bold">Tiada GP yang ditolak</div><div class="small">Alhamdulillah. Teruskan menjaga akhlak yang baik!</div></div>
@endforelse
@endsection
