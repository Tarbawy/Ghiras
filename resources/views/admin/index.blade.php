@extends('layouts.app', ['title' => 'Pentadbir'])
@section('content')
<h1 class="h4 mb-3">🛡️ Pentadbir sistem</h1>
@if($myFamily)
    <form method="post" action="{{ route('admin.family.enter') }}" class="g-card d-flex align-items-center gap-3">
        @csrf
        <div class="flex-grow-1"><div class="fw-semibold">🏡 Keluarga saya</div><div class="small text-muted">Akaun pentadbir ini juga ibu/bapa dalam satu keluarga.</div></div>
        <button class="btn btn-primary">Buka mod ibu bapa</button>
    </form>
@else
    <div class="alert alert-warning">
        <div class="fw-semibold">Akaun pentadbir ini belum mempunyai keluarga.</div>
        <div class="small">Pentadbir hanya mengurus sistem. Untuk menambah anak, isteri/suami dan amalan, cipta keluarga anda dahulu di bawah (pilih <em>Saya sendiri</em>).</div>
    </div>
@endif
<form method="post" action="{{ route('admin.family.create') }}" class="g-card" id="tambah-keluarga">
    @csrf
    <div class="g-card-title">➕ Tambah keluarga</div>
    <div class="row g-2">
        <div class="col-md-6"><label class="form-label small">Nama keluarga</label><input name="family" class="form-control" value="{{ old('family') }}" placeholder="cth. Keluarga Ahmad" required maxlength="120"></div>
        <div class="col-md-6"><label class="form-label small">Hubungan ibu/bapa pertama</label>
            <select name="relation" class="form-select">@foreach(['ayah' => 'Ayah', 'ibu' => 'Ibu', 'penjaga' => 'Penjaga'] as $k => $v)<option value="{{ $k }}" @selected(old('relation') === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="col-12">
            <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="owner" value="self" id="own-self" @checked(old('owner', $myFamily ? 'new' : 'self') === 'self')><label class="form-check-label" for="own-self">Saya sendiri (akaun ini)</label></div>
            <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="owner" value="new" id="own-new" @checked(old('owner', $myFamily ? 'new' : 'self') === 'new')><label class="form-check-label" for="own-new">Akaun ibu/bapa baharu</label></div>
        </div>
        <div class="col-md-4 g-owner-new"><label class="form-label small">Nama ibu/bapa</label><input name="name" class="form-control" value="{{ old('name') }}" maxlength="120"></div>
        <div class="col-md-4 g-owner-new"><label class="form-label small">E-mel</label><input name="email" type="email" class="form-control" value="{{ old('email') }}" maxlength="190"></div>
        <div class="col-md-4 g-owner-new"><label class="form-label small">Kata laluan sementara</label><input name="password" type="password" class="form-control" minlength="8" autocomplete="new-password"></div>
    </div>
    <button class="btn btn-primary mt-3">Cipta keluarga</button>
</form>
@push('scripts')
<script>
(() => {
    const f = document.getElementById('tambah-keluarga');
    const sync = () => { const n = f.querySelector('#own-new').checked; f.querySelectorAll('.g-owner-new').forEach(e => e.classList.toggle('d-none', !n)); };
    f.querySelectorAll('[name=owner]').forEach(r => r.addEventListener('change', sync)); sync();
})();
</script>
@endpush
<div class="row g-2 mb-3">
    @foreach(['families' => ['🏡', 'Keluarga'], 'children' => ['🧒', 'Anak'], 'logs_today' => ['📋', 'Rekod hari ini'], 'logs_total' => ['🗂️', 'Jumlah rekod']] as $k => [$i, $l])
        <div class="col-6 col-md-3"><div class="g-card text-center"><div class="fs-3">{{ $i }}</div><div class="fs-4 fw-bold">{{ num($stats[$k]) }}</div><div class="small text-muted">{{ $l }}</div></div></div>
    @endforeach
</div>
<form method="post" action="{{ route('admin.settings') }}" class="g-card d-flex align-items-center gap-3">
    @csrf
    <div class="form-check form-switch m-0 flex-grow-1">
        <input class="form-check-input" type="checkbox" role="switch" name="allow_registration" value="1" id="ar" @checked($allowRegistration)>
        <label class="form-check-label fw-semibold" for="ar">Benarkan pendaftaran keluarga baharu</label>
    </div>
    <button class="btn btn-primary btn-sm">Simpan</button>
</form>
@unless($envRegistration)
    <div class="alert alert-info small">Pendaftaran awam ditutup oleh <code>GHIRAS_ALLOW_REGISTRATION=false</code> dalam <code>.env</code> (lalai bagi production). Keluarga baharu boleh ditambah oleh pentadbir melalui borang <em>Tambah keluarga</em> di atas.</div>
@endunless
<div class="g-card">
    <div class="g-card-title">🏡 Keluarga</div>
    <div class="table-responsive">
    <table class="table align-middle small mb-0">
        <thead><tr><th>Nama</th><th>Kod</th><th class="text-center">Ibu bapa</th><th class="text-center">Anak</th><th>Aktiviti terakhir</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @foreach($families as $f)
            <tr>
                <td class="fw-semibold">{{ $f['name'] }}<div class="text-muted">{{ \Carbon\Carbon::parse($f['created_at'])->format('d/m/Y') }}</div></td>
                <td style="letter-spacing:1px">{{ $f['code'] }}</td>
                <td class="text-center">{{ $f['parents'] }}</td>
                <td class="text-center">{{ $f['children'] }}</td>
                <td>{{ $f['last_activity'] ? \Carbon\Carbon::parse($f['last_activity'])->diffForHumans() : '–' }}</td>
                <td>{!! $f['is_active'] ? '<span class="badge text-bg-success">Aktif</span>' : '<span class="badge text-bg-secondary">Tidak aktif</span>' !!}</td>
                <td><form method="post" action="{{ route('admin.family.toggle', $f['id']) }}" data-confirm="Tukar status keluarga ini?">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $f['is_active'] ? 'Nyahaktif' : 'Aktifkan' }}</button></form></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</div>
@endsection
