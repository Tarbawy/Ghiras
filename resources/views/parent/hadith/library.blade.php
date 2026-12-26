@extends('layouts.app', ['title' => 'Koleksi Hadith'])
@section('content')
@php use App\Services\Hadiths; @endphp
<a href="{{ route('parent.hadith') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Hadith Nabawi</a>
<h1 class="h4 my-2">Koleksi hadith keluarga</h1>
<p class="small text-muted">Hadith disusun daripada yang paling pendek. Buka setiap satu, semak matan dengan sumbernya, betulkan terjemahan dan pengajarannya, kemudian luluskan.</p>
<a href="{{ route('parent.hadith.create') }}" class="btn btn-primary mb-3"><i class="bi bi-plus-lg"></i> Tambah hadith sendiri</a>

@foreach(['draft' => '🔎 Menunggu semakan anda', 'approved' => '✅ Diluluskan', 'archived' => '🗄️ Arkib'] as $k => $title)
@if($lib[$k])
<div class="g-section-title">{{ $title }} ({{ count($lib[$k]) }})</div>
@foreach($lib[$k] as $h)
<div class="g-card d-flex align-items-center gap-3 {{ $k === 'archived' ? 'opacity-75' : '' }}">
    <span class="fs-3">{{ $h['icon'] ?: '📜' }}</span>
    <a href="{{ route('parent.hadith.edit', $h['id']) }}" class="flex-grow-1 min-w-0 text-decoration-none text-body"><span class="fw-bold d-block">{{ $h['title'] }}</span><span class="small text-muted">{{ Hadiths::reference($h) }}{{ $h['learners'] ? " · {$h['learners']} anak" : '' }}</span></a>
    @if($k === 'approved')<a class="btn btn-sm btn-primary" href="{{ route('parent.hadith.assign', ['hadith' => $h['id']]) }}">Beri</a>
    @elseif($k === 'draft')<a class="btn btn-sm btn-primary" href="{{ route('parent.hadith.edit', $h['id']) }}">Semak</a>
    @else<form method="post" action="{{ route('parent.hadith.archive', $h['id']) }}">@csrf<input type="hidden" name="on" value="0"><button class="btn btn-sm btn-light border">Kembalikan</button></form>@endif
</div>
@endforeach
@endif
@endforeach
@endsection
