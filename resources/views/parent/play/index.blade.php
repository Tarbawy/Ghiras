@extends('layouts.app', ['title' => 'Main Bersama'])
@section('content')
@php use App\Services\Together; $youngest = array_key_first($ages); @endphp
<h1 class="h4 mb-1">🤝 Main bersama</h1>
<p class="small text-muted">Bermain dengan anak yang tiada teman, atau cuba dahulu setiap permainan dengan robot sebelum anak-anak memainkannya.</p>
<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="{{ route('parent.playtime') }}" class="btn btn-outline-primary">🎁 Beri masa bermain</a>
    <a href="{{ route('parent.quiz') }}" class="btn btn-outline-primary">❓ Soalan kuiz</a>
    <a href="{{ route('parent.together') }}" class="btn btn-outline-primary">⚙️ Tetapan dan rekod</a>
</div>

<div id="g-lobby" data-url="{{ rel_route('parent.play.rooms') }}">@include('child.together._rooms')</div>
@if($why)<div class="g-card small">🌿 Anak-anak belum boleh bermain sekarang. {{ $why }} Anda masih boleh mencuba permainan dengan robot.</div>@endif

<form method="post" action="{{ route('parent.play') }}" class="g-ajak">
    @csrf
    @include('child.together._pick')
    <div class="for-age">
        <label class="form-label fw-semibold mt-3" for="tr-age">Umur untuk cubaan</label>
        <select class="form-select" id="tr-age" name="age">
            @foreach($ages as $age => $names)<option value="{{ $age }}" @selected($age === $youngest)>{{ $age }} tahun ({{ implode(', ', $names) }})</option>@endforeach
            <option value="">Dewasa</option>
        </select>
        <div class="form-text">Semasa mencuba, anda melihat soalan seperti yang diterima oleh anak seumur ini. Semasa bermain dengan anak, anda menerima soalan orang dewasa.</div>
    </div>
    @foreach($games as $code => $g)
    <div class="g-card for-game for-{{ $code }} mt-3">
        <div class="fw-bold mb-1">{{ $g[0] }} Cara bermain {{ $g[1] }}</div>
        <ul class="mb-0 ps-3 small">@foreach($g[3] as $line)<li>{{ $line }}</li>@endforeach</ul>
        @unless(isset($openGames[$code]))<div class="small text-danger mt-2">Permainan ini masih ditutup untuk anak-anak.</div>@endunless
    </div>
    @endforeach
    <div class="d-grid gap-2 mt-3">
        <button class="btn btn-gold btn-lg" formaction="{{ route('parent.play.trial') }}">🧪 Cuba dengan robot</button>
        @unless($why)<button class="btn btn-primary btn-lg">🎮 Ajak anak bermain</button>@endunless
    </div>
</form>

<div class="g-section-title mt-4">🔓 Permainan untuk anak</div>
<form method="post" action="{{ route('parent.play.games') }}" class="g-card">
    @csrf
    <p class="small text-muted mb-2">Matikan permainan yang belum anda cuba atau belum sesuai. Anak hanya melihat permainan yang dibuka.</p>
    @foreach($games as $code => $g)
    <div class="form-check form-switch py-1">
        <input class="form-check-input" type="checkbox" role="switch" id="op-{{ $code }}" name="open[]" value="{{ $code }}" @checked(isset($openGames[$code]))>
        <label class="form-check-label" for="op-{{ $code }}">{{ $g[0] }} {{ $g[1] }}</label>
    </div>
    @endforeach
    <button class="btn btn-primary w-100 mt-2">Simpan</button>
</form>
@endsection
@push('scripts')
<script src="{{ asset_v('assets/js/permainan/bersama.js') }}"></script>
@endpush
