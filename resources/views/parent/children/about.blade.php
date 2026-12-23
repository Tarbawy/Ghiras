@extends('layouts.app', ['title' => 'Profil ' . $child['name']])
@section('content')
<a href="{{ route('parent.children.show', $child['id']) }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> {{ $child['name'] }}</a>
<h1 class="h4 my-2">🪪 Profil diri {{ $child['name'] }}</h1>
@forelse(array_filter(\App\Services\ChildAbout::SECTIONS, fn ($f) => array_intersect_key($f, $about)) as $title => $fields)
    <div class="g-card"><div class="g-card-title">{{ $title }}</div>
        @foreach(array_intersect_key($fields, $about) as $k => [$label])
            <div class="mb-2"><div class="small text-muted">{{ $label }}</div><div class="fw-semibold g-pre"><bdi>{{ $about[$k] }}</bdi></div></div>
        @endforeach
    </div>
@empty
    <div class="g-card g-empty"><div class="e">🪪</div><div class="fw-bold">{{ $child['name'] }} belum mengisi profilnya</div><div class="small">Ajak anak membuka Saya, kemudian Profil saya. Untuk anak kecil, isilah bersama-sama.</div></div>
@endforelse
<p class="g-principle mt-3">Profil ini ditulis oleh anak sendiri. Jadikannya bahan berbual, contohnya tanya kenapa dia memilih cita-cita itu.</p>
@endsection
