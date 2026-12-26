@extends('layouts.app', ['title' => 'Beri Bacaan al-Quran'])
@section('content')
@php
    use App\Services\QuranTasks;
    use App\Services\QuranText;
    use App\Support\Surah;
    $s = (int) old('surah', isset(Surah::LIST[$surah]) ? $surah : 1);
    $picked = session()->hasOldInput() ? array_map('intval', (array) old('children', [])) : ($pick ? [$pick] : (count($children) === 1 ? [(int) $children[0]['id']] : []));
@endphp
<a href="{{ route('parent.quran') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Bacaan al-Quran</a>
<h1 class="h4 my-2">Beri bacaan al-Quran</h1>
<form method="post" action="{{ route('parent.quran.create') }}" class="g-card p-4" style="max-width:720px" data-quran-form="{{ route('parent.quran.preview', [], false) }}">
    @csrf
    <div class="mb-3">
        <div class="form-label fw-semibold">Untuk siapa?</div>
        @foreach($children as $c)
        <div class="form-check py-1">
            <input class="form-check-input" type="checkbox" name="children[]" value="{{ $c['id'] }}" id="qc{{ $c['id'] }}" @checked(in_array((int) $c['id'], $picked, true))>
            <label class="form-check-label" for="qc{{ $c['id'] }}">{{ $c['avatar'] }} {{ $c['name'] }} <span class="small text-muted">· had {{ mb_strtolower(QuranText::LIMITS[$c['quran_limit']] ?? $c['quran_limit'] . '% muka surat') }}</span></label>
        </div>
        @endforeach
    </div>

    <details class="mb-3">
        <summary class="fw-semibold">✨ Pilih daripada petikan sedia</summary>
        @foreach(QuranText::PRESETS as $group => $list)
            <div class="small fw-bold text-muted mt-2 mb-1">{{ $group }}</div>
            <div class="d-flex flex-wrap gap-2">
                @foreach($list as [$icon, $name, $ps, $a, $b])<button type="button" class="btn btn-sm btn-light border text-start" data-passage="{{ $ps }}-{{ $a }}-{{ $b }}">{{ $icon }} {{ $name }}@if($group !== 'Surah pendek') <span class="text-muted">{{ Surah::name($ps) }} {{ $a === $b ? $a : "{$a}–{$b}" }}</span>@endif</button>@endforeach
            </div>
        @endforeach
    </details>

    <div class="row g-2">
        <div class="col-12 col-sm-6 mb-2">
            <label class="form-label fw-semibold" for="q-surah">Surah</label>
            <select class="form-select" id="q-surah" name="surah">
                @foreach(Surah::LIST as $no => [$name, $n])<option value="{{ $no }}" data-ayat="{{ $n }}" @selected($no === $s)>{{ $no }}. {{ $name }} ({{ $n }} ayat)</option>@endforeach
            </select>
        </div>
        <div class="col-6 col-sm-3 mb-2"><label class="form-label fw-semibold" for="q-from">Dari ayat</label><input type="number" inputmode="numeric" class="form-control" id="q-from" name="from_ayah" min="1" value="{{ old('from_ayah', $from) }}" required></div>
        <div class="col-6 col-sm-3 mb-2"><label class="form-label fw-semibold" for="q-to">Hingga ayat</label><input type="number" inputmode="numeric" class="form-control" id="q-to" name="to_ayah" min="1" value="{{ old('to_ayah', min($from + 6, Surah::ayat($s))) }}" required></div>
    </div>
    <div class="g-preview my-3" data-quran-preview aria-live="polite"><span class="small text-muted">Petikan akan dipaparkan di sini.</span></div>

    <div class="row g-2">
        <div class="col-sm-5 mb-3"><label class="form-label fw-semibold" for="q-date">Tarikh membaca</label><input type="date" class="form-control" id="q-date" name="read_on" min="{{ today_str() }}" value="{{ old('read_on', today_str()) }}" required></div>
        <div class="col-7 col-sm-4 mb-3">
            <label class="form-label fw-semibold" for="q-rec">Rakaman suara</label>
            <select class="form-select" id="q-rec" name="record_mode">@foreach(QuranTasks::RECORD_MODES as $k => $l)<option value="{{ $k }}" @selected(old('record_mode', 'required') === $k)>{{ $l }}</option>@endforeach</select>
        </div>
        <div class="col-5 col-sm-3 mb-3"><label class="form-label fw-semibold" for="q-pts">XP dan GP</label><input type="number" inputmode="numeric" class="form-control" id="q-pts" name="points" min="0" max="500" value="{{ old('points', 10) }}" required></div>
    </div>
    <div class="mb-3"><label class="form-label fw-semibold" for="q-note">Pesanan kepada anak (pilihan)</label><input class="form-control" id="q-note" name="note" maxlength="255" value="{{ old('note') }}" placeholder="cth. Baca perlahan-lahan dan jaga panjang pendeknya"></div>
    <button class="btn btn-primary btn-lg w-100">Beri bacaan</button>
    <div class="form-text">Mata diberi bagi setiap sesi yang disahkan. Tarikh yang terlepas tidak membawa hukuman.</div>
</form>
@endsection
@push('scripts')<script src="{{ asset_v('assets/js/bacaan.js') }}"></script>@endpush
