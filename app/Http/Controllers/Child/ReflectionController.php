<?php

namespace App\Http\Controllers\Child;

use App\Http\Controllers\Controller;
use App\Services\FamilyService;
use App\Services\Feelings;
use App\Services\Messages;
use App\Services\Muhasabah;
use App\Services\Notices;
use App\Services\Progress;
use App\Services\Reports;
use App\Services\Settings;
use App\Support\Ctx;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Muhasabah, prestasi diri dan pesanan ibu bapa pada paparan anak. */
class ReflectionController extends Controller
{
    private function profile(): array
    {
        $c = FamilyService::child(Ctx::familyId(), Ctx::actorId());
        abort_unless($c, 403);
        return $c;
    }

    /** Hari ini atau semalam (jika keluarga membenarkan rekod lewat), supaya muhasabah selepas tengah malam tidak hilang. */
    private function date(?string $date): string
    {
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        return $date === $yesterday && Settings::int(Ctx::familyId(), 'backfill_days') > 0 ? $yesterday : today_str();
    }

    public function index(Request $request)
    {
        $c = $this->profile();
        $cid = (int) $c['id'];
        $date = $this->date($request->query('tarikh'));
        // Mod lihat sahaja: catatan yang disimpan untuk diri sendiri tidak ditunjukkan kepada ibu bapa
        $safe = fn (?array $r) => Ctx::viewing() ? Muhasabah::masked($r) : $r;
        $recent = array_map($safe, Muhasabah::recent($cid));
        $last = $safe(Muhasabah::lastResolve($cid, $date));
        $day = Progress::day($cid, $date);
        return view('child.reflections', ['c' => $c, 'date' => $date, 'cur' => $safe(Muhasabah::on($cid, $date)), 'last' => isset($last['masked']) ? null : $last,
            'past' => array_filter($recent, fn ($r) => $r['reflect_date'] !== $date), 'lastShared' => $recent ? (bool) reset($recent)['is_shared'] : null,
            'day' => $day, 'feeling' => Feelings::on($cid, $date), 'canYesterday' => Settings::int(Ctx::familyId(), 'backfill_days') > 0]);
    }

    public function store(Request $request)
    {
        $c = $this->profile();
        $d = $request->validate([
            'date' => 'required|date_format:Y-m-d', 'grateful' => 'nullable|string|max:500', 'improve' => 'nullable|string|max:500', 'resolve' => 'nullable|string|max:500',
            'kept' => ['nullable', Rule::in(array_keys(Muhasabah::KEPT))], 'share' => 'required|in:0,1', 'mood' => ['nullable', Rule::in(array_keys(Feelings::MOODS))],
        ], ['share.required' => 'Pilih sama ada catatan ini untuk diri sendiri atau dikongsi.'],
            array_map(fn ($q) => 'jawapan', Muhasabah::QUESTIONS));
        $date = $this->date($d['date']);
        if ($date !== $d['date']) {
            return redirect()->route('child.reflections')->withInput()->with('danger', 'Tarikh itu sudah berlalu. Simpan muhasabah kamu untuk hari ini.');
        }
        $told = (bool) (Muhasabah::on((int) $c['id'], $date)['is_shared'] ?? false);
        try {
            Muhasabah::save(Ctx::familyId(), (int) $c['id'], $date, $d, $d['share'] === '1');
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->withInput()->with('danger', $e->getMessage());
        }
        if ($d['share'] === '1' && !$told) {
            Notices::parents(Ctx::familyId(), (int) $c['id'], 'reflection');
        }
        // Perasaan hari ini dicatat di tempat yang sama dengan "Perasaan saya"; catatan sedia ada tidak ditimpa
        if (!empty($d['mood']) && $date === today_str() && !Feelings::on((int) $c['id'], $date)) {
            Feelings::save(Ctx::familyId(), (int) $c['id'], $d['mood'], null, false);
        }
        return redirect()->route('child.reflections', $date === today_str() ? [] : ['tarikh' => $date])
            ->with('success', 'Alhamdulillah, muhasabah kamu disimpan. ' . (now()->hour >= 20 ? 'Selamat malam! 🌙' : '🌱'));
    }

    public function progress(Request $request)
    {
        $c = $this->profile();
        $type = $request->query('jenis') === 'minggu' ? 'minggu' : 'bulan';
        $date = valid_date($request->query('tarikh')) && $request->query('tarikh') <= today_str() ? $request->query('tarikh') : today_str();
        return view('child.progress', ['c' => $c, 'r' => Reports::build(Ctx::familyId(), $c, $type, $date)]);
    }

    public function messages()
    {
        $c = $this->profile();
        return view('child.messages', ['c' => $c, 'items' => Messages::forChild(Ctx::familyId(), (int) $c['id'])]);
    }

    public function react(Request $request, int $message)
    {
        $c = $this->profile();
        $d = $request->validate(['reaction' => ['required', Rule::in(array_keys(Messages::REACTIONS))]]);
        abort_unless(Messages::react(Ctx::familyId(), (int) $c['id'], $message, $d['reaction']), 404);
        return redirect()->route('child.messages')->with('success', 'Balasan kamu dihantar. 💌');
    }
}
