@extends('layouts.app', ['title' => $activity ? 'Ubah Amalan' : 'Amalan Baharu'])
@section('content')
@php $a = $activity; $p = $a ?? ($preset ?? []); @endphp
<a href="{{ route('parent.activities') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Senarai amalan</a>
<h1 class="h4 my-2">{{ $a ? 'Ubah amalan' : 'Amalan baharu' }}</h1>
<form method="post" class="g-card p-4" style="max-width:680px" action="{{ $a ? route('parent.activities.edit', $a['id']) : route('parent.activities.create') }}">
    @csrf
    <div class="row g-2">
        <div class="col-3 col-sm-2 mb-3">
            <label class="form-label fw-semibold">Ikon</label>
            <input class="form-control text-center fs-4 p-1" id="act-icon" name="icon" value="{{ old('icon', $p['icon'] ?? '🌟') }}" maxlength="16" autocomplete="off">
        </div>
        <div class="col-9 col-sm-10 mb-3">
            <label class="form-label fw-semibold">Nama amalan</label>
            <input class="form-control" name="name" value="{{ old('name', $p['name'] ?? '') }}" required placeholder="cth. Solat Dhuha">
        </div>
    </div>
    @include('partials.icon-picker', ['target' => '#act-icon'])
    <div class="mb-3">
        <label class="form-label fw-semibold">Domain</label>
        <select class="form-select" name="domain_id" required>
            @foreach($domains as $d)<option value="{{ $d['id'] }}" @selected(old('domain_id', $p['domain_id'] ?? null) == $d['id'])>{{ $d['icon'] }} {{ $d['name'] }}</option>@endforeach
        </select>
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold">Jenis</label>
        @php $kind = old('kind', $a['kind'] ?? 'scheduled'); @endphp
        <div class="form-check"><input class="form-check-input" type="radio" name="kind" value="scheduled" id="k1" @checked($kind === 'scheduled')><label class="form-check-label" for="k1">🎯 <strong>Sasaran</strong> — dijadualkan pada hari tertentu dan dikira dalam peratus pencapaian</label></div>
        <div class="form-check"><input class="form-check-input" type="radio" name="kind" value="repeatable" id="k2" @checked($kind === 'repeatable')><label class="form-check-label" for="k2">➕ <strong>Tambahan</strong> — boleh direkod berkali-kali (cth. membantu, sedekah), memberi mata sahaja</label></div>
    </div>
    <div class="row g-2">
        <div class="col-sm-4 mb-3">
            <label class="form-label fw-semibold">Mata (XP & GP)</label>
            <input type="number" class="form-control" name="points" min="1" max="500" value="{{ old('points', $p['points'] ?? 10) }}" required>
        </div>
        <div class="col-sm-4 mb-3">
            <label class="form-label fw-semibold">Unit (pilihan)</label>
            <input class="form-control" name="unit_label" value="{{ old('unit_label', $p['unit_label'] ?? '') }}" placeholder="halaman / ayat / 20 minit">
            <div class="form-text">Unit <b>ayat</b> (al-Quran) dan unit kosa kata dikira terus daripada borang.</div>
        </div>
        <div class="col-sm-4 mb-3 d-flex align-items-end">
            <div class="form-check"><input class="form-check-input" type="checkbox" name="per_unit" value="1" id="pu" @checked(old('per_unit', $p['per_unit'] ?? false))><label class="form-check-label small" for="pu">Mata didarab dengan kuantiti unit</label></div>
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold">Borang untuk anak</label>
        @php $ft = old('form_type', $p['form_type'] ?? 'general'); @endphp
        <div class="g-form-types" data-form-types>
            @foreach(\App\Services\ActivityForms::TYPES as $k => $t)
                <label><input type="radio" name="form_type" value="{{ $k }}" @checked($ft === $k)><span><b>{{ $t['icon'] }} {{ $t['label'] }}</b><small>{{ $t['help'] }}</small></span></label>
            @endforeach
        </div>
        <div class="form-check form-switch mt-2" data-details-required @if($ft === 'general') hidden @endif>
            <input class="form-check-input" type="checkbox" role="switch" name="details_required" value="1" id="dr" @checked(old('_token') ? old('details_required') : ($p['details_required'] ?? true))>
            <label class="form-check-label" for="dr">Anak wajib mengisi borang <span class="small text-muted">(matikan untuk anak kecil yang belum lancar menulis)</span></label>
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold" for="photo_mode">Gambar bukti</label>
        <select class="form-select" name="photo_mode" id="photo_mode">
            @foreach(['off' => 'Tiada gambar (sesuai untuk ibadah peribadi)', 'optional' => '📷 Anak boleh menambah gambar', 'required' => '📷 Gambar wajib'] as $k => $t)
                <option value="{{ $k }}" @selected(old('photo_mode', $p['photo_mode'] ?? 'off') === $k)>{{ $t }}</option>
            @endforeach
        </select>
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold">Kaedah pengesahan</label>
        @php $ver = old('verification', $a['verification'] ?? 'self'); @endphp
        <select class="form-select" name="verification">
            <option value="self" @selected($ver === 'self')>🤲 Laporan kendiri — konsep amanah (sesuai untuk ibadah peribadi)</option>
            <option value="approval" @selected($ver === 'approval')>⏳ Anak melapor, ibu bapa mengesahkan</option>
            <option value="parent" @selected($ver === 'parent')>👨‍👩‍👧 Ibu bapa sahaja yang merekod</option>
        </select>
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold">Penerangan (pilihan)</label>
        <input class="form-control" name="description" value="{{ old('description', $a['description'] ?? '') }}">
    </div>
    @if($children)
        @php $sel = old('_token') ? array_map('intval', (array) old('assign', [])) : $assigned; @endphp
        <div class="mb-3">
            <label class="form-label fw-semibold">Tetapkan kepada</label>
            <div class="d-flex flex-wrap gap-2">
                @foreach($children as $c)
                    <input type="hidden" name="assign_shown[]" value="{{ $c['id'] }}">
                    <input type="checkbox" class="btn-check" name="assign[]" value="{{ $c['id'] }}" id="as{{ $c['id'] }}" autocomplete="off" @checked($sel === null || in_array((int) $c['id'], $sel, true))>
                    <label class="btn btn-outline-primary btn-sm" for="as{{ $c['id'] }}">{{ $c['avatar'] }} {{ $c['name'] }}</label>
                @endforeach
            </div>
            @if($a)
                <div class="form-text">Tekan nama anak untuk memilih atau membuang. Rekod dan mata lama anak yang dibuang kekal, tetapi amalan ini tidak lagi muncul dalam senarainya atau dikira dalam peratusnya. Hari dan sasaran kuantiti ditetapkan di halaman anak.</div>
            @endif
        </div>
    @endif
    <button class="btn btn-primary btn-lg">{{ $a ? 'Simpan' : 'Tambah amalan' }}</button>
</form>
@endsection
