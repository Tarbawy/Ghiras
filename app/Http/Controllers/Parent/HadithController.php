<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\FamilyService;
use App\Services\Hadiths;
use App\Services\Notices;
use App\Services\QuranTasks;
use App\Services\Recordings;
use App\Services\Settings;
use App\Support\Ctx;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Hadith Nabawi: semak dan luluskan hadith, beri kepada anak, kemudian semak setiap peringkat. */
class HadithController extends Controller
{
    private function children(): array
    {
        return array_values(array_filter(FamilyService::children(Ctx::familyId()), fn ($c) => $c['is_active']));
    }

    public function index()
    {
        $fid = Ctx::familyId();
        Hadiths::purge($fid);
        Hadiths::ensureStarter($fid);
        $lib = Hadiths::library($fid);
        return view('parent.hadith.index', ['board' => Hadiths::board($fid), 'children' => $this->children(), 'counts' => Hadiths::counts($fid),
            'drafts' => count($lib['draft']), 'approved' => count($lib['approved'])]);
    }

    // ================== Koleksi ==================

    public function library()
    {
        Hadiths::ensureStarter(Ctx::familyId());
        return view('parent.hadith.library', ['lib' => Hadiths::library(Ctx::familyId())]);
    }

    public function create()
    {
        return view('parent.hadith.edit', ['h' => null]);
    }

    private function hadith(int $id): array
    {
        return Hadiths::hadith(Ctx::familyId(), $id) ?? abort(404);
    }

    public function edit(int $hadith)
    {
        return view('parent.hadith.edit', ['h' => $this->hadith($hadith)]);
    }

    public function save(Request $request, ?int $hadith = null)
    {
        $approve = $request->input('action') === 'approve';
        $d = $request->validate([
            'title' => 'required|string|max:120', 'matn' => 'required|string|max:2000', 'narrator' => 'nullable|string|max:120',
            'source' => 'nullable|string|max:120', 'number' => 'nullable|string|max:40', 'grade' => 'nullable|string|max:60',
            'source_url' => 'nullable|url:https,http|max:255', 'translation' => 'nullable|string|max:3000', 'lesson' => 'nullable|string|max:3000',
            'checked' => $approve ? 'accepted' : 'nullable',
        ], ['checked.accepted' => 'Tandakan bahawa anda telah menyemak matan, rujukan, terjemahan dan pengajarannya.'],
            ['title' => 'tajuk', 'matn' => 'matan', 'narrator' => 'perawi', 'source' => 'sumber', 'number' => 'nombor', 'grade' => 'darjat', 'source_url' => 'pautan sumber', 'translation' => 'terjemahan', 'lesson' => 'pengajaran']);
        $icon = picked_emoji($request, 'icon');
        $d['icon'] = $icon && is_emoji($icon) ? $icon : '📜';
        $d['is_excerpt'] = $request->boolean('is_excerpt');
        if ($hadith) {
            $this->hadith($hadith);
        }
        return $this->attempt(function () use ($d, $hadith, $approve) {
            Hadiths::save(Ctx::familyId(), auth()->id(), $hadith, $d, $approve);
            return $approve ? "“{$d['title']}” diluluskan. Hadith ini kini boleh diberi kepada anak." : "“{$d['title']}” disimpan sebagai draf. Anak tidak dapat melihatnya.";
        }, 'parent.hadith.library');
    }

    public function archive(Request $request, int $hadith)
    {
        $this->hadith($hadith);
        Hadiths::archive(Ctx::familyId(), $hadith, $request->boolean('on'));
        return redirect()->route('parent.hadith.library')->with('success', $request->boolean('on') ? 'Hadith dimasukkan ke arkib.' : 'Hadith dikembalikan ke koleksi.');
    }

    // ================== Tugasan ==================

    public function assignForm(Request $request)
    {
        $lib = Hadiths::library(Ctx::familyId());
        return view('parent.hadith.assign', ['hadiths' => $lib['approved'], 'drafts' => count($lib['draft']), 'children' => $this->children(),
            'counts' => Hadiths::counts(Ctx::familyId()), 'pick' => $request->integer('hadith')]);
    }

