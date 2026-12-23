<select class="form-select" id="{{ $name }}" name="{{ $name }}">
    @foreach([0 => 'Ikut kiraan biasa', 1 => 'Lewat sehari (+1 hari Hijrah)', -1 => 'Awal sehari (−1 hari Hijrah)'] as $k => $l)
        <option value="{{ $k }}" @selected((int) $value === $k)>{{ $l }}</option>
    @endforeach
</select>
