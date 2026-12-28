@extends('layouts.app', ['title' => 'Kedai GP'])
@section('content')
<h1 class="h4 mb-1">🛍️ Kedai GP</h1>
<p class="small text-muted">Anak memohon ganjaran dengan GP yang dikumpulnya. GP hanya ditolak selepas anda meluluskan. Permainan 🎮 terus boleh dimainkan selepas ditebus. XP dan tahap pokok tidak berkurang.</p>
<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="{{ route('parent.shop.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Tambah item</a>
    <a href="{{ route('parent.games') }}" class="btn btn-outline-primary">🎮 Had masa bermain{{ $gamesOn ? '' : ' (ditutup)' }}</a>
    <a href="{{ route('parent.together') }}" class="btn btn-outline-primary">🤝 Main bersama</a>
</div>

@if($pending)
<div class="g-section-title">⏳ Menunggu kelulusan ({{ count($pending) }})</div>
@foreach($pending as $r)
@php $enough = $gp[$r['child_id']] >= (int) $r['price']; @endphp
<div class="g-card">
    <div class="d-flex gap-3">
        <span style="font-size:2rem;line-height:1.1">{{ $r['icon'] }}</span>
        <div class="flex-grow-1 min-w-0">
            <div class="fw-bold">{{ $r['name'] }}</div>
            <div class="small text-muted">{{ $r['avatar'] }} {{ $r['child'] }} · {{ tarikh(substr($r['created_at'], 0, 10), false, true) }}</div>
            @if($r['child_note'])<div class="small">💬 {{ $r['child_note'] }}</div>@endif
            <div class="small mt-1"><strong class="text-gold">🪙 {{ num($r['price']) }} GP</strong> · Baki anak {{ num($gp[$r['child_id']]) }} GP{{ $enough ? ', tinggal ' . num($gp[$r['child_id']] - $r['price']) . ' GP selepas ini' : '' }}</div>
            @unless($enough)<div class="small text-danger">Baki GP anak tidak lagi mencukupi. Permohonan ini belum boleh diluluskan.</div>@endunless
        </div>
    </div>
    <form method="post" action="{{ route('parent.shop.decide', $r['id']) }}" class="mt-3">
        @csrf
        <label class="form-label small fw-semibold mb-1" for="sm{{ $r['id'] }}">Pesanan kepada anak (wajib jika belum diluluskan)</label>
        {{-- textarea: Enter tidak menghantar borang, supaya sebab penolakan tidak tersilap menjadi kelulusan --}}
        <textarea class="form-control mb-2" id="sm{{ $r['id'] }}" name="message" rows="2" maxlength="255" placeholder="cth. Syabas, kamu rajin mengumpulnya!"></textarea>
        <div class="d-flex gap-2">
            <button name="action" value="approve" class="btn btn-gold flex-grow-1" @disabled(!$enough)>Luluskan</button>
            <button name="action" value="reject" class="btn btn-outline-secondary">Belum boleh</button>
        </div>
    </form>
</div>
@endforeach
@endif

@if($owed)
<div class="g-section-title">🎁 Diluluskan, belum diserahkan ({{ count($owed) }})</div>
@foreach($owed as $r)
<div class="g-card d-flex flex-wrap align-items-center gap-2">
    <span class="fs-3">{{ $r['icon'] }}</span>
    <div class="flex-grow-1 min-w-0">
        <div class="fw-bold">{{ $r['name'] }}</div>
        <div class="small text-muted">{{ $r['avatar'] }} {{ $r['child'] }} · {{ num($r['price']) }} GP · diluluskan {{ tarikh(substr($r['decided_at'], 0, 10), false, true) }}</div>
    </div>
    <div class="d-flex gap-2">
        <form method="post" action="{{ route('parent.shop.give', $r['id']) }}">@csrf<button class="btn btn-sm btn-primary">Sudah diserahkan</button></form>
        <form method="post" action="{{ route('parent.shop.refund', $r['id']) }}" data-confirm="Batalkan tebusan ini dan kembalikan {{ num($r['price']) }} GP?">@csrf<button class="btn btn-sm btn-light border">Batal</button></form>
    </div>
</div>
@endforeach
@endif

<div class="g-section-title">🏷️ Item dalam kedai</div>
@forelse($items as $i)
<a href="{{ route('parent.shop.edit', $i['id']) }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body {{ $i['is_active'] ? '' : 'opacity-50' }}">
    <span class="fs-2">{{ $i['icon'] }}</span>
    <span class="flex-grow-1 min-w-0">
        <span class="fw-bold d-block">{{ $i['name'] }}@if($i['game']) <span class="small" title="Permainan">🎮</span>@endif</span>
        @if($i['game'])
        <span class="small d-block">{{ $i['minutes'] }} minit · {{ jam($i['opens_at']) }} hingga {{ jam($i['closes_at']) }}</span>
        @php $over = array_intersect_key($names, array_filter($limits, fn ($m, $c) => $m < $i['minutes'] && ($i['for_all'] || in_array($c, $i['children'], true)), ARRAY_FILTER_USE_BOTH)); @endphp
        @if($over)<span class="small d-block text-danger">Melebihi had sehari {{ implode(', ', $over) }}, jadi belum boleh ditebus.</span>@endif
        @endif
        @if($i['note'])<span class="small d-block">{{ $i['note'] }}</span>@endif
        <span class="small text-muted">{{ $i['for_all'] ? 'Semua anak' : implode(', ', array_intersect_key($names, array_flip($i['children']))) }}{{ $i['limit_per'] ? ' · ' . \App\Services\Shop::LIMITS[$i['limit_per']] : '' }}{{ $i['is_active'] ? '' : ' · Disembunyikan' }}</span>
    </span>
    <span class="g-chip g-chip-gold text-nowrap">🪙 {{ num($i['price']) }}</span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@empty
<div class="g-card g-empty"><div class="e">🛍️</div><div class="fw-bold">Kedai masih kosong</div><p class="small mb-0">Mulakan dengan dua atau tiga ganjaran kecil. Masa bersama dan peluang memilih lebih bermakna daripada barangan.</p></div>
@endforelse

@if($history)
<details class="g-card mt-3">
    <summary class="fw-bold">Sejarah tebusan</summary>
    @foreach($history as $r)
    <div class="d-flex align-items-center gap-2 py-2 border-top {{ $loop->first ? 'mt-2' : '' }}">
        <span class="fs-4">{{ $r['icon'] }}</span>
        <div class="small flex-grow-1">
            <div class="fw-semibold">{{ $r['name'] }} · {{ num($r['price']) }} GP</div>
            <div class="text-muted">{{ $r['avatar'] }} {{ $r['child'] }} · {{ \App\Services\Shop::STATES[$r['state']][0] }} · {{ tarikh(substr($r['given_at'] ?? $r['decided_at'] ?? $r['updated_at'], 0, 10), false, true) }}</div>
            @if($r['message'])<div>💌 {{ $r['message'] }}</div>@endif
        </div>
        @if($r['state'] === 'given')
        <form method="post" action="{{ route('parent.shop.refund', $r['id']) }}" data-confirm="Batalkan tebusan ini dan kembalikan {{ num($r['price']) }} GP?">@csrf<button class="btn btn-sm btn-light border">Batal</button></form>
        @endif
    </div>
    @endforeach
</details>
@endif
<p class="g-principle mt-3">Kasih sayang dan masa bersama tetap diberi tanpa syarat. Kedai ini hanya untuk istimewa tambahan yang diusahakan anak.</p>
@endsection
