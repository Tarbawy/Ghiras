{{-- Satu baris borang berulang. $form, $type, $i, $row, $first --}}
<div class="g-row g-row-{{ $type }}" data-row>
    <div class="d-flex justify-content-between align-items-center"><span class="small fw-bold text-muted">{{ $form['row_label'] }} <span data-row-no>{{ is_numeric($i) ? $i + 1 : '' }}</span></span>
        <button type="button" class="btn btn-sm btn-link text-muted p-1" data-row-remove aria-label="Buang baris"><i class="bi bi-x-lg"></i></button></div>
    <div class="g-row-fields">
    @foreach($form['rows'] as $k => $f)
        @php $n = "r[$i][$k]"; $v = $row[$k] ?? ''; $v = is_scalar($v) ? $v : ''; $req = $first && !empty($f['required']); @endphp
        <label class="g-f-{{ $k }}"><span class="small fw-semibold">{{ $f['label'] }}</span>
        @if($f['type'] === 'surah')
            <select class="form-select" name="{{ $n }}" data-surah @required($req)>
                <option value="">Pilih surah</option>
                @foreach(\App\Support\Surah::LIST as $no => [$nm, $ay])<option value="{{ $no }}" data-ayat="{{ $ay }}" @selected((string) $v === (string) $no)>{{ $no }}. {{ $nm }}</option>@endforeach
            </select>
        @elseif($f['type'] === 'number')
            <input type="number" inputmode="numeric" min="1" max="286" class="form-control" name="{{ $n }}" value="{{ $v }}" data-ayat-input @required($req)>
        @else
            <input type="text" class="form-control" name="{{ $n }}" value="{{ $v }}" maxlength="{{ $f['max'] }}" dir="auto" autocomplete="off" @if(isset($f['suggest'])) list="sg-{{ $k }}" @endif @required($req)>
        @endif
        </label>
    @endforeach
    </div>
</div>
