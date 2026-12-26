{{-- Borang OMR mingguan. Kedudukan datang daripada OmrSheet: ubah teks sahaja di sini, jangan gerakkan bentuk. --}}
@php
    use App\Services\OmrSheet as O; use App\Support\Pdf;
    $font = fn (int $w) => resource_path("fonts/nunito-$w.ttf");
    $box = fn (float $x, float $y, float $w, float $h = 0) => "position:absolute;left:{$x}mm;top:{$y}mm;width:{$w}mm;" . ($h ? "height:{$h}mm;" : '');
@endphp
<!DOCTYPE html>
<html lang="ms"><head><meta charset="utf-8"><title>Borang Amalan Mingguan</title>
<style>
@font-face { font-family: 'Nunito'; font-weight: 400; src: url('{{ $font(400) }}') format('truetype'); }
@font-face { font-family: 'Nunito'; font-weight: 700; src: url('{{ $font(800) }}') format('truetype'); }
@page { margin: 0; }
body { margin: 0; font-family: 'Nunito'; font-size: 9pt; color: #111; line-height: 1; }
.page { position: relative; width: 210mm; height: 296.9mm; overflow: hidden; }
.next { page-break-before: always; }
.uni { font-family: 'DejaVu Sans'; font-size: .92em; }
.c { text-align: center; } .m { color: #555; }
</style></head><body>
@foreach($sheets as $i => $s)
@php $L = $s['layout']; $g = O::geometry($L); @endphp
<div class="page {{ $i ? 'next' : '' }}">
    <img src="data:image/svg+xml;base64,{{ base64_encode(O::svg($L, $s['code'])) }}" style="{{ $box(0, 0, 210, 297) }}">
    <div style="{{ $box(24, 11, 125) }}font-size:16pt;font-weight:700">Borang Amalan Mingguan</div>
    <div style="{{ $box(24, 19, 125) }}font-size:11pt">{{ $s['label'] }}</div>
    <div style="{{ $box(12, 27, 140) }}">Nama: @if($L['name'])<strong>{!! Pdf::text($L['name']) !!}</strong>@else ....................................................... <span class="m">(pilihan)</span>@endif</div>
    <div style="{{ $box(12, 34, 142) }}font-size:9pt;line-height:1.15">
        <strong>Cara menanda:</strong> hitamkan bulatan sepenuhnya dengan pen hitam, pen biru atau pensel 2B.
        Biarkan kosong jika tidak dilakukan. Bagi bulatan bernombor, hitamkan satu nombor sahaja.
        Jika tersilap, bulatkan nombor hari itu. Ia boleh dibetulkan semasa kertas ini diimbas.<br>
        <strong>Jaga kertas ini:</strong> jangan conteng kod QR dan empat petak hitam di penjuru.
    </div>
    <div style="{{ $box(O::QR['x'] - 5, O::QR['y'] + O::QR['s'] + 1.2, O::QR['s'] + 10) }}font-size:6.5pt" class="c m">{{ implode(' ', str_split($s['code'], 4)) }}</div>
    <div style="{{ $box(O::LEFT + 2, O::TOP + 1.9, O::LABEL - 4) }}font-weight:700">Amalan</div>
    @foreach(DAY_NAMES as $d => $n)
        <div style="{{ $box(O::dayX($d), O::TOP + .3, O::DAY) }}font-size:8.5pt;line-height:.95;{{ $L['days'] & (1 << $d) ? '' : 'color:#999;' }}" class="c"><strong>{{ $n }}</strong><br>{{ tarikh(date('Y-m-d', strtotime("{$s['week_on']} +$d days")), false, true) }}</div>
    @endforeach
    @foreach($L['rows'] as $r => $row)
        @php $long = mb_strlen($row['name'] . $row['unit']) > 30; @endphp
        <div style="{{ $box(O::LEFT + 2, $g['rows'][$r]['y'] + $g['rows'][$r]['h'] / 2 - ($long ? 4.2 : 2.6), O::LABEL - 4) }}font-size:9pt;line-height:.95"><strong>{!! Pdf::text(mb_strimwidth($row['name'], 0, 60, '…')) !!}</strong>@if($row['unit']) <span class="m">({!! Pdf::text($row['unit']) !!})</span>@endif</div>
    @endforeach
    @php $star = $g['rows'][count($L['rows'])]; @endphp
    <div style="{{ $box(O::LEFT + 2, $star['y'] + .7, O::LABEL - 4) }}font-size:8pt;line-height:.95"><span class="uni">★</span> Ada perkara yang mahu saya bincangkan dengan ayah atau ibu</div>
    @foreach($g['bubbles'] as $b)
        @if(count($L['rows'][$b['r']]['opts'] ?? [1]) > 1)<div style="{{ $box($b['x'] - 2.2, $b['y'] - 1.65, 4.4) }}font-size:6pt;color:#999" class="c">{{ $b['v'] }}</div>@endif
    @endforeach
    @if($L['lines'])
        <div style="{{ $box(O::LEFT, $g['bottom'] + 5, 186) }}"><strong>Muhasabah minggu ini</strong> <span class="m">Tulis yang kamu selesa sahaja, kerana kertas boleh dibaca oleh orang lain.</span></div>
        @foreach(['Saya bersyukur kerana', 'Saya mahu memperbaiki', 'Azam minggu depan'] as $k => $q)
            @if($g['bottom'] + 17 + $k * 16 < 275)<div style="{{ $box(O::LEFT, $g['bottom'] + 13.6 + $k * 16, 40) }}">{{ $q }}</div>@endif
        @endforeach
    @endif
    <div style="{{ $box(24, 280.5, 162) }}font-size:7.5pt;line-height:1.1" class="c m">Ghiras. Tandakan dengan jujur, walaupun ada yang kosong. Allah Maha Mengetahui usaha kamu.<br>Kertas ini melatih diri kamu sendiri. Ia bukan pertandingan.</div>
</div>
@endforeach
</body></html>
