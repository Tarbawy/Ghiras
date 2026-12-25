{{-- Satu tugasan dalam borang misi. $i, $row, $activities --}}
@php $n = fn ($k) => "t[$i][$k]"; $val = fn ($k, $def = '') => is_scalar($row[$k] ?? null) ? $row[$k] : $def; @endphp
<div class="g-mission-row" data-row>
    <div class="d-flex justify-content-between align-items-center"><span class="small fw-bold text-muted">Tugasan <span data-row-no>{{ is_numeric($i) ? $i + 1 : '' }}</span></span>
        <button type="button" class="btn btn-sm btn-link text-muted p-1" data-row-remove aria-label="Buang tugasan"><i class="bi bi-x-lg"></i></button></div>
    <input type="hidden" name="{{ $n('id') }}" value="{{ $val('id') }}">
    <label class="d-block mb-2"><span class="small fw-semibold">Cara merekod</span>
        <select class="form-select" name="{{ $n('activity_id') }}" data-f="activity">
            <option value="">✍️ Tugasan khas, ditanda dalam misi</option>
            <optgroup label="Kira daripada rekod amalan">
            @foreach($activities as $a)<option value="{{ $a['id'] }}" data-per="{{ $a['per_unit'] ? $a['unit_label'] : 'kali' }}" @selected((string) $val('activity_id') === (string) $a['id'])>{{ $a['icon'] }} {{ $a['name'] }}</option>@endforeach
            </optgroup>
        </select></label>
    <div class="row g-2 mb-2" data-own>
        <label class="col-3 col-sm-2"><span class="small fw-semibold">Ikon</span><input class="form-control text-center fs-5 p-1" name="{{ $n('icon') }}" value="{{ $val('icon', '🎯') }}" maxlength="16" autocomplete="off"></label>
        <label class="col-9 col-sm-10"><span class="small fw-semibold">Nama tugasan</span><input class="form-control" name="{{ $n('name') }}" value="{{ $val('name') }}" maxlength="120" required placeholder="cth. Solat Subuh berjemaah"></label>
    </div>
    <div class="row g-2">
        <label class="col-12 col-sm-6"><span class="small fw-semibold">Dikira cukup apabila</span>
            <select class="form-select" name="{{ $n('measure') }}" data-f="measure">
                @foreach(\App\Services\Missions::MEASURES as $k => $label)<option value="{{ $k }}" @selected($val('measure', 'daily') === $k)>{{ $label }}</option>@endforeach
            </select></label>
        <label class="col-6 col-sm-3" data-target><span class="small fw-semibold" data-target-label>Bilangan hari</span><input type="number" inputmode="numeric" class="form-control" name="{{ $n('target') }}" value="{{ $val('target') }}" min="1" max="100000" required></label>
        <label class="col-6 col-sm-3" data-unit><span class="small fw-semibold">Unit</span><input class="form-control" name="{{ $n('unit') }}" value="{{ $val('unit') }}" maxlength="30" placeholder="cth. ayat"></label>
    </div>
</div>
