{{-- Pilihan avatar: grid emoji + kotak "Emoji lain" (avatar_lain) untuk sebarang emoji. --}}
@php
    $current = $value ?? '';
    $inList = in_array($current, avatar_options(), true);
    $other = old('avatar_lain', $inList ? '' : $current);
@endphp
<div class="g-emoji-field" data-emoji-field>
    <div class="emoji-picker">
        @foreach(avatar_options() as $a)
            <label><input type="radio" name="avatar" value="{{ $a }}" @checked($other === '' && $current === $a)><span>{{ $a }}</span></label>
        @endforeach
    </div>
    <div class="d-flex align-items-center gap-2 mt-2">
        <label class="small fw-semibold text-nowrap" for="avatar_lain_{{ $id ?? 'f' }}">Emoji lain</label>
        <input class="form-control text-center fs-4 p-1 g-emoji-input" id="avatar_lain_{{ $id ?? 'f' }}" name="avatar_lain" value="{{ $other }}" maxlength="16" autocomplete="off" placeholder="➕" aria-describedby="avatar_lain_help_{{ $id ?? 'f' }}">
        <span class="small text-muted" id="avatar_lain_help_{{ $id ?? 'f' }}">Tekan, kemudian pilih dari papan kekunci emoji 😀</span>
    </div>
</div>
