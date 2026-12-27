<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\Games;
use App\Support\Ctx;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Tetapan permainan dalam kedai ganjaran, rekod sesi dan cubaan percuma untuk ibu bapa. */
class GameController extends Controller
{
    public function index()
    {
        $fid = Ctx::familyId();
        return view('parent.shop.games', ['s' => Games::settings($fid), 'rules' => Games::rules($fid), 'sessions' => Games::sessions($fid)]);
    }

    public function save(Request $request)
    {
        $d = $request->validate([
            'minutes' => ['required', Rule::in(Games::MINUTES)],
            'from' => 'required|date_format:H:i', 'until' => 'required|date_format:H:i',
            'rules' => 'nullable|array', 'rules.*.price' => 'required|integer|min:1|max:100000',
            'rules.*.per_day' => 'required|integer|min:1|max:' . Games::MAX_PER_DAY,
            'rules.*.games' => 'nullable|array', 'rules.*.games.*' => Rule::in(array_keys(Games::LIST)),
        ], [], ['minutes' => 'tempoh', 'from' => 'waktu mula', 'until' => 'waktu tamat', 'rules.*.price' => 'harga GP', 'rules.*.per_day' => 'had sehari', 'rules.*.games.*' => 'permainan']);
        return $this->attempt(function () use ($request, $d) {
            $on = $request->boolean('on');
            Games::saveSettings(Ctx::familyId(), ['on' => $on] + $d, $d['rules'] ?? []);
            return $on ? 'Tetapan permainan disimpan.' : 'Tetapan disimpan. Permainan ditutup untuk semua anak.';
        });
    }

    public function refund(int $session)
    {
        return $this->attempt(fn () => num(Games::refund(Ctx::familyId(), auth()->id(), $session)['price']) . ' GP dikembalikan kepada anak.');
    }

    /** Ibu bapa mencuba permainan tanpa GP dan tanpa had masa. */
    public function tryOut(string $game)
    {
        abort_unless(isset(Games::LIST[$game]), 404);
        return view('child.game', ['code' => $game, 'game' => Games::LIST[$game], 'left' => null, 'back' => route('parent.games'), 'player' => 'cuba']);
    }

    private function attempt(Closure $fn)
    {
        try {
            return redirect()->route('parent.games')->with('success', $fn());
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->withInput()->with('danger', $e->getMessage());
        }
    }
}
