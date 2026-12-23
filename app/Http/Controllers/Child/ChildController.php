<?php

namespace App\Http\Controllers\Child;

use App\Http\Controllers\Controller;
use App\Services\Progress;
use App\Services\Settings;
use App\Services\Tracker;
use App\Support\Ctx;
use App\Support\Sql;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class ChildController extends Controller
{
    private function profile(): array
    {
        $c = \App\Services\FamilyService::child(Ctx::familyId(), auth()->id());
        abort_unless($c, 403);
        return $c;
    }

    private function allowedDates(): array
    {
        $back = Settings::int(Ctx::familyId(), 'backfill_days');
        $out = [];
        for ($i = 0; $i <= $back; $i++) {
            $out[] = date('Y-m-d', strtotime("-$i days"));
        }
        return $out;
    }

    public function home()
    {
        $c = $this->profile();
        $card = Progress::card($c, Ctx::familyId());
        $week = Progress::range((int) $c['id'], date('Y-m-d', strtotime('-6 days')), today_str());
        return view('child.home', ['c' => $c, 'card' => $card, 'week' => $week]);
    }

    public function activities(Request $request)
    {
        $c = $this->profile();
        $dates = $this->allowedDates();
        $date = in_array($request->query('tarikh'), $dates, true) ? $request->query('tarikh') : today_str();
        return view('child.activities', [
            'c' => $c, 'date' => $date, 'dates' => $dates,
            'day' => Progress::day((int) $c['id'], $date),
        ]);
    }

    public function record(Request $request)
    {
        $c = $this->profile();
        $d = $request->validate([
            'activity_id' => 'required|integer',
            'date' => 'required|date_format:Y-m-d',
            'mode' => ['required', Rule::in(['done', 'partial', 'undo'])],
            'qty' => 'nullable|integer|min:1|max:999',
            'log_id' => 'nullable|integer',
            'note' => 'nullable|string|max:255',
        ]);
        try {
            $r = Tracker::childRecord(Ctx::familyId(), (int) $c['id'], (int) $d['activity_id'], $d['date'], $d['mode'],
                (int) ($d['qty'] ?? 1), $d['note'] ?? null, isset($d['log_id']) ? (int) $d['log_id'] : null);
        } catch (RuntimeException $e) {
            return $request->expectsJson() ? response()->json(['ok' => false, 'error' => $e->getMessage()], 422) : back()->with('danger', $e->getMessage());
        }
        if ($request->expectsJson()) {
            $day = Progress::day((int) $c['id'], $d['date']);
            return response()->json(['ok' => true, 'status' => $r['status'], 'statusLabel' => $r['status'] ? status_meta($r['status'])[0] : '', 'pct' => $day['pct'], 'done' => $day['done'],
                'applicable' => $day['applicable'], 'totals' => Progress::totals((int) $c['id'])]);
        }
        $msg = match ($r['status']) {
            'pending' => 'Direkodkan! Menunggu pengesahan ayah/ibu. ⏳',
            null => 'Rekod dibatalkan.',
            default => 'MasyaAllah, teruskan! 🌱',
        };
        return back()->with('success', $msg);
    }

    public function garden()
    {
        $c = $this->profile();
        $tot = Progress::totals((int) $c['id']);
        return view('child.garden', ['c' => $c, 'tot' => $tot, 'lvl' => Progress::level($tot['xp']),
            'streak' => Progress::streak((int) $c['id'], Ctx::familyId())]);
    }

    public function me()
    {
        $c = $this->profile();
        $tot = Progress::totals((int) $c['id']);
        return view('child.me', [
            'c' => $c, 'tot' => $tot, 'lvl' => Progress::level($tot['xp']),
            'transactions' => Sql::all('SELECT * FROM point_transactions WHERE child_id = ? AND (xp <> 0 OR gp <> 0) ORDER BY id DESC LIMIT 30', [$c['id']]),
            'avatars' => avatar_options(),
        ]);
    }

    public function updateMe(Request $request)
    {
        $c = $this->profile();
        $request->merge(['avatar' => picked_emoji($request)]);
        $d = $request->validate(['avatar' => ['required', new \App\Rules\Emoji]], [], ['avatar' => 'avatar']);
        Sql::update('users', ['avatar' => $d['avatar']], 'id = :id', ['id' => $c['id']]);
        return back()->with('success', 'Avatar ditukar!');
    }
}
