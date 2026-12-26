{{-- Senarai borang mingguan. $sheets: Boarding::sheets(), $role: parent | child, $pdf (pilihan): id tempoh untuk butang cetak --}}
<div class="g-list">
@foreach($sheets as $s)
    @php $over = end($s['days']) < today_str(); @endphp
    <div class="g-item">
        <div class="emoji">{{ $s['done'] ? '✅' : ($over ? '📥' : '📄') }}</div>
        <div class="body">
            <div class="name">{{ $s['label'] }}</div>
            <div class="meta">
                @if($s['done'])Disimpan {{ tarikh($s['done']['at'], false, true) }}{{ $s['done']['parent'] ? ', diisi oleh ibu bapa' : ($role === 'parent' ? ', diisi oleh anak' : '') }}
                @elseif(!$s['open'])Belum bermula
                @elseif($over)Belum diisi
                @else Minggu ini @endif
                @if($role === 'parent' && $s['printed_at'] && !$s['done']) · sudah dicetak @endif
                @if($role === 'parent' && $s['starred']) · ★ mahu berbincang @endif
            </div>
        </div>
        <div class="d-flex gap-1">
            @isset($pdf)<a href="{{ route('parent.boarding.pdf', ['period' => $pdf, 'minggu' => $s['week_on']]) }}" class="btn btn-sm btn-light border" title="Cetak borang {{ $s['label'] }}" aria-label="Cetak borang {{ $s['label'] }}"><i class="bi bi-printer"></i></a>@endisset
            @if($s['open'])<a href="{{ route("$role.boarding.sheet", $s['done']['id'] ?? $s['id']) }}" class="btn btn-sm {{ $s['done'] ? 'btn-light border' : 'btn-outline-primary' }}">{{ $s['done'] ? 'Lihat' : 'Isi' }}</a>@endif
        </div>
    </div>
@endforeach
</div>
