@extends('layouts.app', ['title' => 'Kebun keluarga'])
@section('content')
<div class="d-flex align-items-center gap-2 mb-3"><a href="{{ route('child.garden') }}" class="g-icon-btn" aria-label="Kembali ke kebunku"><i class="bi bi-arrow-left"></i></a><h1 class="h4 mb-0">🏡 Kebun keluarga</h1></div>
@include('partials.family-garden')
<div class="g-card mt-3 small">
    <div class="fw-bold mb-1">🌼 Kebun ini milik kita bersama</div>
    Setiap hari seorang anak menjaga amalannya, sekuntum bunga mekar di sini. Bunga tidak ditulis nama sesiapa, kerana kita menanamnya bersama-sama. Kebun baharu bermula setiap awal bulan.
</div>
@endsection
@push('scripts')<script src="{{ asset_v('assets/js/kebun.js') }}"></script>@endpush
