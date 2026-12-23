@php
    use App\Services\Growth;
    $numbers = Growth::numbersFor($c);
    if ($edit && $edit['head_cm'] !== null) { $numbers = Growth::NUMBERS; }
    $main = ['height_cm', 'weight_kg'];
    $rest = array_diff_key($numbers, array_flip($main));
    $val = fn ($k) => old($k, isset($edit[$k]) ? (isset($numbers[$k]) ? (float) $edit[$k] : $edit[$k]) : '');
    $open = $edit || $errors->any() || array_filter(array_keys($rest + Growth::TEXTS), fn ($k) => old($k));
@endphp
<form method="post" action="{{ $url('growth') }}" class="g-card" id="ukur">
    @csrf
    @if($edit)<input type="hidden" name="record_id" value="{{ $edit['id'] }}">@endif
    <div class="g-card-title">{{ $edit ? '✏️ Betulkan ukuran' : '➕ Rekod ukuran baharu' }}</div>
    <div class="mb-3"><label class="form-label fw-semibold mb-1" for="measured_on">Tarikh ukuran</label>
        <input type="date" class="form-control" id="measured_on" name="measured_on" required max="{{ today_str() }}" @if($c['birth_date']) min="{{ $c['birth_date'] }}" @endif value="{{ old('measured_on', $edit['measured_on'] ?? today_str()) }}">
        @if($isParent)<div class="form-text">Ukuran lama, contohnya daripada buku rekod kesihatan, boleh dimasukkan dengan tarikh asalnya.</div>@endif</div>
    <div class="row g-2">
        @foreach($main as $k)
            @php [$label, $unit, $min, $max, $icon, $how] = $numbers[$k]; @endphp
            <div class="col-6 mb-2"><label class="form-label fw-semibold mb-1" for="{{ $k }}">{{ $icon }} {{ $label }} ({{ $unit }})</label>
                <input type="number" class="form-control form-control-lg fw-bold" id="{{ $k }}" name="{{ $k }}" step="0.1" min="{{ $min }}" max="{{ $max }}" inputmode="decimal" value="{{ $val($k) }}">
                <div class="form-text">{{ $how }}</div></div>
        @endforeach
    </div>
    <details class="mb-3" @if($open) open @endif>
        <summary class="fw-semibold text-emerald py-2">Saiz lain (pilihan)</summary>
        <div class="row g-2 mt-1">
            @foreach($rest as $k => [$label, $unit, $min, $max, $icon, $how])
                <div class="col-6 mb-2"><label class="form-label fw-semibold small mb-1" for="{{ $k }}">{{ $icon }} {{ $label }} ({{ $unit }})</label>
                    <input type="number" class="form-control" id="{{ $k }}" name="{{ $k }}" step="0.1" min="{{ $min }}" max="{{ $max }}" inputmode="decimal" value="{{ $val($k) }}">
                    <div class="form-text">{{ $how }}</div></div>
            @endforeach
            @foreach(Growth::TEXTS as $k => [$label, $ph, $max, $icon])
                <div class="col-6 mb-2"><label class="form-label fw-semibold small mb-1" for="{{ $k }}">{{ $icon }} {{ $label }}</label>
                    <input class="form-control" id="{{ $k }}" name="{{ $k }}" maxlength="{{ $max }}" placeholder="{{ $ph }}" value="{{ $val($k) }}"></div>
            @endforeach
            <div class="col-12"><label class="form-label fw-semibold small mb-1" for="note">Catatan</label>
                <input class="form-control" id="note" name="note" maxlength="255" dir="auto" value="{{ $val('note') }}"></div>
        </div>
    </details>
    <button class="btn btn-primary btn-lg w-100">{{ $edit ? 'Simpan pembetulan' : 'Simpan ukuran' }}</button>
    @if($edit)<a href="{{ $url('growth') }}" class="btn btn-link w-100 mt-1">Batal</a>@endif
</form>
