@extends('layouts.app', ['title' => 'Kebun keluarga'])
@section('content')
<h1 class="h4 mb-3">🏡 Kebun keluarga</h1>
@if($garden['children'])
@include('partials.family-garden')
<p class="g-principle mt-3">Anak melihat jumlah bunga bersama sahaja, bukan sumbangan setiap seorang, supaya mereka tidak dibandingkan. Sekuntum bunga mewakili satu hari seorang anak mencapai tahap konsisten dalam Tetapan.</p>
<div class="g-section-title">Kebun setiap anak</div>
<div class="row g-3">
    @foreach($gardens as $g)
    <div class="col-6 col-md-4">
        <a href="{{ route('parent.children.show', $g['child']['id']) }}" class="g-card g-garden p-0 d-block h-100 text-decoration-none text-body">
            @include('partials.garden-scene', $g + ['small' => true])
            <div class="p-2 text-center"><div class="fw-bold">{{ $g['child']['name'] }}</div><div class="small text-muted">{{ $g['lvl']['name'] }} · 🌼 {{ count($g['bloom']['dates']) }}</div></div>
        </a>
    </div>
    @endforeach
</div>
@else
<div class="g-card g-empty"><div class="e">🌰</div><div class="fw-bold mb-2">Belum ada profil anak</div><a href="{{ route('parent.children.create') }}" class="btn btn-primary">Tambah anak</a></div>
@endif
@endsection
@push('scripts')<script src="{{ asset_v('assets/js/kebun.js') }}"></script>@endpush