    public function assign(Request $request)
    {
        $d = $request->validate([
            'hadith' => 'required|integer', 'start_on' => 'required|date_format:Y-m-d|after_or_equal:today', 'note' => 'nullable|string|max:255',
            'record_mode' => ['required', Rule::in(array_keys(QuranTasks::RECORD_MODES))],
            'points' => 'required|array:' . implode(',', array_keys(Hadiths::STAGES)), ...array_fill_keys(array_map(fn ($k) => "points.$k", array_keys(Hadiths::STAGES)), 'required|integer|min:0|max:500'),
            'children' => 'required|array|min:1', 'children.*' => 'integer',
        ], ['hadith.required' => 'Pilih satu hadith.', 'children.required' => 'Sila pilih sekurang-kurangnya seorang anak.', 'start_on.after_or_equal' => 'Pilih hari ini atau tarikh akan datang.'],
            ['start_on' => 'tarikh', 'note' => 'pesanan', 'points.*' => 'mata']);
        return $this->attempt(function () use ($d) {
            $n = Hadiths::assign(Ctx::familyId(), auth()->id(), (int) $d['hadith'], $d, $d['children']);
            if ($d['start_on'] <= today_str()) {
                Notices::children(Ctx::familyId(), $d['children'], 'hadith');
            }
            return "Hadith diberi kepada $n orang anak.";
        });
    }

    private function task(int $id): array
    {
        return Hadiths::find(Ctx::familyId(), $id) ?? abort(404);
    }

    public function show(int $task)
    {
        $t = $this->task($task);
        return view('parent.hadith.show', ['t' => $t, 'undo' => Hadiths::undoable($t), 'days' => Settings::int(Ctx::familyId(), 'quran_audio_days')]);
    }

    public function stop(Request $request, int $task)
    {
        $this->task($task);
        Hadiths::stop(Ctx::familyId(), $task, $request->boolean('on'));
        return redirect()->route('parent.hadith.show', $task)->with('success', $request->boolean('on') ? 'Latihan hadith ini dihentikan.' : 'Latihan hadith ini disambung semula.');
    }

    public function destroy(int $task)
    {
        return $this->attempt(function () use ($task) {
            Hadiths::delete(Ctx::familyId(), $task);
            return 'Tugasan hadith dipadam.';
        });
    }

    // ================== Peringkat ==================

    private function step(int $id): array
    {
        return Hadiths::step(Ctx::familyId(), $id) ?? abort(404);
    }

    public function review(Request $request, int $step)
    {
        $d = $request->validate(['action' => ['required', Rule::in(['approve', 'return'])], 'comment' => 'nullable|string|max:500'], [], ['comment' => 'ulasan']);
        return $this->attempt(function () use ($request, $d, $step) {
            $ok = $d['action'] === 'approve';
            $s = Hadiths::review(Ctx::familyId(), auth()->id(), $step, $ok, $d['comment'] ?? null, $request->boolean('keep'));
            Notices::children(Ctx::familyId(), [$s['child_id']], $ok ? 'approved' : 'again');
            return match (true) {
                !$ok => 'Ulasan dihantar. Anak boleh mencuba sekali lagi.',
                $s['stage'] === 'memorise' => "Alhamdulillah! “{$s['title']}” masuk ke koleksi hadith anak.",
                $s['stage'] === 'revise' => "Ulangan “{$s['title']}” disahkan. Alhamdulillah!",
                default => 'Peringkat ' . Hadiths::STAGES[$s['stage']][1] . ' disahkan. Peringkat seterusnya dibuka.',
            };
        });
    }

    public function reopen(int $step)
    {
        return $this->attempt(function () use ($step) {
            Hadiths::reopen(Ctx::familyId(), auth()->id(), $step);
            return 'Pengesahan dibatalkan dan matanya ditarik balik.';
        });
    }

    public function audio(int $step)
    {
        $s = $this->step($step);
        return Recordings::response($s['audio_path'], $s['audio_mime']);
    }

    public function keep(Request $request, int $step)
    {
        $s = $this->step($step);
        Hadiths::keep(Ctx::familyId(), $step, $request->boolean('keep'));
        return redirect()->route('parent.hadith.show', $s['task_id'])->with('success', $request->boolean('keep') ? 'Rakaman disimpan sebagai kenangan.' : 'Rakaman akan dipadam secara automatik.');
    }

    public function deleteAudio(int $step)
    {
        $s = $this->step($step);
        Hadiths::deleteAudio(Ctx::familyId(), $step);
        return redirect()->route('parent.hadith.show', $s['task_id'])->with('success', 'Rakaman dipadam.');
    }

    private function attempt(Closure $fn, string $route = 'parent.hadith')
    {
        try {
            return redirect()->route($route)->with('success', $fn());
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->withInput()->with('danger', $e->getMessage());
        }
    }
}
