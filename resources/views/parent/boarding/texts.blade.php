@extends('layouts.app', ['title' => 'Helaian hafazan'])
@section('content')
<div class="no-print">
    <a href="{{ route('parent.boarding.show', $p['id']) }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Tempoh asrama</a>
    <h1 class="h4 mt-2 mb-1">Helaian ayat dan hadith</h1>
    <p class="small text-muted">Teks dicetak daripada pelayar supaya huruf dan baris al-Quran kekal tepat. Ingatkan anak menyimpannya di tempat yang bersih dan dihormati.</p>
    <button type="button" class="btn btn-primary mb-3" onclick="window.print()"><i class="bi bi-printer"></i> Cetak</button>
</div>
<div data-bs-theme="light">
@forelse($quran as $t)
<div class="g-card g-print-page"><h2 class="h6">📖 {{ $t['ref'] }}</h2>@if($t['note'])<div class="small mb-2">{{ $t['note'] }}</div>@endif @include('partials.quran-passage', ['passage' => $t['passage'], 'translation' => $t['translation']])</div>
@empty @endforelse
@foreach($hadiths as $t)
<div class="g-card g-print-page"><h2 class="h6">📜 {{ $t['title'] }}</h2>@include('partials.hadith-text', ['h' => $t])</div>
@endforeach
@if(!$quran && !$hadiths)<div class="g-card g-empty"><div class="e">📖</div>Tiada bacaan atau hadith dalam tempoh ini.</div>@endif
</div>
@endsection
