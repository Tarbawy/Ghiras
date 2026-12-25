{{-- Satu lencana. $b: icon, name, level, dim. Pilihan: $plain (tanpa nama), $locked (belum dicapai) --}}
@php $lv = $b['level'] ?? 0; $tier = [0 => 'none', 1 => 'bronze', 2 => 'silver', 3 => 'gold'][$lv]; @endphp
<span class="g-badge is-{{ $tier }} {{ !empty($b['dim']) ? 'is-dim' : '' }} {{ !empty($locked) ? 'is-locked' : '' }}">
    <span class="g-medal" aria-hidden="true">{{ $b['icon'] }}</span>
    @if(empty($plain))
    <span class="n">{{ $b['name'] }}</span>
    @if($lv)<span class="t">{{ \App\Services\Badges::LEVELS[$lv] }}{{ !empty($b['dim']) ? ' · malap' : '' }}</span>@endif
    @endif
</span>
