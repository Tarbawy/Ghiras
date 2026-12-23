<form method="post" action="{{ route('admin.templates.save') }}" class="row g-2 align-items-end">
    @csrf
    @if($a)<input type="hidden" name="id" value="{{ $a['id'] }}">@endif
    <div class="col-2 col-md-1"><input class="form-control form-control-sm text-center" name="icon" value="{{ $a['icon'] ?? '🌟' }}"></div>
    <div class="col-10 col-md-3"><input class="form-control form-control-sm" name="name" value="{{ $a['name'] ?? '' }}" placeholder="Nama" required></div>
    <div class="col-6 col-md-2"><select class="form-select form-select-sm" name="domain_id">@foreach($domains as $d)<option value="{{ $d['id'] }}" @selected(($a['domain_id'] ?? null) == $d['id'])>{{ $d['icon'] }} {{ $d['name'] }}</option>@endforeach</select></div>
    <div class="col-6 col-md-2"><select class="form-select form-select-sm" name="kind"><option value="scheduled" @selected(($a['kind'] ?? '') === 'scheduled')>Sasaran</option><option value="repeatable" @selected(($a['kind'] ?? '') === 'repeatable')>Tambahan</option></select></div>
    <div class="col-4 col-md-1"><input type="number" class="form-control form-control-sm" name="points" value="{{ $a['points'] ?? 10 }}" min="1"></div>
    <div class="col-4 col-md-1"><input class="form-control form-control-sm" name="unit_label" value="{{ $a['unit_label'] ?? '' }}" placeholder="unit"></div>
    <div class="col-4 col-md-2"><select class="form-select form-select-sm" name="verification">@foreach(['self' => 'Kendiri', 'approval' => 'Pengesahan', 'parent' => 'Ibu bapa'] as $k => $v)<option value="{{ $k }}" @selected(($a['verification'] ?? 'self') === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="col-6 col-md-3"><select class="form-select form-select-sm" name="form_type" aria-label="Borang">@foreach(\App\Services\ActivityForms::TYPES as $k => $t)<option value="{{ $k }}" @selected(($a['form_type'] ?? 'general') === $k)>Borang: {{ $t['label'] }}</option>@endforeach</select></div>
    <div class="col-6 col-md-3"><select class="form-select form-select-sm" name="photo_mode" aria-label="Gambar">@foreach(\App\Services\ActivityForms::PHOTO_MODES as $k => $v)<option value="{{ $k }}" @selected(($a['photo_mode'] ?? 'off') === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="col-12 d-flex gap-3 align-items-center">
        <div class="form-check"><input class="form-check-input" type="checkbox" name="per_unit" value="1" @checked($a['per_unit'] ?? false)><label class="form-check-label small">Mata × unit</label></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" @checked($a['is_active'] ?? true)><label class="form-check-label small">Aktif</label></div>
        <button class="btn btn-primary btn-sm ms-auto">Simpan</button>
    </div>
</form>
