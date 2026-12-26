@extends('layouts.app', ['title' => 'Beri Hadith'])
@section('content')
@php
    use App\Services\Hadiths;
    use App\Services\QuranTasks;
    $picked = session()->hasOldInput() ? array_map('intval', (array) old('children', [])) : (count($children) === 1 ? [(int) $children[0]['id']] : []);
    $sel = (int) old('hadith', $pick);
@endphp
<a href="{{ route('parent.hadith') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Hadith Nabawi</a>
<h1 class="h4 my-2">Beri hadith</h1>
@if(!$hadiths)
<div class="g-card g-empty"><div class="e">🔎</div><div class="fw-bold">Belum ada hadith yang diluluskan</div><p class="small">Semak dan luluskan sekurang-kurangnya satu hadith dahulu.</p><a href="{{ route('parent.hadith.library') }}" class="btn btn-primary">Buka koleksi ({{ $drafts }} draf)</a></div>
@else
<form method="post" action="{{ route('parent.hadith.assign') }}" class="g-card p-4" style="max-width:720px">
    @csrf
    <div class="mb-3">
        <label class="form-label fw-semibold" for="ha-h">Hadith</label>
        <select class="form-select" id="ha-h" name="hadith" required>
            <option value="">Pilih hadith (paling pendek dahulu)</option>
            @foreach($hadiths as $h)<option value="{{ $h['id'] }}" @selected($sel === (int) $h['id'])>{{ $h['icon'] }} {{ $h['title'] }} ({{ count(Hadiths::words($h['matn'])) }} perkataan)</option>@endforeach
        </select>
        @if($drafts)<div class="form-text">{{ $drafts }} hadith lagi masih draf. <a href="{{ route('parent.hadith.library') }}">Semak koleksi</a></div>@endif
    </div>
    <div class="mb-3">
        <div class="form-label fw-semibold">Untuk siapa?</div>
        @foreach($children as $c)
        <div class="form-check py-1">
            <input class="form-check-input" type="checkbox" name="children[]" value="{{ $c['id'] }}" id="hc{{ $c['id'] }}" @checked(in_array((int) $c['id'], $picked, true))>
            <label class="form-check-label" for="hc{{ $c['id'] }}">{{ $c['avatar'] }} {{ $c['name'] }} <span class="small text-muted">· sedang belajar {{ $counts[$c['id']]['learning'] ?? 0 }}, sudah hafal {{ $counts[$c['id']]['memorised'] ?? 0 }}</span></label>
        </div>
        @endforeach
    </div>
    <div class="row g-2">
        <div class="col-6 mb-3"><label class="form-label fw-semibold" for="ha-date">Mula pada</label><input type="date" class="form-control" id="ha-date" name="start_on" min="{{ today_str() }}" value="{{ old('start_on', today_str()) }}" required></div>
        <div class="col-6 mb-3"><label class="form-label fw-semibold" for="ha-rec">Rakaman suara</label>
            <select class="form-select" id="ha-rec" name="record_mode">@foreach(QuranTasks::RECORD_MODES as $k => $l)<option value="{{ $k }}" @selected(old('record_mode', 'required') === $k)>{{ $l }}</option>@endforeach</select></div>
    </div>
    <div class="form-label fw-semibold">XP dan GP bagi setiap peringkat</div>
    <div class="row g-2 mb-3">
        @foreach(Hadiths::STAGES as $k => [$icon, $name, $def])
        <div class="col-6 col-sm-3"><label class="small" for="hp-{{ $k }}">{{ $icon }} {{ $name }}</label><input type="number" inputmode="numeric" class="form-control" id="hp-{{ $k }}" name="points[{{ $k }}]" min="0" max="500" value="{{ old("points.$k", $def) }}" required></div>
        @endforeach
    </div>
    <div class="mb-3"><label class="form-label fw-semibold" for="ha-note">Pesanan kepada anak (pilihan)</label><input class="form-control" id="ha-note" name="note" maxlength="255" value="{{ old('note') }}" placeholder="cth. Kita bincang maksudnya selepas Maghrib"></div>
    <button class="btn btn-primary btn-lg w-100">Beri hadith</button>
    <div class="form-text">Selepas dihafal, hadith muncul semula untuk diulang selepas 7, 30, 90 dan kemudian setiap 180 hari. Tarikh yang terlepas tidak membawa hukuman.</div>
</form>
@endif
@endsection
