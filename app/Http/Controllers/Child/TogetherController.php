<?php

namespace App\Http\Controllers\Child;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Duel;
use App\Services\FamilyService;
use App\Services\Games;
use App\Services\Notices;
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

/** Permainan bersama adik-beradik: lobi, bilik, dan permintaan berkala daripada telefon. */
class TogetherController extends Controller
{
    public function index()
    {
        [$fid, $cid] = [Ctx::familyId(), Ctx::actorId()];
        if (!Together::available($fid, $cid)) {
            return redirect()->route('child.home');
        }
        return view('child.together.index', $this->lobby($fid, $cid) + ['topics' => $this->topics($fid, $cid), 'prizes' => Together::prizes($fid, $cid),
            'tie' => Together::tie($fid), 'room' => Games::forChild($fid, $cid)['room'] ?? 0]);
    }

    private function topics(int $fid, int $cid): array
    {
        return QuizBank::topicsFor($fid, age(FamilyService::child($fid, $cid)['birth_date'] ?? null));
    }

    private function lobby(int $fid, int $cid): array
    {
        $why = Together::blocked($fid, $cid);
        return ['me' => $cid, 'current' => Together::current($fid, $cid), 'open' => Together::open($fid), 'why' => $why ? Together::reason($fid, $why) : null];
    }

    /** Senarai ajakan yang disegarkan secara berkala. POST kerana ia turut menutup bilik yang ditinggalkan. */
    public function rooms()
    {
        Together::sweep(Ctx::familyId());
        return view('child.together._rooms', $this->lobby(Ctx::familyId(), Ctx::actorId()));
    }

    public function create(Request $request)
    {
        // Topik adik-beradik turut diterima: "Main sekali lagi" boleh ditekan oleh anak yang topik itu tidak disenaraikan untuk umurnya
        [$fid, $cid] = [Ctx::familyId(), Ctx::actorId()];
        $topics = $this->topics($fid, $cid);
        foreach (Together::siblings($fid, $cid) as $c) {
            $topics += $this->topics($fid, (int) $c['id']);
        }
        $d = $request->validate(['game' => ['required', Rule::in(array_keys(Together::GAMES))], 'topic' => ['nullable', Rule::in(array_keys($topics))],
            'minutes' => ['nullable', Rule::in(Duel::MINUTES)],
            'lang' => ['nullable', Rule::in(array_keys(WordList::LANGS))], 'long' => ['nullable', Rule::in(WordMatch::MINUTES)]]);
        $topic = match (true) {
            Duel::is($d['game']) => 'm' . ($d['minutes'] ?? Duel::DEFAULT),
            WordMatch::is($d['game']) => WordMatch::topic($d['lang'] ?? 'ms', (int) ($d['long'] ?? WordMatch::DEFAULT)),
            default => $d['topic'] ?? 'campur',
        };
        return $this->enter(function () use ($d, $topic) {
            [$fid, $cid] = [Ctx::familyId(), Ctx::actorId()];
            $room = Together::create($fid, $cid, $d['game'], $topic);
            $free = array_filter(array_column(Together::siblings($fid, $cid), 'id'), fn ($id) => !Together::blocked($fid, (int) $id, Together::length($d['game'], $topic)));
            Notices::children($fid, $free, 'together');
            return $room;
        });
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
            return redirect()->route('child.together.room', $fn());
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return redirect()->route('child.together')->with('danger', $e->getMessage());
        }
    }

    public function room(int $room)
    {
        [$fid, $cid] = [Ctx::familyId(), Ctx::actorId()];
        $r = Together::find($fid, $cid, $room);
        if (!$r || Ctx::viewing() || $r['status'] === 'cancelled') {
            return redirect()->route('child.together');
        }
        return view('child.together.room', ['r' => $r, 'game' => Together::GAMES[$r['game']], 'topic' => Together::topicName($r),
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
