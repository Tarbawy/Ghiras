{{-- Pencapaian lain dalam tempoh laporan. $r --}}
@php
    $wins = array_filter([
        $r['quran']['n'] ? ['📖', "{$r['quran']['n']} sesi bacaan al-Quran disahkan", $r['quran']['ayat'] . ' ayat'] : null,
        $r['hadith']['n'] ? ['📜', "{$r['hadith']['n']} latihan hadith disahkan", $r['hadith']['memorised'] ? 'Dihafal: ' . implode(', ', $r['hadith']['memorised']) : ''] : null,
        $r['missions'] ? ['🎯', count($r['missions']) . ' misi dijayakan', implode(', ', array_column($r['missions'], 'title'))] : null,
        $r['badges'] ? ['🏅', count($r['badges']) . ' lencana', implode(', ', array_map(fn ($b) => $b['icon'] . ' ' . $b['name'] . ' (' . $b['level'] . ')', $r['badges']))] : null,
    ]);
@endphp
@if($wins)
<div class="g-card"><div class="g-card-title">🌟 Pencapaian</div><ul class="g-list">
    @foreach($wins as [$i, $t, $s])<li class="g-item"><div class="emoji">{{ $i }}</div><div class="body"><div class="name">{{ $t }}</div>@if($s)<div class="meta">{{ $s }}</div>@endif</div></li>@endforeach
</ul></div>
@endif
