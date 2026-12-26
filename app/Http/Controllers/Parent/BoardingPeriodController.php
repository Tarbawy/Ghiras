<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\Boarding;
use App\Services\FamilyService;
use App\Services\Hadiths;
use App\Services\QuranTasks;
use App\Services\QuranText;
use App\Support\Ctx;
use App\Support\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

/** Mod Asrama untuk ibu bapa: tempoh, borang bercetak dan helaian hafazan. */
class BoardingPeriodController extends Controller
{
    private function period(int $id): array
    {
        $p = Boarding::find(Ctx::familyId(), $id);
        abort_unless($p, 404);
        return [$p, FamilyService::child(Ctx::familyId(), (int) $p['child_id'])];
    }

    public function index()
    {
        $fid = Ctx::familyId();
        $kids = array_filter(FamilyService::children($fid), fn ($c) => $c['is_active']);
        return view('parent.boarding.index', ['kids' => array_map(fn ($c) => $c + ['periods' => Boarding::forChild($fid, (int) $c['id']), 'notice' => Boarding::notice($fid, (int) $c['id'])], $kids)]);
    }

    public function create(Request $request)
    {
        $fid = Ctx::familyId();
        $kids = array_values(array_filter(FamilyService::children($fid), fn ($c) => $c['is_active']));
        $c = FamilyService::child($fid, $request->integer('anak'));
        if (!$c) {
            // Hanya seorang anak: terus ke borangnya
            return count($kids) === 1 ? redirect()->route('parent.boarding.create', ['anak' => $kids[0]['id']]) : redirect()->route('parent.boarding');
        }
        $last = Boarding::forChild($fid, (int) $c['id'])[0] ?? null;
        return view('parent.boarding.form', ['c' => $c, 'p' => null, 'last' => $last, 'choices' => Boarding::choices((int) $c['id'])]);
    }

    public function store(Request $request)
    {
        return $this->saved($request, (int) $request->input('child'), null);
    }

    public function edit(int $period)
    {
        [$p, $c] = $this->period($period);
        return view('parent.boarding.form', ['c' => $c, 'p' => $p, 'last' => null, 'choices' => Boarding::choices((int) $c['id'])]);
    }

    public function update(Request $request, int $period)
    {
        [$p] = $this->period($period);
        return $this->saved($request, (int) $p['child_id'], $period);
    }

    private function saved(Request $request, int $child, ?int $id)
    {
        $d = $request->validate(['starts_on' => 'required|date_format:Y-m-d', 'ends_on' => 'required|date_format:Y-m-d',
            'on' => 'nullable|array', 'on.*' => 'integer', 'mode' => 'nullable|array', 'mode.*' => 'integer'], [], ['starts_on' => 'tarikh masuk', 'ends_on' => 'tarikh pulang']);
        $acts = [];
        foreach ($d['on'] ?? [] as $a) {
            $acts[(int) $a] = (int) ($d['mode'][$a] ?? 0);
        }
        try {
            $new = Boarding::savePeriod(Ctx::familyId(), auth()->id(), $child, $d + ['show_name' => $request->boolean('show_name'), 'with_lines' => $request->boolean('with_lines')], $acts, $id);
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->withInput()->with('danger', $e->getMessage());
        }
        return redirect()->route('parent.boarding.show', $new)->with('success', $id ? 'Tempoh asrama dikemas kini.' : 'Tempoh asrama disimpan. Cetak borangnya sebelum anak pulang ke asrama.');
    }

    public function destroy(int $period)
    {
        $this->period($period);
        try {
            Boarding::deletePeriod(Ctx::familyId(), $period);
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->with('danger', $e->getMessage());
        }
        return redirect()->route('parent.boarding')->with('success', 'Tempoh asrama dipadam.');
    }

    public function show(int $period)
    {
        [$p, $c] = $this->period($period);
        return view('parent.boarding.show', ['p' => $p, 'c' => $c, 'sheets' => Boarding::sheets($p)] + $this->recite($c, $p['ends_on']));
    }

    /** Bacaan dan hadith yang belum selesai sehingga tarikh pulang, untuk dicetak atau diperdengarkan. */
    private function recite(array $c, string $until): array
    {
        $fid = Ctx::familyId();
        $q = QuranTasks::forChild($fid, (int) $c['id']);
        $h = Hadiths::forChild($fid, (int) $c['id']);
        return ['quran' => array_filter([...$q['today'], ...$q['later']], fn ($t) => $t['read_on'] <= $until),
            'hadiths' => array_filter([...$h['now'], ...$h['later']], fn ($t) => $t['current']['due_on'] <= $until)];
    }

    public function pdf(Request $request, int $period)
    {
        [$p, $c] = $this->period($period);
        $week = $request->query('minggu');
        $sheets = array_values(array_filter(Boarding::sheets($p), fn ($s) => $week ? $s['week_on'] === $week : !$s['done'] && end($s['days']) >= today_str()));
        abort_unless($sheets, 404);
        $bin = Pdf::render('pdf.omr', ['sheets' => $sheets]);
        Boarding::markPrinted(array_column($sheets, 'id'));
        // Nama anak tidak dimasukkan ke dalam fail melainkan ibu bapa memilih untuk mencetaknya
        $name = 'Borang-asrama-' . ($p['show_name'] ? (Str::slug($c['name']) ?: 'anak') . '-' : '') . $sheets[0]['week_on'] . '.pdf';
        return response($bin, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"$name\"", 'Content-Length' => strlen($bin)]);
    }

    public function texts(int $period)
    {
        [$p, $c] = $this->period($period);
        $r = $this->recite($c, $p['ends_on']);
        $r['quran'] = array_map(fn ($t) => $t + ['passage' => QuranText::passage((int) $t['surah'], (int) $t['from_ayah'], (int) $t['to_ayah']),
            'translation' => QuranText::translation((int) $t['surah'], (int) $t['from_ayah'], (int) $t['to_ayah'])], $r['quran']);
        return view('parent.boarding.texts', ['p' => $p, 'c' => $c] + $r);
    }
}
