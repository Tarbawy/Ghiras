@extends('layouts.app', ['title' => $game[1], 'bodyClass' => 'g-playing'])
{{-- $left = null: cubaan ibu bapa, tanpa GP dan tanpa had masa --}}
@section('content')
<div id="g-play" class="g-play" data-game="{{ $code }}" data-icon="{{ $game[0] }}" data-name="{{ $game[1] }}" data-left="{{ $left }}" data-beat="{{ \App\Services\Games::BEAT }}"
    data-player="{{ $player }}" data-back="{{ $back }}" @if($left !== null) data-clock="{{ rel_route('child.games.clock') }}" data-deeds="{{ route('child.activities') }}" @endif>
    <div class="g-play-bar">
        <a href="{{ $back }}" class="btn btn-light border btn-sm"><i class="bi bi-arrow-left"></i> Keluar</a>
        <h1 class="h6 mb-0 flex-grow-1 text-center text-truncate">{{ $game[0] }} {{ $game[1] }}</h1>
        <span class="g-play-time" role="timer" aria-label="Baki masa"><i class="bi bi-stopwatch"></i> <span data-time></span></span>
        <button type="button" class="btn btn-light border btn-sm" data-pause disabled aria-label="Jeda"><i class="bi bi-pause-fill"></i></button>
    </div>
    <div class="g-play-area">
        <div data-stage class="g-play-stage"></div>
        <div data-cover class="g-play-cover"></div>
    </div>
</div>
@endsection
@push('scripts')
<script src="{{ asset_v("assets/js/permainan/$code.js") }}"></script>
<script src="{{ asset_v('assets/js/permainan/teras.js') }}"></script>
@endpush
