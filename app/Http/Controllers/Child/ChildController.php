<?php

namespace App\Http\Controllers\Child;

use App\Http\Controllers\Controller;
use App\Services\ActivityForms;
use App\Services\Badges;
use App\Services\Boarding;
use App\Services\ChildAbout;
use App\Services\Feelings;
use App\Services\Games;
use App\Services\Garden;
use App\Services\Hadiths;
use App\Services\Journal;
use App\Services\Messages;
use App\Services\Missions;
use App\Services\Muhasabah;
use App\Services\Notices;
use App\Services\OfflineSync;
use App\Services\PlayGifts;
use App\Services\Progress;
use App\Services\ProofPhotos;
use App\Services\QuranTasks;
use App\Services\Recovery;
use App\Services\Rewards;
use App\Services\Settings;
use App\Services\Shop;
use App\Services\Together;
use App\Services\Tracker;
use App\Support\Audit;
use App\Support\Ctx;
use App\Support\Sql;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use RuntimeException;

class ChildController extends Controller
{
    private function profile(): array
    {
        $c = \App\Services\FamilyService::child(Ctx::familyId(), Ctx::actorId());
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
        return view('child.home', ['c' => $c, 'card' => $card, 'week' => $week,
            'boarding' => Boarding::notice(Ctx::familyId(), (int) $c['id']),
            'recoveries' => Recovery::noticesFor(Ctx::familyId(), (int) $c['id']),
            'rewards' => Rewards::board(Ctx::familyId(), (int) $c['id']),
            'missions' => Missions::board(Ctx::familyId(), (int) $c['id']),
            'reading' => QuranTasks::forChild(Ctx::familyId(), (int) $c['id'])['today'],
            'hadiths' => Hadiths::forChild(Ctx::familyId(), (int) $c['id'])['now'],
            'letters' => count(Messages::unread(Ctx::familyId(), (int) $c['id'])),
            'muhasabah' => Muhasabah::notice(Ctx::familyId(), (int) $c['id']),
            'shop' => Shop::notice(Ctx::familyId(), (int) $c['id']),
            'games' => Games::forChild(Ctx::familyId(), (int) $c['id']),
            'together' => Together::available(Ctx::familyId(), (int) $c['id']),
            'playGift' => Together::available(Ctx::familyId(), (int) $c['id']) ? PlayGifts::news((int) $c['id']) : null,
            'invite' => Together::invitation(Ctx::familyId(), (int) $c['id']),
            'badgeNews' => Badges::news(Ctx::familyId(), (int) $c['id'])]);
    }

    public function badges()
    {
        $c = $this->profile();
        $owned = Badges::forChild(Ctx::familyId(), (int) $c['id']);
        return view('child.badges', ['c' => $c, 'badges' => array_filter($owned, fn ($b) => $b['type'] !== 'auto'),
            'auto' => Badges::autoProgress(Ctx::familyId(), (int) $c['id'], $owned)]);
    }

    public function missions(Request $request)
    {
        $c = $this->profile();
        $dates = $this->allowedDates();
        $date = in_array($request->query('tarikh'), $dates, true) ? $request->query('tarikh') : today_str();
        return view('child.missions', ['c' => $c, 'date' => $date, 'dates' => $dates,
            'board' => Missions::board(Ctx::familyId(), (int) $c['id']), 'given' => Missions::given(Ctx::familyId(), (int) $c['id'])]);
    }

    /** Anak menanda tugasan khas misi. Tugasan daripada amalan direkod di halaman Amalan. */
    public function tickMission(Request $request)
    {
        $c = $this->profile();
        $d = $request->validate(['task' => 'required|integer', 'date' => 'required|date_format:Y-m-d', 'status' => ['required', Rule::in(['done', 'clear'])],
            'qty' => 'nullable|integer|min:1|max:9999'], ['qty.*' => 'Jumlah mesti antara 1 dan 9999.']);
        try {
            Missions::tick(Ctx::familyId(), (int) $c['id'], false, (int) $c['id'], (int) $d['task'], $d['date'], $d['status'], (int) ($d['qty'] ?? 1));
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return $request->expectsJson() ? response()->json(['ok' => false, 'error' => $e->getMessage()], 422) : back()->with('danger', $e->getMessage());
        }
        $msg = $d['status'] === 'done' ? 'MasyaAllah, teruskan misi kamu! 🎯' : 'Tanda dibuang.';
        return $request->expectsJson() ? response()->json(['ok' => true, 'status' => $d['status'] === 'done' ? 'done' : null, 'message' => $msg])
            : back()->with('success', $msg);
    }

