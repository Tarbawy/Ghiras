<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Concerns\PlaysTogether;
use App\Http\Controllers\Controller;
use App\Services\FamilyService;
use App\Services\Notices;
use App\Services\PlayGifts;
use App\Services\QuizBank;
use App\Services\Together;
use App\Support\Ctx;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Ibu bapa dalam Main bersama: bermain dengan anak, mencuba permainan dengan robot, membuka permainan dan menganugerahkan masa bermain. */
class PlayController extends Controller
{
    use PlaysTogether;

    protected function base(): string
    {
        return 'parent.play';
    }

    private function children(): array
    {
        return array_values(array_filter(FamilyService::children(Ctx::familyId()), fn ($c) => $c['is_active']));
    }

    public function index()
    {
        [$fid, $pid] = [Ctx::familyId(), Ctx::actorId()];
        // Umur setiap anak, untuk mencuba soalan yang akan diterimanya
        $ages = [];
        foreach ($this->children() as $c) {
            if (($age = age($c['birth_date'])) !== null) {
                $ages[$age][] = $c['name'];
            }
        }
        ksort($ages);
        return view('parent.play.index', $this->lobby($fid, $pid) + ['topics' => $this->familyTopics($fid, $pid) ?: ['campur' => QuizBank::TOPICS['campur']], 'games' => Together::GAMES,
            'openGames' => Together::openGames($fid), 'ages' => $ages, 'room' => PHP_INT_MAX, 'prizes' => ['cap' => 0]]);
    }

    public function create(Request $request)
    {
        [$fid, $pid] = [Ctx::familyId(), Ctx::actorId()];
        [$game, $topic] = $this->picked($request, QuizBank::TOPICS);
        return $this->enter(function () use ($fid, $pid, $game, $topic) {
            $room = Together::create($fid, $pid, $game, $topic);
            Notices::children($fid, $this->free($fid, $pid, $game, $topic), 'together_parent');
            return $room;
        });
    }

    /** Cuba dengan robot. */
    public function trial(Request $request)
    {
        [$fid, $pid] = [Ctx::familyId(), Ctx::actorId()];
        [$game, $topic] = $this->picked($request, QuizBank::TOPICS);
        $age = $request->validate(['age' => 'nullable|integer|between:0,99'])['age'] ?? null;
        return $this->enter(fn () => Together::trial($fid, $pid, $game, $topic, $age === null ? null : (int) $age));
    }

    /** Permainan yang boleh dimainkan oleh anak. */
    public function games(Request $request)
    {
        $d = $request->validate(['open' => 'nullable|array', 'open.*' => Rule::in(array_keys(Together::GAMES))]);
        Together::saveGames(Ctx::familyId(), $d['open'] ?? []);
        return redirect()->route('parent.play')->with('success', empty($d['open']) ? 'Semua permainan bersama ditutup untuk anak.' : 'Senarai permainan untuk anak disimpan.');
    }

    // ================== Masa anugerah ==================

    public function gifts()
    {
        $children = $this->children();
        $left = [];
        foreach ($children as $c) {
            $left[$c['id']] = PlayGifts::left((int) $c['id']);
        }
        return view('parent.play.gifts', ['children' => $children, 'left' => $left, 'history' => PlayGifts::history(Ctx::familyId())]);
    }

    public function give(Request $request)
    {
        $d = $request->validate(['children' => 'required|array', 'children.*' => 'integer', 'minutes' => 'required|integer|min:' . PlayGifts::MIN . '|max:' . PlayGifts::MAX, 'reason' => 'required|string|max:120'],
            ['children.required' => 'Pilih sekurang-kurangnya seorang anak.'], ['minutes' => 'tempoh', 'reason' => 'sebab']);
        return $this->attempt(function () use ($d) {
            $ids = array_map('intval', $d['children']);
            PlayGifts::give(Ctx::familyId(), Ctx::actorId(), $ids, (int) $d['minutes'], trim($d['reason']));
            Notices::children(Ctx::familyId(), $ids, 'playtime');
            return $d['minutes'] . ' minit masa bermain bersama telah diberikan.';
        });
    }

    public function cancelGift(int $gift)
    {
        return $this->attempt(function () use ($gift) {
            PlayGifts::cancel(Ctx::familyId(), $gift);
            return 'Baki masa bermain itu dibatalkan.';
        });
    }

    private function attempt(\Closure $fn)
    {
        try {
            return redirect()->route('parent.playtime')->with('success', $fn());
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->withInput()->with('danger', $e->getMessage());
        }
    }
}
