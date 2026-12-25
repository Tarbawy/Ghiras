@extends('layouts.app', ['title' => 'Lencana'])
@section('content')
<h1 class="h4 mb-1">🏅 Lencana</h1>
<p class="small text-muted">Lencana mengiktiraf sifat baik yang anda lihat pada anak. Ia tidak mengubah XP atau GP.</p>
<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="{{ route('parent.badges.give') }}" class="btn btn-primary"><i class="bi bi-award"></i> Beri lencana</a>
    <a href="{{ route('parent.badges.custom') }}" class="btn btn-outline-primary"><i class="bi bi-palette"></i> Lencana sendiri</a>
</div>

@forelse($children as $c)
<div class="g-card">
    <div class="g-card-title justify-content-between">
        <span>{{ $c['avatar'] }} {{ $c['name'] }}</span>
        <a href="{{ route('parent.badges.give', ['anak' => $c['id']]) }}" class="btn btn-sm btn-outline-primary" aria-label="Beri lencana kepada {{ $c['name'] }}"><i class="bi bi-plus-lg"></i> Beri</a>
    </div>
    @include('partials.badge-row', ['badges' => $owned[$c['id']] ?? [], 'childId' => $c['id']])
</div>
@empty
<div class="g-card g-empty"><div class="e">🏅</div>Tambah profil anak dahulu sebelum memberi lencana.</div>
@endforelse

<details class="g-card mt-3">
    <summary class="fw-bold">Lencana automatik daripada rekod amalan</summary>
    <p class="small text-muted mt-2 mb-1">Ghiras memberikannya sendiri apabila syarat dicapai. Ia kekal kerana pencapaian itu telah berlaku.</p>
    @foreach(\App\Services\Badges::AUTO as [$icon, $name, $desc, $unit, $steps])
    <div class="d-flex gap-2 border-top py-2 small"><span class="fs-4">{{ $icon }}</span><span><strong>{{ $name }}</strong><br>{{ $desc }}<br><span class="text-muted">Gangsa {{ $steps[0] }} · Perak {{ $steps[1] }} · Emas {{ $steps[2] }} {{ $unit }}</span></span></div>
    @endforeach
</details>
@endsection
