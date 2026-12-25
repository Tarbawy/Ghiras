@extends('layouts.app', ['title' => 'Anak-anak'])
@section('content')
<div class="d-flex align-items-center justify-content-between mb-3">
    <h1 class="h4 mb-0">Anak-anak</h1>
    <a href="{{ route('parent.children.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Tambah</a>
</div>
<div class="g-card mb-3 small">
    <i class="bi bi-info-circle text-emerald"></i> Anak boleh log masuk di <strong>{{ url('/masuk/anak') }}</strong> dengan kod keluarga
    <strong style="letter-spacing:2px">{{ $family->code }}</strong>, nama pengguna dan PIN masing-masing. Pada peranti keluarga, gunakan <em>Tukar profil</em>.
</div>
@forelse($cards as $c)
    @include('partials.child-card', ['c' => $c])
    @include('partials.view-child', ['id' => $c['id'], 'name' => $c['name']])
@empty
    <div class="g-card g-empty"><div class="e">🌰</div>Belum ada profil anak.</div>
@endforelse
@endsection
