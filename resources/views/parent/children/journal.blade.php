@extends('layouts.app', ['title' => 'Jurnal ' . $child['name']])
@section('content')
<a href="{{ route('parent.children.show', $child['id']) }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> {{ $child['name'] }}</a>
<h1 class="h4 my-2">📔 Jurnal {{ $child['name'] }}</h1>
@include('partials.journal', ['photoRoute' => 'parent.photo'])
@endsection
