<?php

namespace App\Http\Controllers\Child;

use App\Http\Controllers\Controller;
use App\Services\Hadiths;
use App\Services\Notices;
use App\Services\Recordings;
use App\Support\Ctx;
use Illuminate\Http\Request;
use RuntimeException;

/** Hadith anak: baca, faham, hafal dan ulang. Anak hanya melihat hadith yang diluluskan dan rakamannya sendiri. */
class HadithController extends Controller
{
    public function index()
    {
        return view('child.hadith.index', ['board' => Hadiths::forChild(Ctx::familyId(), Ctx::actorId())]);
    }

    public function show(int $task)
    {
        return view('child.hadith.show', ['t' => Hadiths::find(Ctx::familyId(), $task, Ctx::actorId()) ?? abort(404)]);
    }

    private function step(int $id): array
    {
        return Hadiths::step(Ctx::familyId(), $id, Ctx::actorId()) ?? abort(404);
    }

    public function audio(int $step)
    {
        $s = $this->step($step);
        return Recordings::response($s['audio_path'], $s['audio_mime']);
    }

    public function submit(Request $request, int $step)
    {
        $this->step($step);
        $d = $request->validate(['audio' => 'nullable|file|max:' . Recordings::MAX_KB, 'secs' => 'nullable|integer|min:0|max:86400', 'answer' => 'nullable|string|max:500'],
            ['audio.max' => 'Rakaman terlalu besar. Cuba rakam dengan lebih pendek.', 'audio.*' => 'Rakaman gagal dihantar. Cuba lagi.', 'answer.max' => 'Jawapan kamu terlalu panjang. Pendekkan sedikit.']);
        try {
            Hadiths::submit(Ctx::familyId(), Ctx::actorId(), $step, $request->file('audio'), isset($d['secs']) ? (int) $d['secs'] : null, $d['answer'] ?? null);
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return $request->expectsJson() ? response()->json(['ok' => false, 'error' => $e->getMessage()], 422) : back()->withInput()->with('danger', $e->getMessage());
        }
        Notices::parents(Ctx::familyId(), Ctx::actorId(), 'hadith');
        session()->flash('success', 'MasyaAllah, sudah dihantar! Ayah atau ibu akan menyemaknya. 🌟');
        return $request->expectsJson() ? response()->json(['ok' => true]) : redirect()->route('child.hadith');
    }
}
