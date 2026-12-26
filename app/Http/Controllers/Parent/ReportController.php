<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\FamilyService;
use App\Services\Muhasabah;
use App\Services\Reports;
use App\Support\Audit;
use App\Support\Ctx;
use App\Support\Pdf;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** Laporan perkembangan setiap anak, dan eksport PDF atau Excel. */
class ReportController extends Controller
{
    /** @return array{0:array,1:array} anak dan laporannya mengikut ?jenis dan ?tarikh */
    private function report(Request $request, int $child): array
    {
        $c = FamilyService::child(Ctx::familyId(), $child);
        abort_unless($c, 404);
        $type = isset(Reports::TYPES[$request->query('jenis')]) ? $request->query('jenis') : 'bulan';
        $date = valid_date($request->query('tarikh')) && $request->query('tarikh') <= today_str() ? $request->query('tarikh') : today_str();
        return [$c, Reports::build(Ctx::familyId(), $c, $type, $date)];
    }

    public function index()
    {
        $fid = Ctx::familyId();
        $kids = array_filter(FamilyService::children($fid), fn ($c) => $c['is_active']);
        return view('parent.reports.index', ['items' => array_map(fn ($c) => [$c, Reports::build($fid, $c, 'bulan', today_str())], $kids)]);
    }

    public function show(Request $request, int $child)
    {
        [$c, $r] = $this->report($request, $child);
        return view('parent.reports.show', ['child' => $c, 'r' => $r, 'nights' => Muhasabah::count($child, $r['from'], $r['to'])]);
    }

    private function file(string $bin, string $mime, array $c, array $r, string $ext): Response
    {
        Audit::log('report.export', 'user', (int) $c['id'], ['type' => $ext, 'from' => $r['from'], 'to' => $r['to']]);
        $name = 'Ghiras-' . (Str::slug($c['name']) ?: 'anak') . '-' . match ($r['type']) {
            'tahun' => substr($r['from'], 0, 4),
            'bulan' => substr($r['from'], 0, 7),
            default => $r['from'],
        } . ".$ext";
        return response($bin, 200, ['Content-Type' => $mime, 'Content-Disposition' => "attachment; filename=\"$name\"", 'Content-Length' => strlen($bin)]);
    }

    public function pdf(Request $request, int $child)
    {
        [$c, $r] = $this->report($request, $child);
        return $this->file(Pdf::render('pdf.report', ['child' => $c, 'r' => $r, 'family' => Ctx::family()->name]), 'application/pdf', $c, $r, 'pdf');
    }

    public function excel(Request $request, int $child)
    {
        [$c, $r] = $this->report($request, $child);
        $prev = Reports::TYPES[$r['type']][1];
        $x = new Xlsx();
        $x->sheet('Ringkasan', ['Perkara', 'Nilai'], [
            ['Nama', $c['name']], ['Tempoh', $r['label']], ['Purata pencapaian', Xlsx::pct($r['pct'])], ["$prev ({$r['prev_label']})", Xlsx::pct($r['prev'])],
            ["Hari mencapai {$r['threshold']}% atau lebih", $r['hit']], ['Hari berturut-turut terbaik', $r['best']], ['GP diperoleh', $r['gp']],
            ['Sesi bacaan al-Quran disahkan', $r['quran']['n']], ['Ayat dibaca', $r['quran']['ayat']], ['Latihan hadith disahkan', $r['hadith']['n']],
            ['Hadith dihafal', implode(', ', $r['hadith']['memorised'])], ['Misi dijayakan', implode(', ', array_column($r['missions'], 'title'))],
            ['Lencana', implode(', ', array_map(fn ($b) => trim($b['name'] . ' ' . $b['level']), $r['badges']))],
        ], [38, 46]);
        $x->sheet('Domain', ['Domain', $prev, 'Tempoh ini', 'Perubahan (mata peratus)'],
            array_values(array_map(fn ($d) => [$d['name'], Xlsx::pct($d['prev']), Xlsx::pct($d['pct']), $d['delta']], $r['domains'])), [38, 14, 14, 26]);
        $x->sheet('Harian', ['Tarikh', 'Hari', 'Pencapaian'],
            array_map(fn ($d, $p) => [Xlsx::date($d), explode(',', tarikh($d))[0], Xlsx::pct($p)], array_keys($r['days']), $r['days']), [14, 12, 14]);
        $x->sheet('Amalan', ['Amalan', 'Domain', 'Pencapaian', 'Jumlah'], array_merge(
            array_values(array_map(fn ($a) => [$a['name'], $a['domain'], Xlsx::pct($a['pct']), null], $r['acts'])),
            array_map(fn ($a) => [$a['name'], 'Amalan tambahan', null, (int) $a['qty']], $r['extra'])), [38, 32, 14, 12]);
        $x->sheet('Rekod', ['Tarikh', 'Domain', 'Amalan', 'Kuantiti', 'Unit', 'Status'],
            array_map(fn ($l) => [Xlsx::date($l['log_date']), $l['domain'], $l['activity'], (int) $l['quantity'], $l['unit_label'], status_meta($l['status'])[0]],
                Reports::records($child, $r['from'], $r['to'])), [14, 32, 38, 10, 14, 24]);
        return $this->file($x->output(), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $c, $r, 'xlsx');
    }
}
