@extends('layouts.app', ['title' => 'Lencana ' . $b['name']])
@section('content')
@php
    $L = \App\Services\Badges::LEVELS;
    $events = array_reverse($b['events']);
    $last = $events[0];
    $auto = $b['type'] === 'auto';
    $forms = $b['dim']
        ? ['revive' => ['✨ Hidupkan semula', 'btn-primary', 'Apa yang anda lihat kali ini?', 'cth. Minggu ini kamu berani lagi keluar sendiri. Ayah bangga!', "Lencana kembali bersinar pada tahap {$L[$b['level']]}."]]
        : ($b['level'] < 3 ? ['up' => ['⬆️ Naikkan ke ' . $L[$b['level'] + 1], 'btn-primary', 'Mengapa lencana ini naik tahap?', 'cth. Sudah sebulan kamu berani melakukannya tanpa ditemani', 'Sesuai apabila sifat ini berterusan, bukan sekali sahaja.']] : [])
          + ['dim' => ['🌙 Malapkan', 'btn-outline-secondary', 'Pesanan kepada anak', 'cth. Kebelakangan ini kamu takut semula. Tidak mengapa, jom kita cuba bersama', 'Anak masih memiliki lencana dan tahapnya. Ia akan bersinar semula apabila anda menghidupkannya.']];
@endphp
<a href="{{ route('parent.badges') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Lencana</a>
<div class="g-card mt-2 text-center">
    <div class="g-badge-lg">@include('partials.badge', ['b' => $b])</div>
    <div class="small text-muted mt-1">{{ $child['avatar'] }} {{ $child['name'] }} · {{ $b['desc'] }}</div>
</div>

@if($auto)
<p class="small text-muted mt-3">Lencana ini diberi secara automatik daripada rekod amalan, jadi ia kekal dan tidak perlu diurus.</p>
@else
@foreach($forms as $k => [$label, $cls, $ask, $eg, $help])
<form method="post" action="{{ route('parent.badges.show', [$child['id'], $b['code']]) }}" class="g-card">
    @csrf <input type="hidden" name="action" value="{{ $k }}">
    <label class="form-label fw-semibold mb-1" for="n-{{ $k }}">{{ $ask }}</label>
    <textarea class="form-control mb-1" id="n-{{ $k }}" name="note" rows="2" maxlength="255" required placeholder="{{ $eg }}">{{ old('action') === $k ? old('note') : '' }}</textarea>
    <div class="form-text mb-2">{{ $help }}</div>
    <button class="btn {{ $cls }} w-100">{{ $label }}</button>
</form>
@endforeach
@endif

<div class="g-section-title">Perjalanan lencana ini</div>
<div class="g-card">@include('partials.badge-story', ['events' => $events])</div>

@unless($auto)
<form method="post" action="{{ route('parent.badges.undo', [$child['id'], $b['code']]) }}" class="mt-3 text-center"
      data-confirm="{{ count($events) > 1 ? 'Batalkan langkah terakhir (' . \App\Services\Badges::ACTIONS[$last['action']] . ')? Lencana kembali kepada keadaan sebelumnya.' : 'Batalkan pemberian lencana ini? Ia akan hilang daripada paparan ' . $child['name'] . '.' }}">
    @csrf <input type="hidden" name="event" value="{{ $last['id'] }}">
    <button class="btn btn-sm btn-outline-danger">{{ count($events) > 1 ? 'Tersilap? Batalkan langkah terakhir' : 'Tersilap beri? Batalkan lencana' }}</button>
</form>
@endunless
@endsection
