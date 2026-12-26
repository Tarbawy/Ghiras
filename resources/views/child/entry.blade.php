@extends('layouts.app', ['title' => $it['name']])
@section('content')
@php
    use App\Services\ActivityForms;
    $type = $it['form_type'];
    $hasForm = ActivityForms::hasForm($it);
    $auto = ActivityForms::autoQty($it);
    $same = $details && $details['type'] === $type;
    $f = (array) old('f', $same ? $details['fields'] : []);
    if ($type === 'quran' && !isset($f['cara'])) {
        $n = mb_strtolower($it['name']);
        $f['cara'] = str_contains($n, 'muraja') ? 'Murajaah' : (str_contains($n, 'hafa') && !str_contains($n, 'baca') ? 'Menghafal' : null);
    }
    $rows = array_values((array) old('r', $same ? $details['rows'] : []));
    if ($hasForm && isset($form['rows']) && !$locked) {
        $want = $type === 'vocab' ? min($form['max_rows'], max(3, $auto ? (int) $it['target_qty'] : 3)) : 1;
        $rows = array_pad($rows, $log || old('r') ? max(1, count($rows)) : $want, []);
    }
    $back = route('child.activities', $date === today_str() ? [] : ['tarikh' => $date]) . '#amalan-' . $it['activity_id'];
    $canUndo = $log && !$locked && (int) $log['logged_by'] === \App\Support\Ctx::actorId();
@endphp
<a href="{{ $back }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Amalan</a>
<div class="d-flex align-items-center gap-3 my-2">
    <span style="font-size:2.4rem;line-height:1">{{ $it['icon'] ?: '📌' }}</span>
    <div><h1 class="h4 mb-0">{{ $it['name'] }}</h1>
        <div class="small text-muted">{{ tarikh($date) }}@if($it['per_unit']) · {{ $it['kind'] === 'scheduled' ? 'Sasaran ' . $it['target_qty'] . ' ' . $it['unit_label'] . ' · ' : '' }}{{ $it['points'] }} XP/{{ $it['unit_label'] }}@else · +{{ $it['points'] }} XP @endif</div></div>
</div>

@if($log && $log['status'] === 'rejected')
    <div class="alert alert-warning">↩️ Ayah atau ibu minta kamu perbaiki rekod ini.@if($approval['comment'] ?? null) “{{ $approval['comment'] }}”@endif</div>
@elseif(($approval['comment'] ?? null))
    <div class="alert alert-success">💌 {{ $approval['comment'] }}</div>
@endif

@if($locked)
    <div class="g-card">
        <div class="fw-bold mb-1">{{ status_meta($log['status'])[1] }} {{ status_meta($log['status'])[0] }}</div>
        @include('partials.log-details', ['l' => $log, 'photoRoute' => 'child.photo', 'full' => true])
        <div class="small text-muted mt-2">Rekod ini telah disemak oleh ayah atau ibu, jadi ia tidak boleh diubah.</div>
    </div>
