@extends('layouts.app', ['title' => 'Pemulihan'])
@section('content')
<a href="{{ route('parent.points') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Markah</a>
<h1 class="h4 mb-1 mt-2">🔧 Pemulihan</h1>
<p class="small text-muted">Anak memperoleh semula GP dengan membetulkan kesilapan melalui tugasan yang mendidik. Pilih tugasan yang berkait dengan kesilapan itu.</p>
@foreach([
    ['⏳ Menunggu semakan anda', $submitted, ''],
    ['💬 Belum ada tugasan', $none, 'Beri tugasan supaya anak berpeluang membetulkan kesilapan.'],
    ['🔧 Anak sedang berusaha', $active, ''],
    ['✅ Selesai', $closed, ''],
] as [$title, $rows, $hint])
    @if($rows)
        <div class="g-section-title">{{ $title }} ({{ count($rows) }})</div>
        <div class="g-card">
            @if($hint)<div class="small text-muted">{{ $hint }}</div>@endif
            @foreach($rows as $r)@include('parent.recovery._row', ['r' => $r])@endforeach
        </div>
    @endif
@endforeach
@if(!$submitted && !$none && !$active && !$closed)
    <div class="g-card g-empty"><div class="e">🌿</div><div class="fw-bold">Tiada potongan mata direkodkan</div></div>
@endif
@endsection
