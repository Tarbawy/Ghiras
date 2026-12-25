@extends('layouts.app', ['title' => $m ? 'Urus misi' : 'Misi baharu'])
@section('content')
@php
    $v = fn ($k, $def = null) => old($k, $values[$k] ?? $def);
    $again = session()->hasOldInput();
    $scope = $v('scope', 'individual');
    $picked = array_map('intval', (array) ($again ? old('children', []) : array_keys($values['members'] ?? [])));
    $rows = array_values((array) ($again ? old('t', [[]]) : ($values['tasks'] ?? [[]]))) ?: [[]];
    $ramadanOn = $again ? (bool) old('is_ramadan') : (bool) ($values['is_ramadan'] ?? false);
@endphp
<a href="{{ route('parent.missions') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Misi khas</a>
<h1 class="h4 my-2">{{ $m ? 'Urus misi' : 'Misi baharu' }}</h1>

<form method="post" class="g-card p-4" style="max-width:680px" id="mission-form" action="{{ $m ? route('parent.missions.edit', $m['id']) : route('parent.missions.create') }}">
    @csrf
    @if($locked)
        <div class="alert alert-info small">Syarat misi ini dikunci kerana ia telah tamat, dihentikan atau disahkan. Anda masih boleh mengubah nama dan pesanan, atau <a href="{{ route('parent.missions.create', ['salin' => $m['id']]) }}">salin misi ini</a> untuk syarat baharu.</div>
    @endif
    @if($values['hint'] ?? null)<div class="alert alert-info small">{{ $values['hint'] }}</div>@endif

    <div class="row g-2">
        <div class="col-3 col-sm-2 mb-3"><label class="form-label fw-semibold" for="ms-icon">Ikon</label><input class="form-control text-center fs-4 p-1" id="ms-icon" name="icon" value="{{ $v('icon', '🎯') }}" maxlength="16" autocomplete="off"></div>
        <div class="col-9 col-sm-10 mb-3"><label class="form-label fw-semibold" for="ms-title">Nama misi</label><input class="form-control" id="ms-title" name="title" value="{{ $v('title') }}" maxlength="120" required placeholder="cth. Subuh Berjemaah 7 Hari"></div>
    </div>

    @unless($locked)
    <div class="mb-3">
        <div class="form-label fw-semibold">Jenis</div>
        <div class="form-check"><input class="form-check-input" type="radio" name="scope" value="individual" id="ms1" @checked($scope !== 'group')><label class="form-check-label" for="ms1">👤 <strong>Perseorangan</strong>: setiap anak menjayakan misinya sendiri</label></div>
        <div class="form-check"><input class="form-check-input" type="radio" name="scope" value="group" id="ms2" @checked($scope === 'group')><label class="form-check-label" for="ms2">👥 <strong>Bersama</strong>: tugasan "Jumlah tertentu" dikumpulkan bersama, dan tugasan lain perlu dicukupkan oleh setiap anak</label></div>
    </div>
    <div class="mb-3">
        <div class="form-label fw-semibold">Anak</div>
        @foreach($children as $c)
        <div class="form-check"><input class="form-check-input" type="checkbox" name="children[]" value="{{ $c['id'] }}" id="mc{{ $c['id'] }}" @checked(in_array((int) $c['id'], $picked, true))><label class="form-check-label" for="mc{{ $c['id'] }}">{{ $c['avatar'] }} {{ $c['name'] }}</label></div>
        @endforeach
        <div class="form-text">Jika kemampuan anak berbeza, cipta misi berasingan dengan sasaran yang sesuai.</div>
    </div>
    <div class="row g-2">
        <div class="col-sm-6 mb-3"><label class="form-label fw-semibold" for="ms-start">Tarikh mula</label><input type="date" class="form-control" id="ms-start" name="starts_on" value="{{ $v('starts_on', today_str()) }}" required></div>
        <div class="col-sm-6 mb-3"><label class="form-label fw-semibold" for="ms-end">Tarikh akhir</label><input type="date" class="form-control" id="ms-end" name="ends_on" value="{{ $v('ends_on', date('Y-m-d', strtotime('+6 days'))) }}" required></div>
    </div>
    @if($values['hijri'] ?? false)<div class="small text-muted mb-3" style="margin-top:-.6rem">Tarikh ini anggaran kalendar Hijrah. Ubahnya mengikut pengumuman rasmi; tarikh masih boleh disunting selagi misi belum tamat.</div>@endif

    <div class="mb-3">
        <div class="form-label fw-semibold">Tugasan misi</div>
        <div data-rows data-max="{{ \App\Services\Missions::MAX_TASKS }}">
            @foreach($rows as $i => $row)@include('parent.missions._task-row', ['row' => (array) $row])@endforeach
            <template>@include('parent.missions._task-row', ['i' => '__i__', 'row' => []])</template>
        </div>
        <button type="button" class="btn btn-outline-primary btn-sm" data-row-add><i class="bi bi-plus-lg"></i> Tambah tugasan</button>
    </div>

    <div class="mb-3"><label class="form-label fw-semibold" for="ms-bonus">Bonus XP dan GP setiap anak</label><input type="number" class="form-control" style="max-width:9rem" id="ms-bonus" name="bonus" min="0" max="1000" value="{{ $v('bonus', 50) }}"><div class="form-text">Diberi sekali apabila anda mengesahkan misi. Amalan yang dipautkan tetap mendapat mata hariannya.</div></div>
    <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" name="is_ramadan" value="1" id="ms-ram" @checked($ramadanOn)><label class="form-check-label" for="ms-ram">🌙 Ini misi Ramadan<span class="small text-muted d-block">Anak yang menjayakannya menerima lencana Wira Ramadan. Ramadan {{ $ramadan[0] <= today_str() ? 'ini' : 'akan datang' }}: sekitar {{ tarikh($ramadan[0], false) }} hingga {{ tarikh($ramadan[1], false) }}.</span></label></div>
    @endunless

    <div class="mb-3"><label class="form-label fw-semibold" for="ms-note">Pesanan kepada anak (pilihan)</label><input class="form-control" id="ms-note" name="note" value="{{ $v('note') }}" maxlength="255" placeholder="cth. Niatkan kerana Allah. Ayah dan ibu sentiasa menyokong kamu."></div>
    <button class="btn btn-primary btn-lg w-100">Simpan</button>