@else
<form method="post" action="{{ route('child.entry', $it['activity_id']) }}" enctype="multipart/form-data" data-entry-form data-offline="{{ $it['name'] }}" data-back="{{ $back }}" @if($it['kind'] === 'scheduled') data-once="{{ $it['activity_id'] }}" @endif>
    @csrf
    <input type="hidden" name="date" value="{{ $date }}">
    @if($log && $it['kind'] === 'repeatable')<input type="hidden" name="log_id" value="{{ $log['id'] }}">@endif

    @if($hasForm)
    <div class="g-card">
        @foreach($form['fields'] as $k => $fd)
            @php $v = $f[$k] ?? ''; $v = is_scalar($v) ? (string) $v : ''; $req = !empty($fd['required']) && $it['details_required']; @endphp
            @if($fd['type'] === 'select' && !empty($fd['required']))
                <fieldset class="mb-3"><legend class="form-label fw-semibold fs-6">{{ $fd['label'] }}</legend>
                    <div class="d-flex flex-wrap gap-2">
                    @foreach($fd['options'] as $n => $o)
                        <input type="radio" class="btn-check" name="f[{{ $k }}]" value="{{ $o }}" id="f-{{ $k }}-{{ $n }}" @checked($v === $o) @required($req)><label class="btn btn-outline-primary" for="f-{{ $k }}-{{ $n }}">{{ $o }}</label>
                    @endforeach
                    </div></fieldset>
            @else
            <div class="mb-3">
                <label class="form-label fw-semibold" for="f-{{ $k }}">{{ $fd['label'] }}</label>
                @if($fd['type'] === 'select')
                    <select class="form-select" name="f[{{ $k }}]" id="f-{{ $k }}"><option value="">Pilih</option>@foreach($fd['options'] as $o)<option @selected($v === $o)>{{ $o }}</option>@endforeach</select>
                @elseif($fd['type'] === 'textarea')
                    <textarea class="form-control" rows="{{ $fd['max'] > 500 ? 4 : 2 }}" name="f[{{ $k }}]" id="f-{{ $k }}" maxlength="{{ $fd['max'] }}" dir="auto" placeholder="{{ $fd['placeholder'] ?? '' }}" @required($req)>{{ $v }}</textarea>
                @else
                    <input class="form-control" name="f[{{ $k }}]" id="f-{{ $k }}" value="{{ $v }}" maxlength="{{ $fd['max'] }}" dir="auto" autocomplete="off" placeholder="{{ $fd['placeholder'] ?? '' }}" @required($req)>
                @endif
            </div>
            @endif
        @endforeach

        @isset($form['rows'])
            <div data-rows data-max="{{ $form['max_rows'] }}">
                @foreach($rows as $i => $row)@include('child._form-row', ['i' => $i, 'row' => (array) $row, 'first' => $i === 0 && $it['details_required']])@endforeach
                <template>@include('child._form-row', ['i' => '__i__', 'row' => [], 'first' => false])</template>
            </div>
            <button type="button" class="btn btn-outline-primary btn-sm mt-2" data-row-add><i class="bi bi-plus-lg"></i> Tambah {{ mb_strtolower($form['row_label']) }}</button>
            @foreach($form['rows'] as $k => $fd)@isset($fd['suggest'])<datalist id="sg-{{ $k }}">@foreach($fd['suggest'] as $s)<option value="{{ $s }}">@endforeach</datalist>@endisset @endforeach
        @endisset
    </div>
    @endif

    <div class="g-card">
        @if($it['per_unit'] && !$auto)
            <div class="mb-3">
                <label class="form-label fw-semibold" for="qty">Berapa banyak? <span class="text-muted fw-normal">({{ $it['unit_label'] }})</span></label>
                <input type="number" inputmode="numeric" class="form-control" style="max-width:120px" name="qty" id="qty" min="1" max="999" value="{{ old('qty', $log['quantity'] ?? ($it['kind'] === 'scheduled' ? $it['target_qty'] : 1)) }}" required>
            </div>
        @endif
        <label class="form-label fw-semibold" for="note">📝 Nota (pilihan)</label>
        <textarea class="form-control" name="note" id="note" rows="2" maxlength="255" dir="auto" placeholder="cth. Tolong Ayah basuh kereta">{{ old('note', $log['note'] ?? '') }}</textarea>

        @if($it['photo_mode'] !== 'off')
            <div class="mt-3" data-photo-field>
                <div class="form-label fw-semibold">📷 Gambar {{ $it['photo_mode'] === 'required' ? '' : '(pilihan)' }}</div>
                <img data-photo-preview alt="Gambar yang dipilih" class="g-proof-lg mb-2" @if($log && $log['photo_path']) src="{{ rel_route('child.photo', $log['id']) }}" @else hidden @endif>
                <label class="btn btn-outline-primary"><i class="bi bi-camera"></i> <span data-photo-label>{{ $log && $log['photo_path'] ? 'Tukar gambar' : 'Ambil atau pilih gambar' }}</span>
                    <input type="file" name="photo" accept="image/*" class="visually-hidden" @required($it['photo_mode'] === 'required' && !($log && $log['photo_path']))></label>
                <div class="form-text">Ambil gambar hasil kerja kamu. Hanya kamu, ayah dan ibu boleh melihatnya.</div>
            </div>
        @endif
    </div>

    <div class="g-sticky-actions mt-3"><button class="btn btn-primary btn-lg w-100 shadow">{{ $log ? 'Simpan perubahan' : 'Saya sudah buat!' }}</button></div>
</form>
@if($canUndo)
<form method="post" action="{{ route('child.record') }}" class="text-center mt-3" data-confirm="Padam rekod ini? Tulisan dan gambar akan hilang.">
    @csrf <input type="hidden" name="activity_id" value="{{ $it['activity_id'] }}"><input type="hidden" name="date" value="{{ $date }}"><input type="hidden" name="mode" value="undo"><input type="hidden" name="log_id" value="{{ $log['id'] }}"><input type="hidden" name="from" value="entry">
    <button class="btn btn-link text-danger btn-sm">Padam rekod ini</button>
</form>
@endif
@endif
@endsection
