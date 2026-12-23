@extends('layouts.app', ['title' => 'Amalan'])
@section('content')
<div class="d-flex align-items-center justify-content-between mb-2">
    <h1 class="h4 mb-0">Senarai amalan</h1>
    <a href="{{ route('parent.activities.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Amalan baharu</a>
</div>
<p class="small text-muted">Amalan dikumpulkan mengikut domain tarbiah. Tetapkan amalan kepada setiap anak melalui profil anak.</p>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    <span class="small fw-semibold">Tambah dengan borang khas:</span>
    @foreach(\App\Services\ActivityForms::TYPES as $k => $t)
        @continue($k === 'general')
        <a href="{{ route('parent.activities.create', ['jenis' => $k]) }}" class="g-chip g-chip-emerald text-decoration-none">{{ $t['icon'] }} {{ $t['label'] }}</a>
    @endforeach
</div>
@foreach($domains as $d)
    @continue(empty($byDomain[$d['id']]))
    <div class="g-card">
        <div class="g-card-title justify-content-between"><span>{{ $d['icon'] }} {{ $d['name'] }}</span><span class="g-chip">{{ (float) $d['weight'] }}%</span></div>
        <ul class="g-list">
        @foreach($byDomain[$d['id']] as $a)
            <li class="g-item {{ $a['is_active'] ? '' : 'is-muted' }}">
                <div class="emoji">{{ $a['icon'] ?: '📌' }}</div>
                <div class="body">
                    <div class="name">{{ $a['name'] }} @unless($a['is_active'])<span class="badge text-bg-secondary">Arkib</span>@endunless</div>
                    <div class="meta">
                        @if(($a['form_type'] ?? 'general') !== 'general')<span class="text-emerald fw-bold">{{ \App\Services\ActivityForms::type($a['form_type'])['icon'] }} Borang {{ \App\Services\ActivityForms::type($a['form_type'])['label'] }}</span> · @endif
                        @if($a['photo_mode'] !== 'off')📷 · @endif
                        {{ $a['kind'] === 'repeatable' ? '➕ Tambahan' : '🎯 Sasaran' }} ·
                        +{{ $a['points'] }}{{ $a['per_unit'] ? ' setiap ' . $a['unit_label'] : '' }} ·
                        {{ verification_label($a['verification']) }} · {{ $a['assigned'] }} anak
                    </div>
                </div>
                <a href="{{ route('parent.activities.edit', $a['id']) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                <form method="post" action="{{ route('parent.activities.toggle', $a['id']) }}">@csrf
                    <button class="btn btn-sm btn-outline-secondary" title="{{ $a['is_active'] ? 'Arkibkan' : 'Aktifkan' }}"><i class="bi bi-{{ $a['is_active'] ? 'archive' : 'arrow-counterclockwise' }}"></i></button>
                </form>
            </li>
        @endforeach
        </ul>
    </div>
@endforeach
@endsection
