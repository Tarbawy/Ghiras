@php
    use App\Services\Reports; use App\Support\Pdf;
    $t = fn ($s) => Pdf::text($s);
    $img = fn (string $view, array $d) => 'data:image/svg+xml;base64,' . base64_encode(trim(view($view, $d + ['print' => true])->render()));
    [$unit, $prevName] = Reports::TYPES[$r['type']];
    $sign = fn (?int $v) => $v === null ? '–' : ($v > 0 ? "+$v" : ($v < 0 ? '–' . -$v : '0'));
    $font = fn (int $w) => resource_path("fonts/nunito-$w.ttf");
@endphp
<!DOCTYPE html>
<html lang="ms"><head><meta charset="utf-8"><title>Laporan Ghiras</title>
<style>
@font-face { font-family: 'Nunito'; font-weight: 400; src: url('{{ $font(400) }}') format('truetype'); }
@font-face { font-family: 'Nunito'; font-weight: 700; src: url('{{ $font(800) }}') format('truetype'); }
@page { margin: 14mm 15mm 16mm; }
body { font-family: 'Nunito'; font-size: 10pt; color: #1e293b; line-height: 1.1; }
.uni { font-family: 'DejaVu Sans'; font-size: .92em; }
.head { border-bottom: 2pt solid #059669; padding-bottom: 6pt; margin-bottom: 10pt; }
.head h1 { font-size: 18pt; margin: 0; color: #047857; }
.muted { color: #64748b; }
h2 { font-size: 11.5pt; margin: 12pt 0 4pt; color: #047857; }
table { width: 100%; border-collapse: collapse; }
.figs td { width: 25%; background: #ecfdf5; border: 3pt solid #fff; padding: 7pt 8pt; font-size: 8.5pt; color: #475569; vertical-align: top; }
.figs b { display: block; font-size: 17pt; color: #047857; line-height: 1; margin-bottom: 2pt; }
.list th { text-align: left; font-size: 8.5pt; color: #64748b; border-bottom: 1pt solid #cbd5e1; padding: 3pt 4pt; }
.list td { border-bottom: .5pt solid #e2e8f0; padding: 3.2pt 4pt; }
.list .n { text-align: right; width: 58pt; }
.bar { background: #e2e8f0; height: 5pt; width: 100pt; } .bar div { background: #059669; height: 5pt; }
tr { page-break-inside: avoid; } h2 { page-break-after: avoid; }
.foot { position: fixed; bottom: -9mm; left: 0; right: 0; font-size: 7.5pt; color: #64748b; }
</style></head><body>
<div class="foot">Ghiras · {{ tarikh(today_str(), false) }} · Perbandingan dengan diri anak sendiri. Mata aplikasi bukan pahala di sisi Allah.</div>
<div class="head"><h1>Laporan {!! $t($child['name']) !!}</h1><div>{{ $r['label'] }}@if($r['running']) (masih berjalan)@endif <span class="muted">· {!! $t($family) !!}</span></div></div>
@if($r['pct'] === null)
<p>Belum ada rekod dalam tempoh ini.</p>
@else
<table class="figs"><tr>
    <td><b>{{ $r['pct'] }}%</b>Purata pencapaian @if($r['delta'] !== null)({{ $sign($r['delta']) }} berbanding {{ $r['prev_label'] }})@endif</td>
    <td><b>{{ $r['hit'] }}</b>hari mencapai {{ $r['threshold'] }}% atau lebih</td>
    <td><b>{{ $r['best'] }}</b>hari berturut-turut terbaik</td>
    <td><b>{{ num($r['gp']) }}</b>GP diperoleh</td>
</tr></table>
<h2>{{ $r['type'] === 'tahun' ? 'Purata setiap bulan' : 'Pencapaian setiap hari' }}</h2>
<img src="{{ $img('charts.trend', ['points' => $r['points'], 'threshold' => $r['threshold']]) }}" style="width: 160mm; height: 75.5mm">
<div class="muted" style="font-size:8pt">Garis putus-putus: sasaran istiqamah {{ $r['threshold'] }}%.</div>
<h2>Domain</h2>
<table><tr>
    <td style="vertical-align: top"><table class="list"><tr><th>Domain</th><th class="n">{{ $prevName }}</th><th class="n">{{ $unit }} ini</th><th class="n">Perubahan</th></tr>
        @foreach(array_values($r['domains']) as $i => $d)<tr><td>{{ $i + 1 }}. {!! $t($d['name']) !!}</td><td class="n">{{ $d['prev'] === null ? '–' : $d['prev'] . '%' }}</td><td class="n"><strong>{{ $d['pct'] }}%</strong></td><td class="n">{{ $sign($d['delta']) }}</td></tr>@endforeach
    </table></td>
    @if(count($r['domains']) >= 3)<td style="width: 62mm; vertical-align: top; text-align: center"><img src="{{ $img('charts.radar', ['domains' => $r['domains']]) }}" style="width: 58mm; height: 49.5mm"><div class="muted" style="font-size:7.5pt">Garis penuh: {{ mb_strtolower($unit) }} ini. Garis putus-putus: {{ mb_strtolower($prevName) }}, jika ada.</div></td>@endif
</tr></table>
<h2 style="page-break-before: always; margin-top: 0">Setiap amalan</h2>
<table class="list"><tr><th>Amalan</th><th>Domain</th><th></th><th class="n">Pencapaian</th></tr>
@foreach($r['acts'] as $a)<tr><td>{!! $t($a['name']) !!}</td><td class="muted">{!! $t($a['domain']) !!}</td><td style="width: 104pt"><div class="bar"><div style="width: {{ $a['pct'] }}%"></div></div></td><td class="n"><strong>{{ $a['pct'] }}%</strong></td></tr>@endforeach
</table>
@php
    $wins = array_filter([
        $r['extra'] ? 'Amalan tambahan: ' . implode(', ', array_map(fn ($a) => $a['name'] . ' (' . num($a['qty']) . ' ' . ($a['unit_label'] ?: 'kali') . ')', $r['extra'])) : null,
        $r['quran']['n'] ? "Bacaan al-Quran: {$r['quran']['n']} sesi disahkan, {$r['quran']['ayat']} ayat" : null,
        $r['hadith']['n'] ? "Hadith: {$r['hadith']['n']} latihan disahkan" . ($r['hadith']['memorised'] ? '. Dihafal: ' . implode(', ', $r['hadith']['memorised']) : '') : null,
        $r['missions'] ? 'Misi dijayakan: ' . implode(', ', array_column($r['missions'], 'title')) : null,
        $r['badges'] ? 'Lencana: ' . implode(', ', array_map(fn ($b) => $b['name'] . ' (' . $b['level'] . ')', $r['badges'])) : null,
    ]);
@endphp
@if($wins)<h2>Pencapaian lain</h2><ul style="margin: 0; padding-left: 14pt">@foreach($wins as $w)<li>{!! $t($w) !!}</li>@endforeach</ul>@endif
@endif
</body></html>
