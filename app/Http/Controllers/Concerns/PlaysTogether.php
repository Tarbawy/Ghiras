<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use App\Services\Duel;
use App\Services\FamilyService;
use App\Services\QuizBank;
use App\Services\QuizQuestions;
use App\Services\Together;
use App\Services\WordList;
use App\Services\WordMatch;
use App\Support\Ctx;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Lobi dan bilik permainan bersama, untuk anak dan ibu bapa. Laluan setiap pihak bermula dengan base(). */
trait PlaysTogether
{
    /** child.together | parent.play */
    abstract protected function base(): string;

    private function topics(int $fid, int $cid): array
    {
        return QuizBank::topicsFor($fid, age(FamilyService::child($fid, $cid)['birth_date'] ?? null));
    }

    /** Topik yang sesuai untuk sekurang-kurangnya seorang anak lain dalam keluarga ini. */
    private function familyTopics(int $fid, int $userId): array
    {
        $topics = [];
        foreach (Together::siblings($fid, $userId) as $c) {
            $topics += $this->topics($fid, (int) $c['id']);
        }
        return $topics;
    }

    private function lobby(int $fid, int $cid): array
    {
        $why = Together::blocked($fid, $cid);
        return ['me' => $cid, 'base' => $this->base(), 'current' => Together::current($fid, $cid), 'open' => Together::open($fid), 'why' => $why ? Together::reason($fid, $why) : null];
    }

    /** @return array{0:string,1:string} permainan dan topiknya daripada borang pilihan */
    private function picked(Request $request, array $topics): array
    {
        $d = $request->validate(['game' => ['required', Rule::in(array_keys(Together::GAMES))], 'topic' => ['nullable', Rule::in(array_keys($topics))],
            'minutes' => ['nullable', Rule::in(Duel::MINUTES)],
            'lang' => ['nullable', Rule::in(array_keys(WordList::LANGS))], 'long' => ['nullable', Rule::in(WordMatch::MINUTES)]]);
        return [$d['game'], match (true) {
            Duel::is($d['game']) => 'm' . ($d['minutes'] ?? Duel::DEFAULT),
            WordMatch::is($d['game']) => WordMatch::topic($d['lang'] ?? 'ms', (int) ($d['long'] ?? WordMatch::DEFAULT)),
            default => $d['topic'] ?? 'campur',
        }];
    }

    /** Adik-beradik lain yang boleh bermain permainan ini sekarang. @return int[] */
    private function free(int $fid, int $userId, string $game, string $topic): array
    {
        return array_values(array_filter(array_column(Together::siblings($fid, $userId), 'id'), fn ($id) => !Together::blocked($fid, (int) $id, Together::length($game, $topic))));
    }

    /** Senarai ajakan yang disegarkan secara berkala. POST kerana ia turut menutup bilik yang ditinggalkan. */
    public function rooms()
    {
        Together::sweep(Ctx::familyId());
        return view('child.together._rooms', $this->lobby(Ctx::familyId(), Ctx::actorId()));
    }

    public function join(int $room)
    {
        return $this->enter(function () use ($room) {
            Together::join(Ctx::familyId(), $room, Ctx::actorId());
            return $room;
        });
    }

    private function enter(Closure $fn)
    {
        try {
            return redirect()->route($this->base() . '.room', $fn());
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return redirect()->route($this->base())->with('danger', $e->getMessage());
        }
    }

    public function room(int $room)
    {
        [$fid, $cid] = [Ctx::familyId(), Ctx::actorId()];
        $r = Together::find($fid, $cid, $room);
        if (!$r || Ctx::viewing() || $r['status'] === 'cancelled') {
            return redirect()->route($this->base());
        }
        return view('child.together.room', ['r' => $r, 'base' => $this->base(), 'parent' => Together::isParent($fid, $cid), 'game' => Together::GAMES[$r['game']], 'topic' => Together::topicName($r),
            'siblings' => Together::siblings($fid, $cid), 'prizes' => Together::prizes($fid, $cid)]);
    }

    public function act(Request $request, int $room)
    {
        $d = $request->validate(['action' => ['required', Rule::in(['poll', 'start', 'leave', 'next', 'answer', 'move', 'resign', 'draw', 'plant', 'swap', 'hint'])],
            'cells' => 'nullable|array|max:8', 'cells.*' => 'array|size:2', 'cells.*.0' => 'required|integer|between:0,120', 'cells.*.1' => 'required|integer|between:0,7',
            'tiles' => 'nullable|array|max:8', 'tiles.*' => 'integer|between:0,7',
            'from' => 'nullable|integer|between:0,63', 'to' => 'nullable|integer|between:0,63', 'promo' => ['nullable', Rule::in(['q', 'r', 'b', 'n'])],
            'player' => 'nullable|integer', 'n' => 'nullable|integer', 'choice' => 'nullable|integer|between:-1,' . QuizQuestions::MAX_OTHERS]);
        return $this->json(fn () => Together::act(Ctx::familyId(), Ctx::actorId(), $room, $d));
    }

    /** Adik-beradik menyertai pada peranti yang sama dengan PIN sendiri, supaya tiada siapa bermain bagi pihak orang lain. */
    public function share(Request $request, int $room)
    {
        $d = $request->validate(['child' => 'required|integer', 'pin' => 'required|digits_between:4,6'], [], ['child' => 'nama', 'pin' => 'PIN']);
        return $this->json(function () use ($request, $room, $d) {
            [$fid, $cid] = [Ctx::familyId(), Ctx::actorId()];
            $key = "together:$fid:{$d['child']}|" . $request->ip();
            if (RateLimiter::tooManyAttempts($key, 5)) {
                throw new RuntimeException('Terlalu banyak cubaan. Cuba lagi selepas 15 minit.');
            }
            $user = (int) $d['child'] !== $cid && FamilyService::child($fid, (int) $d['child']) ? User::find($d['child']) : null;
            if (!$user || !$user->pin_hash || !Hash::check($d['pin'], $user->pin_hash)) {
                RateLimiter::hit($key, 900);
                throw new RuntimeException('PIN tidak tepat. Cuba lagi ya!');
            }
            RateLimiter::clear($key);
            Together::join($fid, $room, $user->id, $cid);
            return Together::act($fid, $cid, $room, ['action' => 'poll']);
        });
    }

    private function json(Closure $fn)
    {
        try {
            return response()->json($fn());
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }
}
