<?php

namespace App\Http\Controllers\Child;

use App\Http\Controllers\Controller;
use App\Services\Games;
use App\Support\Ctx;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Permainan: anak menebus masa bermain dan bermain sehingga masanya tamat. */
class GameController extends Controller
{
    public function index()
    {
        $g = Games::forChild(Ctx::familyId(), Ctx::actorId());
        return $g && $g['left'] > 0 ? view('child.games', ['g' => $g]) : redirect()->route('child.shop');
    }

    public function buy(Request $request)
    {
        $d = $request->validate(['item' => 'required|integer']);
        try {
            $game = Games::buy(Ctx::familyId(), Ctx::actorId(), (int) $d['item']);
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return redirect()->route('child.shop')->with('danger', $e->getMessage());
        }
        return redirect()->route('child.games.play', $game);
    }

    /** Halaman permainan. Masa hanya mula berjalan apabila anak menekan Mula. */
    public function play(string $game)
    {
        $g = Games::forChild(Ctx::familyId(), Ctx::actorId());
        if (!$g || $g['state'] !== 'play' || $g['left'] <= 0 || !in_array($game, $g['games'], true) || Ctx::viewing()) {
            return redirect()->route('child.games');
        }
        return view('child.game', ['code' => $game, 'game' => Games::LIST[$game], 'left' => $g['left'], 'back' => route('child.games'), 'player' => Ctx::actorId()]);
    }

    public function clock(Request $request)
    {
        $d = $request->validate(['action' => ['required', Rule::in(['start', 'beat', 'pause'])]]);
        return response()->json(Games::clock(Ctx::familyId(), Ctx::actorId(), $d['action']));
    }
}
