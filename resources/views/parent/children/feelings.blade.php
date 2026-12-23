@extends('layouts.app', ['title' => 'Perasaan ' . $child['name']])
@section('content')
<a href="{{ route('parent.children.show', $child['id']) }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> {{ $child['name'] }}</a>
<h1 class="h4 my-2">💗 Perasaan {{ $child['name'] }}</h1>
@if($hard >= 3)
    <div class="g-card g-talk mb-3"><div class="fw-bold">{{ $child['name'] }} mencatat perasaan sukar pada {{ $hard }} hari dalam seminggu ini</div>
        <div class="small">Luangkan masa bersamanya. Dengar dahulu tanpa menilai, kemudian tanya apa yang boleh dibantu. Jika berlarutan atau anda bimbang, dapatkan nasihat guru kaunselor atau doktor.</div></div>
@endif
@if($recent)
    <div class="g-card">@include('partials.feelings-list', ['items' => $recent, 'replyChild' => $child['id']])</div>
@else
    <div class="g-card g-empty"><div class="e">💗</div><div class="fw-bold">Belum ada catatan perasaan</div><div class="small">Anak boleh mencatatnya di halaman Utama dalam app anak.</div></div>
@endif
<p class="g-principle mt-3">Catatan ini tidak memberi mata, supaya anak jujur. Anak dimaklumkan bahawa ayah dan ibu boleh membacanya. Elakkan memarahi anak kerana apa yang ditulis di sini.</p>
@endsection
