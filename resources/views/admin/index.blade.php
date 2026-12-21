@extends('layouts.app', ['title' => 'Pentadbir'])
@section('content')
<h1 class="h4 mb-3">🛡️ Pentadbir sistem</h1>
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
    <div class="alert alert-info small">Pendaftaran awam ditutup oleh <code>GHIRAS_ALLOW_REGISTRATION=false</code> dalam <code>.env</code> (lalai bagi production). Keluarga baharu boleh ditambah oleh pentadbir melalui <code>php8.6 artisan ghiras:family</code>.</div>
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
