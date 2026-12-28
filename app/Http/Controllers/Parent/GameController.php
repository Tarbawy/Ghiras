<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\FamilyService;
use App\Services\Games;
use App\Support\Ctx;
use Closure;
use Illuminate\Http\Request;
use RuntimeException;

/** Had masa bermain setiap anak, rekod sesi dan cubaan percuma untuk ibu bapa. */
class GameController extends Controller
{
    public function index()
    {
        $fid = Ctx::familyId();
        return view('parent.shop.games', ['on' => Games::isOn($fid), 'limits' => Games::limits($fid), 'sessions' => Games::sessions($fid),
            'children' => array_filter(FamilyService::children($fid), fn ($c) => $c['is_active'])]);
    }

    public function save(Request $request)
    {
        $d = $request->validate(['limits' => 'nullable|array', 'limits.*' => 'required|integer|min:0|max:' . Games::DAILY_MAX], [], ['limits.*' => 'had sehari']);
        return $this->attempt(function () use ($request, $d) {
            $on = $request->boolean('on');
            Games::saveSettings(Ctx::familyId(), $on, $d['limits'] ?? []);
            return $on ? 'Had masa bermain disimpan.' : 'Tetapan disimpan. Permainan ditutup untuk semua anak.';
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
