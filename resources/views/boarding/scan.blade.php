@extends('layouts.app', ['title' => 'Imbas borang asrama'])
@section('content')
@php $role = $isParent ? 'parent' : 'child'; @endphp
<a href="{{ route("$role.boarding") }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> {{ $isParent ? 'Mod Asrama' : 'Borang asrama' }}</a>
<h1 class="h4 mt-2 mb-3">📷 Imbas borang asrama</h1>
@if(session('sheet_saved'))<span hidden data-sheet-saved="{{ session('sheet_saved') }}"></span>@endif

<div class="g-card g-omr-scan" data-omr-scan data-lookup="{{ rel_route("$role.boarding.lookup", 'XXXXXXXXXXXX') }}">
    <ol class="g-steps mb-3">
        <li>Letakkan kertas di atas meja yang rata dan terang.</li>
        <li>Ambil gambar dari atas sehingga <strong>empat petak hitam di penjuru</strong> kelihatan.</li>
        <li>Semak tanda yang dibaca, kemudian simpan.</li>
    </ol>
    <div class="d-grid gap-2">
        <label class="btn btn-primary btn-lg"><i class="bi bi-camera"></i> Ambil gambar<input type="file" accept="image/*" capture="environment" aria-label="Ambil gambar borang"></label>
        <label class="btn btn-light border"><i class="bi bi-images"></i> Pilih gambar sedia ada (boleh beberapa keping)<input type="file" accept="image/*" multiple aria-label="Pilih gambar borang"></label>
    </div>
    <div class="g-list mt-3" data-omr-list aria-live="polite"></div>
</div>
<p class="g-principle mt-3">🔒 Gambar dibaca dalam telefon ini sahaja. Ia tidak dihantar atau disimpan. Selepas disemak, hanya tanda pada borang direkod.</p>
<p class="small text-muted">Gambar masih tidak dapat dibaca? <a href="{{ route("$role.boarding") }}">Pilih minggunya</a> dan isi grid terus dengan jari.</p>
@endsection
@push('scripts')
<script src="{{ asset_v('assets/vendor/jsqr/jsqr.min.js') }}"></script>
<script src="{{ asset_v('assets/js/omr.js') }}"></script>
<script src="{{ asset_v('assets/js/asrama.js') }}"></script>
@endpush
