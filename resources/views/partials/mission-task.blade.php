{{-- Kemajuan satu tugasan misi. $p = $u['tasks'][id]; $me = id anak yang melihat (null = ibu bapa) --}}
@php
    $t = $p['task']; $me ??= null;
    $unit = $t['measure'] === 'total' ? $t['unit'] : 'hari';
@endphp
@if($t['measure'] === 'once' && count($p['each']) === 1){{ $p['ok'] ? 'Sudah siap' : 'Sekali siap' }}
@elseif($t['measure'] === 'once'){{ $p['have'] }} / {{ $p['need'] }} anak sudah siap
@elseif($me && !$p['shared'] && count($p['each']) > 1){{ num($p['each'][$me]['have']) }} / {{ num($p['each'][$me]['need']) }} {{ $unit }}{{ $t['measure'] === 'streak' ? ' berturut-turut' : '' }}{{ $p['each'][$me]['ok'] && !$p['ok'] ? ' · bahagian kamu cukup, bantu yang lain' : '' }}
@else{{ num($p['have']) }} / {{ num($p['need']) }} {{ $unit }}{{ $t['measure'] === 'streak' ? ' berturut-turut' : '' }}@if($me && $p['shared']) · sumbangan saya {{ num($p['each'][$me]['have']) }}@endif
@endif
