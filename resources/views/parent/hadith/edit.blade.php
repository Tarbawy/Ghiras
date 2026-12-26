@extends('layouts.app', ['title' => $h ? 'Semak Hadith' : 'Tambah Hadith'])
@section('content')
@php
    use App\Services\Hadiths;
    $v = fn ($k, $def = null) => old($k, $h[$k] ?? $def);
    $ok = $h && $h['approved_at'];
    $long = $h && count(Hadiths::words($h['matn'])) > Hadiths::LONG_WORDS;
@endphp
<a href="{{ route('parent.hadith.library') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Koleksi hadith</a>
<h1 class="h4 my-2">{{ $h ? $h['title'] : 'Tambah hadith sendiri' }}</h1>
@if($h)
<div class="g-card" style="max-width:720px">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <span class="g-chip {{ $ok ? 'g-chip-emerald' : 'g-chip-gold' }}">{{ $ok ? '✅ Diluluskan' : '🔎 Draf' }}</span>
        <span class="small text-muted flex-grow-1">@if($ok){{ $h['approver'] ? 'oleh ' . $h['approver'] . ', ' : '' }}{{ tarikh($h['approved_at'], false, true) }}@endif</span>
        @include('partials.hadith-tools')
    </div>
    @include('partials.hadith-text')
    @if($h['source_url'])<a class="small" href="{{ $h['source_url'] }}" target="_blank" rel="noopener noreferrer"><i class="bi bi-box-arrow-up-right"></i> Buka halaman sumber</a>@endif
    @if($long)<div class="small text-muted mt-2">Hadith ini agak panjang untuk dihafal sekali gus. Anda boleh menyimpan sebahagiannya sahaja dan menandakannya sebagai petikan.</div>@endif
</div>
@endif
<form method="post" class="g-card p-4" style="max-width:720px" action="{{ $h ? route('parent.hadith.edit', $h['id']) : route('parent.hadith.create') }}">
    @csrf
    @if($h && $h['code'] && !$ok)<div class="g-principle mb-3">Matan, perawi dan rujukan disalin daripada halaman sumber di atas. <strong>Terjemahan dan pengajaran ialah draf yang ditulis oleh AI (Claude)</strong>, jadi sila semak dan ubah mengikut penilaian anda.</div>@endif
    <div class="row g-2">
        <div class="col-3 col-sm-2 mb-2"><label class="form-label fw-semibold" for="hd-icon">Ikon</label><input class="form-control text-center fs-4 p-1" id="hd-icon" name="icon" value="{{ $v('icon', '📜') }}" maxlength="16" autocomplete="off"></div>
        <div class="col-9 col-sm-10 mb-2"><label class="form-label fw-semibold" for="hd-title">Tajuk</label><input class="form-control" id="hd-title" name="title" value="{{ $v('title') }}" maxlength="120" required placeholder="cth. Jangan marah"></div>
    </div>
    <div class="mb-3"><label class="form-label fw-semibold" for="hd-matn">Matan (Arab, dengan baris)</label><textarea class="form-control g-matn-input" id="hd-matn" name="matn" rows="4" maxlength="2000" dir="rtl" lang="ar" required>{{ $v('matn') }}</textarea></div>
    <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="is_excerpt" value="1" id="hd-ex" @checked(session()->hasOldInput() ? old('is_excerpt') : ($h['is_excerpt'] ?? false))><label class="form-check-label" for="hd-ex">Ini petikan daripada hadith yang lebih panjang</label></div>
    <div class="row g-2">
        <div class="col-sm-6 mb-2"><label class="form-label fw-semibold" for="hd-nar">Perawi</label><input class="form-control" id="hd-nar" name="narrator" value="{{ $v('narrator') }}" maxlength="120" placeholder="cth. Abu Hurairah"></div>
        <div class="col-sm-6 mb-2"><label class="form-label fw-semibold" for="hd-src">Sumber</label><input class="form-control" id="hd-src" name="source" value="{{ $v('source') }}" maxlength="120" placeholder="cth. Sahih al-Bukhari"></div>
        <div class="col-6 mb-2"><label class="form-label fw-semibold" for="hd-no">Nombor</label><input class="form-control" id="hd-no" name="number" value="{{ $v('number') }}" maxlength="40"></div>
        <div class="col-6 mb-2"><label class="form-label fw-semibold" for="hd-gr">Darjat</label><input class="form-control" id="hd-gr" name="grade" value="{{ $v('grade') }}" maxlength="60" placeholder="cth. Sahih"></div>
        <div class="col-12 mb-3"><label class="form-label fw-semibold" for="hd-url">Pautan sumber (pilihan)</label><input type="url" class="form-control" id="hd-url" name="source_url" value="{{ $v('source_url') }}" maxlength="255"></div>
    </div>
    <div class="mb-3"><label class="form-label fw-semibold" for="hd-tr">Terjemahan</label><textarea class="form-control" id="hd-tr" name="translation" rows="4" maxlength="3000">{{ $v('translation') }}</textarea></div>
    <div class="mb-3"><label class="form-label fw-semibold" for="hd-ls">Pengajaran ringkas untuk anak</label><textarea class="form-control" id="hd-ls" name="lesson" rows="4" maxlength="3000">{{ $v('lesson') }}</textarea></div>
    <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="checked" value="1" id="hd-ck"><label class="form-check-label" for="hd-ck">Saya telah menyemak matan, rujukan, terjemahan dan pengajaran di atas.</label></div>
    <div class="d-flex flex-wrap gap-2">
        <button name="action" value="approve" class="btn btn-primary btn-lg flex-grow-1">{{ $ok ? 'Simpan dan luluskan semula' : 'Luluskan' }}</button>
        <button name="action" value="draft" class="btn btn-outline-secondary" formnovalidate>{{ $ok ? 'Tarik balik kelulusan' : 'Simpan draf' }}</button>
    </div>
    <div class="form-text">{{ $ok ? 'Jika kelulusan ditarik balik, hadith ini disembunyikan daripada semua anak sehingga diluluskan semula.' : 'Anak tidak dapat melihat hadith yang masih draf.' }}</div>
</form>
@if($h && !$h['archived_at'])
<form method="post" action="{{ route('parent.hadith.archive', $h['id']) }}" class="text-center mt-3" style="max-width:720px">@csrf<input type="hidden" name="on" value="1"><button class="btn btn-link btn-sm text-muted">Tidak mahu menggunakan hadith ini? Masukkan ke arkib</button></form>
@endif
@endsection
@push('scripts')<script src="{{ asset_v('assets/js/bacaan.js') }}"></script>@endpush
