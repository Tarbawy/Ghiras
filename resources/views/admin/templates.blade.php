@extends('layouts.app', ['title' => 'Templat Amalan'])
@section('content')
<h1 class="h4 mb-1">📚 Templat amalan sistem</h1>
<p class="small text-muted">Templat ini disalin kepada setiap keluarga baharu semasa pendaftaran. Keluarga sedia ada tidak terjejas.</p>
<div class="g-card">
    <div class="table-responsive">
    <table class="table align-middle small mb-0">
        <thead><tr><th></th><th>Amalan</th><th>Domain</th><th>Jenis</th><th>Mata</th><th>Pengesahan</th><th></th></tr></thead>
        <tbody>
        @foreach($activities as $a)
            <tr class="{{ $a['is_active'] ? '' : 'opacity-50' }}">
                <td class="fs-5">{{ $a['icon'] }}</td><td class="fw-semibold">{{ $a['name'] }}</td><td>{{ $a['domain_name'] }}</td>
                <td>{{ $a['kind'] === 'repeatable' ? 'Tambahan' : 'Sasaran' }}</td>
                <td>{{ $a['points'] }}{{ $a['per_unit'] ? '/' . $a['unit_label'] : '' }}</td>
                <td>{{ $a['verification'] }}</td>
                <td><button class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#e{{ $a['id'] }}"><i class="bi bi-pencil"></i></button></td>
            </tr>
            <tr class="collapse" id="e{{ $a['id'] }}"><td colspan="7">@include('admin._template-form', ['a' => $a])</td></tr>
        @endforeach
        </tbody>
    </table>
    </div>
</div>
<div class="g-card">
    <div class="g-card-title">+ Templat baharu</div>
    @include('admin._template-form', ['a' => null])
</div>
@endsection
