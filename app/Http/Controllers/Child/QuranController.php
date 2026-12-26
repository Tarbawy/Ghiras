<?php

namespace App\Http\Controllers\Child;

use App\Http\Controllers\Controller;
use App\Services\Notices;
use App\Services\QuranTasks;
use App\Services\QuranText;
use App\Services\Recordings;
use App\Support\Ctx;
use Illuminate\Http\Request;
use RuntimeException;

/** Bacaan al-Quran anak: baca petikan, rakam suara dan hantar. Anak hanya melihat dan mendengar bacaannya sendiri. */
class QuranController extends Controller
{
    public function index()
    {
        return view('child.quran.index', ['board' => QuranTasks::forChild(Ctx::familyId(), Ctx::actorId())]);
    }

    private function task(int $id): array
    {
        return QuranTasks::find(Ctx::familyId(), $id, Ctx::actorId()) ?? abort(404);
    }

    public function show(int $task)
    {
        $t = $this->task($task);
        $args = [(int) $t['surah'], (int) $t['from_ayah'], (int) $t['to_ayah']];
        return view('child.quran.show', ['t' => $t, 'passage' => QuranText::passage(...$args), 'translation' => QuranText::translation(...$args),
            'later' => $t['status'] === 'assigned' && $t['read_on'] > today_str()]);
    }

    public function audio(int $task)
    {
        $t = $this->task($task);
        return Recordings::response($t['audio_path'], $t['audio_mime']);
    }

    public function submit(Request $request, int $task)
    {
        $this->task($task);
        $d = $request->validate(['audio' => 'nullable|file|max:' . Recordings::MAX_KB, 'secs' => 'nullable|integer|min:0|max:86400'],
            ['audio.max' => 'Rakaman terlalu besar. Cuba rakam dengan lebih pendek.', 'audio.*' => 'Rakaman gagal dihantar. Cuba lagi.']);
        try {
            QuranTasks::submit(Ctx::familyId(), Ctx::actorId(), $task, $request->file('audio'), isset($d['secs']) ? (int) $d['secs'] : null);
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return $request->expectsJson() ? response()->json(['ok' => false, 'error' => $e->getMessage()], 422) : back()->with('danger', $e->getMessage());
        }
        Notices::parents(Ctx::familyId(), Ctx::actorId(), 'quran');
        session()->flash('success', 'MasyaAllah, bacaan kamu sudah dihantar! Ayah atau ibu akan mendengarnya. 📖');
        return $request->expectsJson() ? response()->json(['ok' => true]) : redirect()->route('child.quran');
    }
}
