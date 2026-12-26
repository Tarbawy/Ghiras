@extends('layouts.app', ['title' => 'Bacaan al-Quran'])
@section('content')
@php use App\Services\QuranTasks; @endphp
<h1 class="h4 mb-3">📖 Bacaan al-Quran saya</h1>
@foreach(['today' => null, 'sent' => '⏳ Menunggu ayah atau ibu', 'later' => '📅 Akan datang', 'done' => '✅ Sudah disahkan'] as $k => $title)
    @if($title && $board[$k])<div class="g-section-title">{{ $title }}</div>@endif
    @foreach($board[$k] as $t)
    <a href="{{ route('child.quran.show', $t['id']) }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body {{ $k === 'later' ? 'opacity-75' : '' }} {{ $t['status'] === 'returned' ? 'g-talk' : '' }}">
        <span class="fs-2">{{ ['today' => '📖', 'sent' => '🎙️', 'later' => '🌙', 'done' => '🌟'][$k] }}</span>
        <span class="flex-grow-1 min-w-0">
            <span class="fw-bold d-block">{{ $t['ref'] }}</span>
            <span class="small text-muted">@if($t['status'] === 'returned')Baca sekali lagi. Lihat pesanan ayah atau ibu @elseif($k === 'done' && $t['parent_comment'])💌 {{ \Illuminate\Support\Str::limit($t['parent_comment'], 70) }} @elseif($k === 'today'){{ $t['read_on'] === today_str() ? 'Untuk hari ini' : 'Belum sempat dibaca. Bila-bila masa pun boleh' }} @else{{ tarikh($t['read_on'], true, true) }}@endif</span>
        </span>
        <i class="bi bi-chevron-right text-muted"></i>
    </a>
    @endforeach
    @if($k === 'today' && !$board['today'])
    <div class="g-card g-empty"><div class="e">🌿</div><div class="fw-bold">Tiada bacaan yang menunggu kamu</div><p class="small mb-0">Kamu tetap boleh membaca al-Quran bila-bila masa dan merekodnya di Amalan.</p></div>
    @endif
@endforeach
@endsection
