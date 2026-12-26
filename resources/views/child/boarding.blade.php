@extends('layouts.app', ['title' => 'Borang asrama'])
@section('content')
@if(session('sheet_saved'))<span hidden data-sheet-saved="{{ session('sheet_saved') }}"></span>@endif
<a href="{{ route('child.me') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Saya</a>
<h1 class="h4 mt-2 mb-1">🏫 Borang asrama</h1>
<p class="small text-muted">{{ $period ? 'Tempoh asrama sehingga ' . tarikh($period['ends_on'], false) . '.' : 'Selamat kembali ke rumah!' }} Imbas kertas kamu, atau isi terus di sini.</p>
@if($sheets)
<a href="{{ route('child.boarding.scan') }}" class="btn btn-primary btn-lg w-100 mb-3"><i class="bi bi-camera"></i> Imbas borang</a>
<div class="g-card">@include('partials.boarding-sheets', ['sheets' => $sheets, 'role' => 'child'])</div>
@else
<div class="g-card g-empty"><div class="e">📄</div><div class="fw-bold">Tiada borang untuk diisi</div><div class="small">Ayah atau ibu akan mencetak borang sebelum kamu pulang ke asrama.</div></div>
@endif
<p class="g-principle mt-3">Tandakan dengan jujur. Hari yang kosong bukan kesalahan, dan esok sentiasa ada peluang baharu. 🌱</p>
@endsection
@push('scripts')<script src="{{ asset_v('assets/js/asrama.js') }}"></script>@endpush