    public function rewards()
    {
        $c = $this->profile();
        return view('child.rewards', [
            'c' => $c, 'board' => Rewards::board(Ctx::familyId(), (int) $c['id']),
            'given' => Rewards::given(Ctx::familyId(), (int) $c['id']),
        ]);
    }

    public function shop()
    {
        $c = $this->profile();
        return view('child.shop', ['c' => $c, 'shop' => Shop::forChild(Ctx::familyId(), (int) $c['id']),
            'games' => Games::forChild(Ctx::familyId(), (int) $c['id'])]);
    }

    public function requestReward(Request $request)
    {
        $c = $this->profile();
        $d = $request->validate(['item' => 'required|integer', 'note' => 'nullable|string|max:255'], [], ['note' => 'pesanan']);
        try {
            Shop::request(Ctx::familyId(), (int) $c['id'], (int) $d['item'], $d['note'] ?? null);
            Notices::parents(Ctx::familyId(), (int) $c['id'], 'shop');
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return redirect()->route('child.shop')->with('danger', $e->getMessage());
        }
        return redirect()->route('child.shop')->with('success', 'Permohonan dihantar! Tunggu jawapan ayah atau ibu.');
    }

    public function withdrawReward(int $req)
    {
        $c = $this->profile();
        try {
            Shop::withdraw(Ctx::familyId(), (int) $c['id'], $req);
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return redirect()->route('child.shop')->with('danger', $e->getMessage());
        }
        return redirect()->route('child.shop')->with('success', 'Permohonan ditarik balik. GP kamu tidak terusik.');
    }

    public function activities(Request $request)
    {
        $c = $this->profile();
        $dates = $this->allowedDates();
        $date = in_array($request->query('tarikh'), $dates, true) ? $request->query('tarikh') : today_str();
        return view('child.activities', [
            'c' => $c, 'date' => $date, 'dates' => $dates,
            'day' => Progress::day((int) $c['id'], $date),
            'reading' => QuranTasks::forChild(Ctx::familyId(), (int) $c['id'])['today'],
            'hadiths' => Hadiths::forChild(Ctx::familyId(), (int) $c['id'])['now'],
        ]);
    }

    /** Medan tambahan daripada segerak.js: kod rekod, anak yang menandanya dan hari ia ditanda. */
    private const SYNC_RULES = ['op' => 'nullable|uuid', 'child' => 'nullable|integer', 'made_on' => 'nullable|date_format:Y-m-d'];

    /** Rekod dalam telefon milik anak lain (peranti dikongsi): jangan terima, dan biarkan ia menunggu anak itu masuk. */
    private function wrongChild(array $d, array $c): ?\Illuminate\Http\JsonResponse
    {
        return isset($d['child']) && (int) $d['child'] !== (int) $c['id'] ? response()->json(['ok' => false, 'error' => 'Rekod ini milik profil lain.'], 409) : null;
    }

    /** Terima satu rekod amalan, secara langsung atau yang disimpan dalam telefon semasa tiada internet. */
    private function receive(array $c, array $d, callable $save): array
    {
        [$fid, $cid] = [Ctx::familyId(), (int) $c['id']];
        $madeOn = OfflineSync::madeOn($d['made_on'] ?? null, $d['date']);
        $r = OfflineSync::once($cid, $d['op'] ?? null, fn () => $save($madeOn));
        if (isset($r['again'])) {
            return ['status' => Sql::value('SELECT status FROM activity_logs WHERE child_id = ? AND activity_id = ? AND log_date = ? ORDER BY id DESC LIMIT 1',
                [$cid, $d['activity_id'], $d['date']])];
        }
        if ($d['date'] < today_str() && $madeOn < today_str() && $r['status'] !== null) {
            Tracker::raiseStreaks($fid, $cid, $d['date'], $cid);
        }
        if ($r['status'] === 'pending') {
            Notices::parents($fid, $cid, 'approval');
        }
        return $r;
    }

