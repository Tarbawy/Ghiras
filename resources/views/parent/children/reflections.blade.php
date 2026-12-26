@extends('layouts.app', ['title' => 'Muhasabah ' . $child['name']])
@section('content')
<a href="{{ route('parent.children.show', $child['id']) }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> {{ $child['name'] }}</a>
<h1 class="h4 my-2">🌙 Muhasabah {{ $child['name'] }}</h1>
<p class="small text-muted mb-3">Hanya catatan yang dikongsi oleh {{ $child['name'] }} dipaparkan. Anak boleh memilih untuk menyimpan catatan bagi dirinya sendiri.</p>
@if($items)
    @include('partials.muhasabah-list', ['items' => $items, 'replyChild' => $child['id']])
@else
    <div class="g-card g-empty"><div class="e">🌙</div><div class="fw-bold">Belum ada catatan yang dikongsi</div><div class="small">Anak menulis muhasabah di halaman Saya → Muhasabah.</div></div>
@endif
<p class="g-principle mt-3">Muhasabah tidak memberi mata, supaya anak jujur. Balas dengan penghargaan dahulu. Jika anak mengaku kesilapan di sini, elakkan menghukumnya kerana kejujuran itu.</p>
@endsection
