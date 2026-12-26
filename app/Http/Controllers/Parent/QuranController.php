<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\FamilyService;
use App\Services\Notices;
use App\Services\QuranTasks;
use App\Services\QuranText;
use App\Services\Recordings;
use App\Services\Settings;
use App\Support\Audit;
use App\Support\Ctx;
use App\Support\Sql;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Tugasan bacaan al-Quran: pilih petikan, dengar rakaman anak, ulas dan sahkan. */
class QuranController extends Controller
{
    private function children(): array
    {
        return array_values(array_filter(FamilyService::children(Ctx::familyId()), fn ($c) => $c['is_active']));
    }

    public function index()
    {
        $fid = Ctx::familyId();
        QuranTasks::purge($fid);
        return view('parent.quran.index', ['board' => QuranTasks::board($fid), 'children' => $this->children(),
            'next' => QuranTasks::continueFrom($fid), 'days' => Settings::int($fid, 'quran_audio_days')]);
    }

    public function create(Request $request)
    {
        return view('parent.quran.form', ['children' => $this->children(), 'pick' => $request->integer('anak'),
            'surah' => $request->integer('surah') ?: 1, 'from' => $request->integer('dari') ?: 1]);
    }

    /** Pratonton petikan, panjangnya, dan bilangan sesi bagi setiap anak yang dipilih. */
    public function preview(Request $request)
    {
        $d = $request->validate(['surah' => 'required|integer', 'from_ayah' => 'required|integer', 'to_ayah' => 'required|integer',
            'children' => 'nullable|array', 'children.*' => 'integer']);
        [$s, $a, $b] = [(int) $d['surah'], (int) $d['from_ayah'], (int) $d['to_ayah']];
        try {
            $passage = QuranText::passage($s, $a, $b);
        } catch (RuntimeException $e) {
            return response()->view('parent.quran._preview', ['error' => $e->getMessage()]);
        }
        $size = QuranText::size($s, $a, $b);
        $plans = [];
        foreach ($this->children() as $c) {
            if (in_array((int) $c['id'], array_map('intval', $d['children'] ?? []), true)) {
                $plans[] = ['child' => $c, 'over' => $size > (int) $c['quran_limit'], 'sessions' => QuranTasks::sessions($c, $s, $a, $b, true)];
            }
        }
        return view('parent.quran._preview', ['error' => null, 'passage' => $passage, 'translation' => QuranText::translation($s, $a, $b), 'size' => $size, 'plans' => $plans]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'surah' => 'required|integer|between:1,114', 'from_ayah' => 'required|integer|min:1', 'to_ayah' => 'required|integer|min:1',
            'read_on' => 'required|date_format:Y-m-d|after_or_equal:today', 'note' => 'nullable|string|max:255',
            'record_mode' => ['required', Rule::in(array_keys(QuranTasks::RECORD_MODES))],
            'points' => 'required|integer|min:0|max:500',
            'children' => 'required|array|min:1', 'children.*' => 'integer',
        ], ['children.required' => 'Sila pilih sekurang-kurangnya seorang anak.', 'read_on.after_or_equal' => 'Pilih hari ini atau tarikh akan datang.'],
            ['from_ayah' => 'ayat mula', 'to_ayah' => 'ayat akhir', 'read_on' => 'tarikh', 'note' => 'pesanan', 'points' => 'mata']);
        // Lalai: dibahagikan apabila melebihi had anak
        $d['split'] = $request->boolean('split', true);
        return $this->attempt(function () use ($d) {
            $n = QuranTasks::assign(Ctx::familyId(), auth()->id(), $d, $d['children']);
            if ($d['read_on'] <= today_str()) {
                Notices::children(Ctx::familyId(), $d['children'], 'quran');
            }
            return $n === 1 ? 'Tugasan bacaan diberi.' : "$n sesi bacaan diberi.";
        });
    }

    public function show(int $task)
    {
        $t = $this->task($task);
        $args = [(int) $t['surah'], (int) $t['from_ayah'], (int) $t['to_ayah']];
        return view('parent.quran.show', ['t' => $t, 'passage' => QuranText::passage(...$args), 'translation' => QuranText::translation(...$args),
            'days' => Settings::int(Ctx::familyId(), 'quran_audio_days')]);
    }

    private function task(int $id): array
    {
        return QuranTasks::find(Ctx::familyId(), $id) ?? abort(404);
    }

    public function audio(int $task)
    {
        $t = $this->task($task);
        return Recordings::response($t['audio_path'], $t['audio_mime']);
    }

    public function review(Request $request, int $task)
    {
        $d = $request->validate(['action' => ['required', Rule::in(['approve', 'return'])], 'comment' => 'nullable|string|max:500'], [], ['comment' => 'ulasan']);
        return $this->attempt(function () use ($request, $d, $task) {
            $ok = $d['action'] === 'approve';
            $t = QuranTasks::review(Ctx::familyId(), auth()->id(), $task, $ok, $d['comment'] ?? null, $request->boolean('keep'));
            Notices::children(Ctx::familyId(), [$t['child_id']], $ok ? 'approved' : 'again');
            return $ok ? "Bacaan {$t['ref']} disahkan. Alhamdulillah!" : 'Ulasan dihantar. Anak boleh membaca sekali lagi.';
        });
    }

    public function reopen(int $task)
    {
        return $this->attempt(function () use ($task) {
            QuranTasks::reopen(Ctx::familyId(), auth()->id(), $task);
            return 'Pengesahan dibatalkan dan matanya ditarik balik.';
        });
    }

    public function destroy(int $task)
    {
        return $this->attempt(function () use ($task) {
            QuranTasks::delete(Ctx::familyId(), $task);
            return 'Tugasan bacaan dipadam.';
        });
    }

    public function keep(Request $request, int $task)
    {
        $this->task($task);
        QuranTasks::keep(Ctx::familyId(), $task, $request->boolean('keep'));
        return redirect()->route('parent.quran.show', $task)->with('success', $request->boolean('keep') ? 'Rakaman disimpan sebagai kenangan.' : 'Rakaman akan dipadam secara automatik.');
    }

    public function deleteAudio(int $task)
    {
        $this->task($task);
        QuranTasks::deleteAudio(Ctx::familyId(), $task);
        return redirect()->route('parent.quran.show', $task)->with('success', 'Rakaman dipadam.');
    }

    /** Had satu sesi bagi setiap anak dan tempoh simpanan rakaman. */
    public function settings(Request $request)
    {
        $d = $request->validate(['limit' => 'nullable|array', 'limit.*' => ['integer', Rule::in(array_keys(QuranText::LIMITS))],
            'audio_days' => ['required', 'integer', Rule::in(array_keys(QuranTasks::AUDIO_DAYS))]]);
        $fid = Ctx::familyId();
        foreach ($d['limit'] ?? [] as $cid => $limit) {
            Sql::update('child_profiles', ['quran_limit' => (int) $limit], 'user_id = :id AND family_id = :fid', ['id' => (int) $cid, 'fid' => $fid]);
        }
        Settings::set($fid, 'quran_audio_days', (string) $d['audio_days']);
        Audit::log('settings.quran');
        return redirect()->route('parent.quran')->with('success', 'Tetapan bacaan disimpan.');
    }

    private function attempt(Closure $fn)
    {
        try {
            return redirect()->route('parent.quran')->with('success', $fn());
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->withInput()->with('danger', $e->getMessage());
        }
    }
}
