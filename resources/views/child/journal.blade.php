@extends('layouts.app', ['title' => 'Jurnal'])
@section('content')
<h1 class="h4 mb-1">📔 Jurnalku</h1>
<p class="small text-muted mb-3">Semua ilmu yang kamu kumpul: perkataan, buku, pelajaran dan al-Quran.</p>
@include('partials.journal', ['photoRoute' => 'child.photo'])
@endsection
