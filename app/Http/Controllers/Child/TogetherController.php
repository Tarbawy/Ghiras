<?php

namespace App\Http\Controllers\Child;

use App\Http\Controllers\Concerns\PlaysTogether;
use App\Http\Controllers\Controller;
use App\Services\Notices;
use App\Services\PlayGifts;
use App\Services\Together;
use App\Support\Ctx;
use Illuminate\Http\Request;

/** Permainan bersama pada skrin anak: dengan adik-beradik, ayah atau ibu. */
class TogetherController extends Controller
{
    use PlaysTogether;

    protected function base(): string
    {
        return 'child.together';
    }

    public function index()
    {
        [$fid, $cid] = [Ctx::familyId(), Ctx::actorId()];
        if (!Together::available($fid, $cid)) {
            return redirect()->route('child.home');
        }
        return view('child.together.index', $this->lobby($fid, $cid) + ['topics' => $this->topics($fid, $cid), 'prizes' => Together::prizes($fid, $cid),
            'tie' => Together::tie($fid), 'room' => Together::room($fid, $cid) ?? 0, 'games' => Together::openGames($fid), 'gift' => PlayGifts::left($cid)]);
    }

    public function create(Request $request)
    {
        // Topik adik-beradik turut diterima: "Main sekali lagi" boleh ditekan oleh anak yang topik itu tidak disenaraikan untuk umurnya
        [$fid, $cid] = [Ctx::familyId(), Ctx::actorId()];
        [$game, $topic] = $this->picked($request, $this->topics($fid, $cid) + $this->familyTopics($fid, $cid));
        return $this->enter(function () use ($fid, $cid, $game, $topic) {
            $room = Together::create($fid, $cid, $game, $topic);
            $free = $this->free($fid, $cid, $game, $topic);
            Notices::children($fid, $free, 'together');
            if (!$free) {
                Notices::parents($fid, $cid, 'together'); // tiada adik-beradik yang boleh bermain sekarang
            }
            return $room;
        });
    }

    /** Anak memanggil ayah atau ibu ke bilik yang sedang menunggu. */
    public function call(int $room)
    {
        [$fid, $cid] = [Ctx::familyId(), Ctx::actorId()];
        abort_unless((Together::current($fid, $cid)['id'] ?? null) == $room, 404);
        Notices::parents($fid, $cid, 'together');
        return response()->json(['sent' => Notices::reachesParents($fid)]);
    }
}
