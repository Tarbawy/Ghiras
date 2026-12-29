@extends('layouts.app', ['title' => $game[1], 'bodyClass' => 'g-playing'])
@section('content')
@php use App\Services\Duel; use App\Services\Together; use App\Services\WordMatch; $words = WordMatch::is($r['game']); $duel = Duel::is($r['game']); @endphp
{{-- Semua isi bilik dilukis oleh bersama.js daripada keadaan yang dihantar pelayan --}}
<div id="g-room" class="g-room" data-url="{{ rel_route($base . '.room', $r['id']) }}" data-share="{{ rel_route($base . '.share', $r['id']) }}" data-back="{{ rel_route($base) }}" @unless($parent) data-call="{{ rel_route('child.together.call', $r['id']) }}" @endunless
    data-game="{{ $r['game'] }}" data-questions="{{ Together::QUESTIONS }}" data-max="{{ Together::seats($r['game']) }}" data-cap="{{ $prizes['cap'] }}" data-effort="{{ $duel ? Duel::EFFORT : ($words ? WordMatch::EFFORT : Together::EFFORT) }}">
    <div class="g-play-bar">
        <a href="{{ route($base) }}" class="btn btn-light border btn-sm" data-exit><i class="bi bi-arrow-left"></i> Keluar</a>
        <h1 class="h6 mb-0 flex-grow-1 text-center text-truncate">{{ $game[0] }} {{ $game[1] }} · {{ $topic }}</h1>
        <span class="g-play-time" role="timer" aria-label="Baki masa" hidden><i class="bi bi-stopwatch"></i> <span data-time></span></span>
    </div>
    @if($r['is_trial'])<p class="small text-muted text-center mb-2">🧪 Cubaan dengan robot. Tiada GP dan tiada rekod.</p>@endif
    <div data-stage><p class="text-center text-muted py-5">Sebentar…</p></div>

    <template data-how>@foreach($game[3] as $line)<li>{{ $line }}</li>@endforeach</template>
    <template data-share-form>
        <details class="g-card">
            <summary class="fw-bold">📱 Kongsi peranti ini dengan {{ $parent ? 'anak' : 'adik-beradik' }}</summary>
            <form class="mt-2">
                <div class="g-pick is-small mb-2">
                    @foreach($siblings as $s)<label data-sib="{{ $s['id'] }}"><input type="radio" name="child" value="{{ $s['id'] }}" required><span>{{ $s['avatar'] ?: '🧒' }} <b>{{ $s['name'] }}</b></span></label>@endforeach
                </div>
                <div class="input-group"><input type="password" class="form-control" name="pin" inputmode="numeric" pattern="[0-9]{4,6}" maxlength="6" autocomplete="off" placeholder="PIN dia" aria-label="PIN" required><button class="btn btn-primary">Masuk</button></div>
                <div class="small text-danger mt-1" data-error role="alert"></div>
            </form>
        </details>
    </template>
    <form method="post" action="{{ route($r['is_trial'] ? 'parent.play.trial' : $base) }}" data-again hidden>@csrf @if($r['is_trial'])<input type="hidden" name="age" value="{{ $r['trial_age'] }}">@endif<input type="hidden" name="game" value="{{ $r['game'] }}">@foreach($duel ? ['minutes' => Duel::minutes($r['topic'])] : ($words ? ['lang' => WordMatch::lang($r['topic']), 'long' => WordMatch::minutes($r['topic'])] : ['topic' => $r['topic']]) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach</form>
</div>
@endsection
@push('scripts')
@if(\App\Services\Duel::is($r['game']))<script src="{{ asset_v('assets/js/permainan/papan.js') }}"></script>@endif
@if(\App\Services\WordMatch::is($r['game']))<script src="{{ asset_v('assets/js/permainan/kata.js') }}"></script>@endif
@if(\App\Services\SnakeQuiz::is($r['game']))<script src="{{ asset_v('assets/js/permainan/tangga.js') }}"></script>@endif
<script src="{{ asset_v('assets/js/permainan/bersama.js') }}"></script>
@endpush