    /** Untuk segerak.js: token borang yang segar dan bekalan skrin rekod luar talian. Hanya untuk anak yang log masuk sendiri. */
    public function sync(Request $request)
    {
        abort_if(Ctx::viewing(), 403);
        $c = $this->profile();
        return response()->json(['child' => (int) $c['id'], 'name' => $c['name'], 'token' => csrf_token()]
            + ($request->boolean('ringkas') ? [] : ['days' => OfflineSync::pack(Ctx::familyId(), (int) $c['id'])]));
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
        ] + self::SYNC_RULES);
        if ($wrong = $this->wrongChild($d, $c)) {
            return $wrong;
        }
        try {
            $r = $this->receive($c, $d, fn (string $madeOn) => Tracker::childRecord(Ctx::familyId(), (int) $c['id'], (int) $d['activity_id'], $d['date'], $d['mode'],
                (int) ($d['qty'] ?? 1), $d['note'] ?? null, isset($d['log_id']) ? (int) $d['log_id'] : null, [], $madeOn));
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return $request->expectsJson() ? response()->json(['ok' => false, 'error' => $e->getMessage()], 422) : back()->with('danger', $e->getMessage());
        }
        if ($request->expectsJson()) {
            $day = Progress::day((int) $c['id'], $d['date']);
            return response()->json(['ok' => true, 'status' => $r['status'], 'message' => $this->recordMessage($r['status']), 'statusLabel' => $r['status'] ? status_meta($r['status'])[0] : '', 'pct' => $day['pct'], 'done' => $day['done'],
                'applicable' => $day['applicable'], 'totals' => Progress::totals((int) $c['id'])]);
        }
        // Rekod yang dipadam dari halaman butiran tiada lagi untuk dipaparkan
        $to = $request->input('from') === 'entry' ? $this->toActivity($d['date'], (int) $d['activity_id']) : back()->withFragment('amalan-' . (int) $d['activity_id']);
        return $to->with('success', $this->recordMessage($r['status']));
    }

    /** Kembali ke senarai amalan, terus pada amalan yang baru direkod (bukan ke atas halaman). */
    private function toActivity(string $date, int $activity): \Illuminate\Http\RedirectResponse
    {
        return redirect()->route('child.activities', $date === today_str() ? [] : ['tarikh' => $date])->withFragment("amalan-$activity");
    }

    private function recordMessage(?string $status): string
    {
        return match ($status) {
            'pending' => 'Direkodkan! Menunggu pengesahan ayah/ibu. ⏳',
            null => 'Rekod dibatalkan.',
            default => 'MasyaAllah, teruskan! 🌱',
        };
    }

    /** Amalan yang boleh direkod sendiri oleh anak pada tarikh ini, bersama rekod sedia ada (jika ada). */
    private function entryItem(array $c, int $activity, string $date, ?int $logId, bool $anyDate = false): array
    {
        abort_unless($anyDate || in_array($date, $this->allowedDates(), true), 404);
        $items = Progress::dayItems((int) $c['id'], $date);
        foreach (array_merge($items['scheduled'], $items['repeatable']) as $it) {
            if ((int) $it['activity_id'] !== $activity || $it['verification'] === 'parent') {
                continue;
            }
            $log = $it['log'] ?? null;
            if ($it['kind'] === 'repeatable') {
                $log = $logId ? (array_values(array_filter($it['logs'], fn ($l) => (int) $l['id'] === $logId))[0] ?? null) : null;
                abort_if($logId && !$log, 404);
            }
            return [$it, $log];
        }
        abort(404);
    }

    /** Borang butiran amalan: borang khas mengikut jenis, nota dan gambar. */
    public function entry(Request $request, int $activity)
    {
        $c = $this->profile();
        $date = valid_date($request->query('tarikh')) ? $request->query('tarikh') : today_str();
        [$it, $log] = $this->entryItem($c, $activity, $date, $request->integer('log') ?: null);
        $approval = $log ? Sql::one('SELECT decision, comment FROM activity_approvals WHERE log_id = ? ORDER BY id DESC LIMIT 1', [$log['id']]) : null;
        $locked = $log && Tracker::lockedForChild($log, (int) $c['id']);
        return view('child.entry', ['c' => $c, 'it' => $it, 'log' => $log, 'date' => $date, 'locked' => $locked, 'approval' => $approval,
            'form' => ActivityForms::type($it['form_type']), 'details' => ActivityForms::decode($log['details'] ?? null)]);
    }

    public function saveEntry(Request $request, int $activity)
    {
        $c = $this->profile();
        $d = $request->validate([
            'date' => 'required|date_format:Y-m-d', 'log_id' => 'nullable|integer', 'qty' => 'nullable|integer|min:1|max:999',
            'note' => 'nullable|string|max:255', 'photo' => 'nullable|file|max:8192', 'f' => 'nullable|array', 'r' => 'nullable|array',
        ] + self::SYNC_RULES);
        if ($wrong = $this->wrongChild($d, $c)) {
            return $wrong;
        }
        // Had tarikh bagi rekod luar talian disemak dalam Tracker::childRecord
        [$it] = $this->entryItem($c, $activity, $d['date'], isset($d['log_id']) ? (int) $d['log_id'] : null, isset($d['made_on']));
        $extra = ActivityForms::hasForm($it) ? ['details' => ActivityForms::validate($it, $d['f'] ?? [], $d['r'] ?? [])] : [];
        try {
            if ($request->hasFile('photo') && $it['photo_mode'] !== 'off') {
                $extra['photo'] = ProofPhotos::store($request->file('photo'), Ctx::familyId());
            }
            $r = $this->receive($c, ['activity_id' => $activity] + $d, fn (string $madeOn) => Tracker::childRecord(Ctx::familyId(), (int) $c['id'], $activity, $d['date'], 'done',
                (int) ($d['qty'] ?? 1), $d['note'] ?? null, isset($d['log_id']) ? (int) $d['log_id'] : null, $extra, $madeOn));
            if (!isset($r['log_id'])) {
                ProofPhotos::delete($extra['photo'] ?? null); // rekod ini telah diterima lebih awal
            }
        } catch (\Throwable $e) {
            ProofPhotos::delete($extra['photo'] ?? null);
            if (!$e instanceof RuntimeException || $e instanceof \PDOException) {
                throw $e;
            }
            return $request->expectsJson() ? response()->json(['ok' => false, 'error' => $e->getMessage()], 422) : back()->withInput()->with('danger', $e->getMessage());
        }
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'status' => $r['status'], 'message' => $this->recordMessage($r['status'])]);
        }
        return $this->toActivity($d['date'], $activity)->with('success', $this->recordMessage($r['status']));
    }

    /** Anak hanya boleh melihat gambarnya sendiri. */
    public function photo(int $log)
    {
        $c = $this->profile();
        $path = Sql::value('SELECT photo_path FROM activity_logs WHERE id = ? AND child_id = ? AND family_id = ?', [$log, $c['id'], Ctx::familyId()]);
        abort_unless($path, 404);
        return ProofPhotos::response($path);
    }

    public function feelings(Request $request)
    {
        $c = $this->profile();
        return view('child.feelings', ['c' => $c, 'today' => Feelings::on((int) $c['id'], today_str()),
            'recent' => Feelings::recent((int) $c['id'], 14), 'pick' => (string) $request->query('pilih')]);
    }

    public function saveFeeling(Request $request)
    {
        $c = $this->profile();
        $d = $request->validate(['mood' => ['required', Rule::in(array_keys(Feelings::MOODS))], 'note' => 'nullable|string|max:500'],
            ['mood.required' => 'Pilih satu wajah yang sesuai dengan perasaan kamu.']);
        $asked = (bool) (Feelings::on((int) $c['id'], today_str())['wants_talk'] ?? false);
        Feelings::save(Ctx::familyId(), (int) $c['id'], $d['mood'], $d['note'] ?? null, $request->boolean('wants_talk'));
        if ($request->boolean('wants_talk') && !$asked) {
            Notices::parents(Ctx::familyId(), (int) $c['id'], 'talk');
        }
        return redirect()->route('child.feelings')->with('success', 'Terima kasih kerana berkongsi perasaan kamu.');
    }

    public function about()
    {
        $c = $this->profile();
        return view('child.about', ['c' => $c, 'about' => ChildAbout::get((int) $c['id'])]);
    }

    public function saveAbout(Request $request)
    {
        $c = $this->profile();
        $d = $request->validate(['about' => 'nullable|array', 'about.*' => 'nullable|string|max:' . ChildAbout::MAX], [], ['about.*' => 'Jawapan']);
        ChildAbout::save((int) $c['id'], $d['about'] ?? []);
        return redirect()->route('child.about')->with('success', 'Profil kamu disimpan. Seronok mengenali kamu!');
    }

    public function journal(Request $request)
    {
        $c = $this->profile();
        $types = Journal::types();
        $type = isset($types[$request->query('jenis')]) ? $request->query('jenis') : array_key_first($types);
        $page = max(1, (int) $request->query('m', 1));
        return view('child.journal', ['c' => $c, 'types' => $types, 'type' => $type, 'page' => $page,
            'counts' => Journal::counts((int) $c['id'])] + Journal::entries((int) $c['id'], $type, $page));
    }

    /** Anak menukar PIN sendiri; PIN semasa diperlukan supaya adik-beradik tidak boleh menukarnya. */
    public function changePin(Request $request)
    {
        $c = $this->profile();
        $back = fn (string $msg) => redirect()->to(route('child.me') . '#pin')->with('danger', $msg);
        $key = 'pinchange|' . $c['id'];
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return $back('Terlalu banyak cubaan. Cuba lagi selepas 15 minit, atau minta bantuan ayah atau ibu.');
        }
        $d = $request->validate(['current_pin' => 'required|string', 'pin' => 'required|digits_between:4,6|confirmed']);
        if (!Hash::check($d['current_pin'], (string) $c['pin_hash'])) {
            RateLimiter::hit($key, 900);
            return $back('PIN sekarang tidak tepat.');
        }
        if ($d['pin'] === $d['current_pin']) {
            return $back('PIN baharu mesti berbeza daripada PIN sekarang.');
        }
        if (preg_match('/^(\d)\1+$/', $d['pin']) || str_contains('0123456789', $d['pin']) || str_contains('9876543210', $d['pin'])) {
            return $back('PIN itu mudah diteka. Elakkan nombor berulang atau berturutan seperti 1111 atau 1234.');
        }
        RateLimiter::clear($key);
        Sql::update('users', ['pin_hash' => Hash::make($d['pin'])], 'id = :id', ['id' => $c['id']]);
        Audit::log('child.pin_change', 'user', (int) $c['id']);
        return redirect()->route('child.me')->with('success', 'PIN ditukar. Ingat PIN baharu kamu, dan jangan beritahu orang lain selain ayah dan ibu.');
    }

    /** GP yang ditolak, sebabnya dan tugasan pemulihan. Anak hanya melihat rekodnya sendiri. */
    public function recoveries()
    {
        $c = $this->profile();
        return view('child.recovery.index', ['items' => Recovery::forChild(Ctx::familyId(), (int) $c['id'])]);
    }

    public function recovery(int $tx)
    {
        $c = $this->profile();
        $r = Recovery::find(Ctx::familyId(), $tx, (int) $c['id']);
        abort_unless($r && $r['id'] && $r['state'] !== 'cancelled', 404);
        return view('child.recovery.show', ['r' => $r]);
    }

    public function submitRecovery(Request $request, int $tx)
    {
        $c = $this->profile();
        $d = $request->validate(['q' => 'nullable|array', 'q.*' => 'nullable|string|max:500'], [], ['q.*' => 'Jawapan']);
        abort_unless(Recovery::find(Ctx::familyId(), $tx, (int) $c['id']), 404);
        try {
            Recovery::submit(Ctx::familyId(), (int) $c['id'], $tx, $d['q'] ?? []);
            Notices::parents(Ctx::familyId(), (int) $c['id'], 'task');
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->withInput()->with('danger', $e->getMessage());
        }
        return redirect()->route('child.recovery')->with('success', 'Terima kasih kerana berusaha membetulkannya. Ayah atau ibu akan menyemaknya.');
    }

    public function garden()
    {
        $c = $this->profile();
        return view('child.garden', ['c' => $c] + Garden::forChild(Ctx::familyId(), (int) $c['id']));
    }

    public function familyGarden()
    {
        $this->profile();
        return view('child.family-garden', ['garden' => Garden::family(Ctx::familyId())]);
    }

    public function me()
    {
        $c = $this->profile();
        $tot = Progress::totals((int) $c['id']);
        return view('child.me', [
            'c' => $c, 'tot' => $tot, 'lvl' => Progress::level($tot['xp']),
            'transactions' => Sql::all('SELECT * FROM point_transactions WHERE child_id = ? AND (xp <> 0 OR gp <> 0) ORDER BY id DESC LIMIT 30', [$c['id']]),
            'avatars' => avatar_options(),
            'boards' => Boarding::openSheets(Ctx::familyId(), (int) $c['id']),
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