</form>

@if($m)
<div class="g-card mt-3 d-flex flex-wrap gap-2" style="max-width:680px">
    <a href="{{ route('parent.missions.create', ['salin' => $m['id']]) }}" class="btn btn-outline-primary">Salin misi</a>
    @if(!$m['stopped_on'] && $m['ends_on'] >= today_str())
    <form method="post" action="{{ route('parent.missions.stop', $m['id']) }}" data-confirm="Hentikan misi ini sekarang? Anak yang sudah mencukupkannya tetap boleh disahkan.">@csrf<button class="btn btn-outline-secondary">Hentikan misi</button></form>
    @endif
    @unless($awarded)
    <form method="post" action="{{ route('parent.missions.delete', $m['id']) }}" data-confirm="Padam misi ini bersama semua tandanya?">@csrf<button class="btn btn-outline-danger">Padam</button></form>
    @endunless
</div>
@endif
@endsection
@push('scripts')
<script>
(function () {
    const box = document.querySelector('#mission-form [data-rows]');
    if (!box) return;
    const show = (el, on) => {
        el.classList.toggle('d-none', !on);
        el.querySelectorAll('input').forEach((i) => (i.disabled = !on));
    };
    const sync = () => box.querySelectorAll('[data-row]').forEach((r) => {
        const act = r.querySelector('[data-f="activity"]');
        const measure = r.querySelector('[data-f="measure"]').value;
        const linked = act.value !== '';
        show(r.querySelector('[data-own]'), !linked);
        show(r.querySelector('[data-target]'), ['days', 'streak', 'total'].includes(measure));
        show(r.querySelector('[data-unit]'), measure === 'total' && !linked);
        r.querySelector('[data-target-label]').textContent = measure !== 'total' ? 'Bilangan hari'
            : 'Jumlah' + (linked ? ' (' + act.selectedOptions[0].dataset.per + ')' : '');
    });
    box.addEventListener('change', sync);
    new MutationObserver(sync).observe(box, { childList: true });
    sync();
})();
</script>
@endpush
