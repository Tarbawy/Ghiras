{{-- Perakam suara anak (bacaan.js). $action, $back: laluan relatif; $mode: required|optional|off; $sent, $has: sudah dihantar / ada rakaman; $send, $skip: label butang --}}
@php use App\Services\Recordings; @endphp
<form method="post" action="{{ $action }}" enctype="multipart/form-data" class="g-sticky-actions g-recorder" data-recorder data-max="{{ Recordings::MAX_SECONDS }}" data-max-bytes="{{ Recordings::MAX_KB * 1024 - 65536 }}" data-need="{{ $mode === 'required' && !$sent ? 1 : 0 }}" data-done="{{ $back }}">
    @csrf
    @if($mode !== 'off')
    <div data-rec="idle">
        <button type="button" class="btn btn-danger btn-lg w-100 shadow" data-rec-start><i class="bi bi-mic-fill"></i> {{ $has ? 'Rakam semula' : 'Mula rakam' }}</button>
    </div>
    <div data-rec="live" hidden>
        <div class="d-flex align-items-center gap-2">
            <span class="g-rec-dot" data-rec-dot></span><span class="g-rec-time" data-rec-time role="timer">0:00</span>
            <span class="g-rec-level flex-grow-1"><span data-rec-level></span></span>
            <button type="button" class="btn btn-light border" data-rec-pause aria-label="Jeda"><i class="bi bi-pause-fill"></i></button>
            <button type="button" class="btn btn-danger" data-rec-stop><i class="bi bi-stop-fill"></i> Selesai</button>
        </div>
    </div>
    <div data-rec="ready" hidden>
        <audio controls class="w-100 mb-2" data-rec-preview></audio>
        <div class="d-flex gap-2"><button type="button" class="btn btn-light border" data-rec-again><i class="bi bi-arrow-counterclockwise"></i> Rakam semula</button>
        <button class="btn btn-primary btn-lg flex-grow-1" data-rec-send>{{ $send }}</button></div>
        <div class="small text-muted mt-1" data-rec-progress></div>
    </div>
    {{-- Tanpa mikrofon dalam pelayar: pilih rakaman daripada aplikasi perakam telefon --}}
    <div data-rec="file" hidden>
        <div class="small mb-2" data-rec-why></div>
        <input type="file" class="form-control mb-2" name="audio" accept="audio/*,.m4a,.mp3,.ogg,.webm,.aac" aria-label="Pilih fail rakaman">
        <button class="btn btn-primary w-100">{{ $send }}</button>
    </div>
    <noscript><input type="file" name="audio" accept="audio/*"><button class="btn btn-primary">Hantar</button></noscript>
    @endif
    @if($mode === 'off' || ($mode === 'optional' && !$sent))
        <button class="btn {{ $mode !== 'off' ? 'btn-link btn-sm' : 'btn-primary btn-lg shadow' }} w-100" data-rec-skip @disabled($sent)>{{ $sent ? 'Sudah dihantar' : ($mode !== 'off' ? 'Hantar tanpa rakaman' : $skip) }}</button>
    @endif
</form>
