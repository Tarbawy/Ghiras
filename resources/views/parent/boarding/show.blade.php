@extends('layouts.app', ['title' => 'Asrama ' . $c['name']])
@section('content')
@php $left = array_filter($sheets, fn ($s) => !$s['done'] && end($s['days']) >= today_str()); $saved = array_filter($sheets, fn ($s) => $s['done']); @endphp
@if(session('sheet_saved'))<span hidden data-sheet-saved="{{ session('sheet_saved') }}"></span>@endif
<a href="{{ route('parent.boarding') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Mod Asrama</a>
<div class="g-card mt-2">
    <div class="d-flex align-items-center gap-3">
        <div class="g-avatar">{{ $c['avatar'] ?: '👦' }}</div>
        <div class="flex-grow-1"><h1 class="h5 mb-0">🏫 {{ $c['name'] }} di asrama</h1><div class="small text-muted">{{ tarikh($p['starts_on'], false) }} hingga {{ tarikh($p['ends_on'], false) }}</div></div>
        <a href="{{ route('parent.boarding.edit', $p['id']) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i> Ubah</a>
    </div>
</div>

<div class="g-card">
    <div class="g-card-title">🖨️ Sebelum ke asrama</div>
    @if($left)
    <a href="{{ route('parent.boarding.pdf', $p['id']) }}" class="btn btn-primary w-100"><i class="bi bi-file-earmark-pdf"></i> Muat turun {{ count($left) }} borang (PDF)</a>
    <div class="small text-muted mt-2">Cetak pada kertas A4 putih, satu helai seminggu. Mana-mana skala cetakan boleh dibaca, asalkan empat petak hitam di penjuru tercetak penuh.</div>
    @else<div class="small text-muted">Semua minggu telah berlalu atau disimpan. Butang pencetak di bawah masih boleh digunakan untuk mencetak satu minggu.</div>@endif
    @if($quran || $hadiths)<a href="{{ route('parent.boarding.texts', $p['id']) }}" class="btn btn-light border w-100 mt-2"><i class="bi bi-book"></i> Helaian ayat dan hadith untuk dibawa</a>@endif
</div>

<div class="g-card">
    <div class="g-card-title">📷 Semasa pulang</div>
    <a href="{{ route('parent.boarding.scan') }}" class="btn btn-primary w-100 mb-2"><i class="bi bi-camera"></i> Imbas borang</a>
    @include('partials.boarding-sheets', ['role' => 'parent', 'pdf' => $p['id']])
</div>

<div class="g-card">
    <div class="g-card-title">🎧 Tasmik</div>
    @if($quran || $hadiths)
    <p class="small text-muted">Dengar bacaan anak secara bersemuka, kemudian sahkan terus tanpa rakaman. Tarikh yang berlalu tidak membawa hukuman.</p>
    <div class="g-list">
        @foreach($quran as $t)<a class="g-item text-decoration-none text-body" href="{{ route('parent.quran.show', $t['id']) }}"><span class="emoji">📖</span><span class="body"><span class="name">{{ $t['ref'] }}</span><span class="meta d-block">Bacaan al-Quran</span></span><i class="bi bi-chevron-right text-muted"></i></a>@endforeach
        @foreach($hadiths as $t)<a class="g-item text-decoration-none text-body" href="{{ route('parent.hadith.show', $t['id']) }}"><span class="emoji">📜</span><span class="body"><span class="name">{{ $t['title'] }}</span><span class="meta d-block">Hadith</span></span><i class="bi bi-chevron-right text-muted"></i></a>@endforeach
    </div>
    @else
    <p class="small text-muted mb-2">Belum ada bacaan atau hadith dalam tempoh ini. Tugasan yang diberi akan muncul di sini, dan teksnya boleh dicetak untuk dibawa ke asrama.</p>
    <div class="d-flex flex-wrap gap-2"><a href="{{ route('parent.quran.create') }}" class="btn btn-sm btn-light border">Beri bacaan al-Quran</a><a href="{{ route('parent.hadith.assign') }}" class="btn btn-sm btn-light border">Beri hadith</a></div>
    @endif
</div>
@unless($saved)<form method="post" action="{{ route('parent.boarding.delete', $p['id']) }}" class="text-center mt-3" data-confirm="Padam tempoh asrama ini? Borang yang sudah dicetak tidak boleh diimbas lagi.">@csrf<button class="btn btn-link btn-sm text-danger">Padam tempoh ini</button></form>@endunless
@endsection
@push('scripts')<script src="{{ asset_v('assets/js/asrama.js') }}"></script>@endpush
