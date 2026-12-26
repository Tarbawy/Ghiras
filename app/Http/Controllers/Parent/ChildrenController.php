<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\Badges;
use App\Services\ChildAbout;
use App\Services\FamilyService;
use App\Services\Feelings;
use App\Services\Journal;
use App\Services\Notices;
use App\Services\Progress;
use App\Services\ProofPhotos;
use App\Services\Tracker;
use App\Support\Audit;
use App\Support\Ctx;
use App\Support\Sql;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use RuntimeException;

class ChildrenController extends Controller
{
    private function child(int $id): array
    {
        $c = FamilyService::child(Ctx::familyId(), $id);
        abort_unless($c, 404);
        return $c;
    }

    public function index()
    {
        $fid = Ctx::familyId();
        $cards = array_map(fn ($c) => Progress::card($c, $fid), FamilyService::children($fid));
        return view('parent.children.index', ['cards' => $cards, 'family' => Ctx::family()]);
    }

    public function create()
    {
        return view('parent.children.form', ['child' => null]);
    }

    private function rules(?int $childId): array
    {
        $fid = Ctx::familyId();
        return [
            'name' => 'required|string|min:2|max:120',
            'username' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[a-z0-9._-]+$/',
                function ($attr, $value, $fail) use ($fid, $childId) {
                    $exists = Sql::value(
                        "SELECT u.id FROM users u JOIN family_members fm ON fm.user_id = u.id
                         WHERE fm.family_id = ? AND u.username = ? AND u.id <> ?",
                        [$fid, mb_strtolower($value), $childId ?? 0]
                    );
                    if ($exists) {
                        $fail('Nama pengguna ini telah digunakan dalam keluarga anda.');
                    }
                }],
            'pin' => [$childId ? 'nullable' : 'required', 'digits_between:4,6'],
            'birth_date' => 'nullable|date|before:today',
            'birth_hijri_adj' => ['nullable', Rule::in(['-1', '0', '1'])],
            'gender' => ['nullable', Rule::in(['L', 'P'])],
            'avatar' => ['nullable', new \App\Rules\Emoji],
            'daily_note' => 'nullable|string|max:255',
        ];
    }

    private const LABELS = ['name' => 'nama', 'username' => 'nama pengguna', 'pin' => 'PIN', 'birth_date' => 'tarikh lahir', 'gender' => 'jantina'];

    public function store(Request $request)
    {
        $request->merge(['username' => mb_strtolower((string) $request->input('username')), 'avatar' => picked_emoji($request)]);
        $d = $request->validate($this->rules(null), [], self::LABELS);
        $fid = Ctx::familyId();
        $uid = Sql::transaction(function () use ($d, $fid, $request) {
            $uid = Sql::insert('users', [
                'name' => $d['name'], 'username' => $d['username'], 'pin_hash' => Hash::make($d['pin']),
                'avatar' => $d['avatar'] ?: (($d['gender'] ?? '') === 'P' ? '👧' : '👦'),
            ]);
            Sql::insert('family_members', ['family_id' => $fid, 'user_id' => $uid, 'role' => 'child', 'relation' => 'anak']);
            Sql::insert('child_profiles', [
                'user_id' => $uid, 'family_id' => $fid, 'birth_date' => $d['birth_date'] ?? null,
                'birth_hijri_adj' => (int) ($d['birth_hijri_adj'] ?? 0), 'gender' => $d['gender'] ?? null, 'daily_note' => $d['daily_note'] ?? null,
                'sort_order' => (int) Sql::value('SELECT COUNT(*) FROM child_profiles WHERE family_id = ?', [$fid]),
            ]);
            if ($request->boolean('assign_defaults')) {
                foreach (Sql::all('SELECT id FROM activities WHERE family_id = ? AND is_active = 1', [$fid]) as $a) {
                    Sql::insert('activity_assignments', ['family_id' => $fid, 'activity_id' => $a['id'], 'child_id' => $uid]);
                }
            }
            return $uid;
        });
        Audit::log('child.create', 'user', $uid);
        return redirect()->route('parent.children.assignments', $uid)
            ->with('success', "Profil {$d['name']} telah ditambah. Semak amalan yang ditetapkan untuknya di bawah.");
    }

    public function show(Request $request, int $child)
    {
        $c = $this->child($child);
        $fid = Ctx::familyId();
        $date = valid_date($request->query('tarikh')) && $request->query('tarikh') <= today_str() ? $request->query('tarikh') : today_str();
        $from = date('Y-m-d', strtotime('-6 days'));
        return view('parent.children.show', [
            'child' => $c,
            'date' => $date,
            'day' => Progress::day($child, $date),
            'week' => Progress::range($child, $from, today_str()),
            'card' => Progress::card($c, $fid),
            'badges' => Badges::forChild($fid, $child),
            'transactions' => Sql::all('SELECT * FROM point_transactions WHERE child_id = ? ORDER BY id DESC LIMIT 15', [$child]),
            'domains' => FamilyService::domains($fid),
        ]);
    }

    public function edit(int $child)
    {
        return view('parent.children.form', ['child' => $this->child($child)]);
    }

    public function update(Request $request, int $child)
    {
        $this->child($child);
        $request->merge(['username' => mb_strtolower((string) $request->input('username')), 'avatar' => picked_emoji($request)]);
        $d = $request->validate($this->rules($child), [], self::LABELS);
        $u = ['name' => $d['name'], 'username' => $d['username'], 'avatar' => $d['avatar'] ?: '👦', 'is_active' => $request->boolean('is_active')];
        if (!empty($d['pin'])) {
            $u['pin_hash'] = Hash::make($d['pin']);
        }
        Sql::update('users', $u, 'id = :id', ['id' => $child]);
        Sql::update('child_profiles', [
            'birth_date' => $d['birth_date'] ?? null, 'birth_hijri_adj' => (int) ($d['birth_hijri_adj'] ?? 0), 'gender' => $d['gender'] ?? null, 'daily_note' => $d['daily_note'] ?? null,
        ], 'user_id = :id', ['id' => $child]);
        Audit::log('child.update', 'user', $child);
        return redirect()->route('parent.children.show', $child)->with('success', 'Profil dikemas kini.');
    }

    /** Mod lihat sahaja: buka paparan anak tanpa PIN. Sekatan sebenar berada dalam EnsureRole. */
    public function view(int $child)
    {
        $this->child($child);
        session(['view_child' => $child]);
        Audit::log('child.view', 'user', $child);
        return redirect()->route('child.home');
    }

    public function stopView()
    {
        $id = session()->pull('view_child');
        return $id ? redirect()->route('parent.children.show', $id) : redirect()->route('parent.children');
    }

    /** Profil diri yang ditulis oleh anak (baca sahaja: suara anak sendiri). */
    public function about(int $child)
    {
        return view('parent.children.about', ['child' => $this->child($child), 'about' => ChildAbout::get($child)]);
    }

    public function feelings(int $child)
    {
        $c = $this->child($child);
        $recent = Feelings::recent($child);
        return view('parent.children.feelings', ['child' => $c, 'recent' => $recent, 'hard' => Feelings::hardDays($recent)]);
    }

    public function replyFeeling(Request $request, int $child, int $feeling)
    {
        $this->child($child);
        $d = $request->validate(['reply' => 'required|string|max:255']);
        $n = Sql::update('child_feelings', ['parent_reply' => $d['reply'], 'replied_by' => auth()->id(), 'replied_at' => now()],
            'id = :id AND child_id = :cid AND family_id = :fid', ['id' => $feeling, 'cid' => $child, 'fid' => Ctx::familyId()]);
        abort_unless($n, 404);
        Notices::children(Ctx::familyId(), [$child], 'reply');
        return back()->with('success', 'Balasan dihantar. Anak akan melihatnya dalam app.');
    }

    public function journal(Request $request, int $child)
    {
        $c = $this->child($child);
        $types = Journal::types();
        $type = isset($types[$request->query('jenis')]) ? $request->query('jenis') : array_key_first($types);
        $page = max(1, (int) $request->query('m', 1));
        return view('parent.children.journal', ['child' => $c, 'types' => $types, 'type' => $type, 'page' => $page,
            'counts' => Journal::counts($child)] + Journal::entries($child, $type, $page));
    }

    public function photo(int $log)
    {
        $path = Sql::value('SELECT photo_path FROM activity_logs WHERE id = ? AND family_id = ?', [$log, Ctx::familyId()]);
        abort_unless($path, 404);
        return ProofPhotos::response($path);
    }

    /** Padam gambar sahaja; rekod dan mata kekal. */
    public function deletePhoto(int $log)
    {
        $path = Sql::value('SELECT photo_path FROM activity_logs WHERE id = ? AND family_id = ?', [$log, Ctx::familyId()]);
        abort_unless($path, 404);
        Sql::update('activity_logs', ['photo_path' => null], 'id = :id', ['id' => $log]);
        ProofPhotos::delete($path);
        Audit::log('log.photo_delete', 'activity_log', $log);
        return back()->with('success', 'Gambar dipadam. Rekod amalan kekal.');
    }

    /** Ibu bapa menetapkan status amalan (JSON untuk AJAX, atau redirect). */
    public function record(Request $request, int $child)
    {
        $this->child($child);
        $d = $request->validate([
            'activity_id' => 'required|integer',
            'date' => 'required|date_format:Y-m-d',
            'status' => ['required', Rule::in([...Tracker::PARENT_STATUSES, 'clear'])],
            'qty' => 'nullable|integer|min:1|max:999',
            'log_id' => 'nullable|integer',
            'note' => 'nullable|string|max:255',
        ]);
        try {
            $st = Tracker::parentSet(Ctx::familyId(), auth()->id(), $child, (int) $d['activity_id'], $d['date'], $d['status'],
                (int) ($d['qty'] ?? 1), $d['note'] ?? null, isset($d['log_id']) ? (int) $d['log_id'] : null);
        } catch (RuntimeException $e) {
            return $request->expectsJson() ? response()->json(['ok' => false, 'error' => $e->getMessage()], 422) : back()->with('danger', $e->getMessage());
        }
        if ($request->expectsJson()) {
            $day = Progress::day($child, $d['date']);
            return response()->json(['ok' => true, 'status' => $st, 'statusLabel' => status_meta($st)[1] . ' ' . status_meta($st)[0], 'pct' => $day['pct'], 'done' => $day['done'], 'applicable' => $day['applicable'],
                'totals' => Progress::totals($child)]);
        }
        return back()->with('success', 'Rekod dikemas kini.');
    }

    public function excuse(Request $request, int $child)
    {
        $this->child($child);
        $d = $request->validate(['date' => 'required|date_format:Y-m-d', 'domains' => 'array', 'domains.*' => 'integer']);
        $n = Tracker::excuseDay(Ctx::familyId(), auth()->id(), $child, $d['date'], array_map('intval', $d['domains'] ?? []));
        return back()->with('success', "$n amalan ditandakan dikecualikan (uzur). Ia tidak dikira dalam peratus pencapaian.");
    }

    public function assignments(int $child)
    {
        $c = $this->child($child);
        $fid = Ctx::familyId();
        $acts = Sql::all(
            "SELECT a.*, d.name AS domain_name, d.icon AS domain_icon, s.id AS asg_id, s.is_active AS asg_active, s.target_qty, s.days_mask
             FROM activities a JOIN domains d ON d.id = a.domain_id
             LEFT JOIN activity_assignments s ON s.activity_id = a.id AND s.child_id = ?
             WHERE a.family_id = ? AND a.is_active = 1 ORDER BY d.sort_order, a.sort_order, a.id",
            [$child, $fid]
        );
        return view('parent.children.assignments', ['child' => $c, 'activities' => $acts]);
    }

    public function saveAssignments(Request $request, int $child)
    {
        $this->child($child);
        $fid = Ctx::familyId();
        $on = array_map('intval', (array) $request->input('on', []));
        $qty = (array) $request->input('qty', []);
        $days = (array) $request->input('days', []);
        Sql::transaction(function () use ($fid, $child, $on, $qty, $days) {
            foreach (Sql::all('SELECT id FROM activities WHERE family_id = ? AND is_active = 1', [$fid]) as $a) {
                $aid = (int) $a['id'];
                $mask = 0;
                foreach ((array) ($days[$aid] ?? []) as $bit) {
                    $mask |= (1 << max(0, min(6, (int) $bit)));
                }
                $mask = $mask ?: 127;
                $data = ['is_active' => in_array($aid, $on, true) ? 1 : 0, 'target_qty' => max(1, min(999, (int) ($qty[$aid] ?? 1))), 'days_mask' => $mask];
                $existing = Sql::value('SELECT id FROM activity_assignments WHERE activity_id = ? AND child_id = ?', [$aid, $child]);
                if ($existing) {
                    Sql::update('activity_assignments', $data, 'id = :id', ['id' => $existing]);
                } elseif ($data['is_active']) {
                    Sql::insert('activity_assignments', $data + ['family_id' => $fid, 'activity_id' => $aid, 'child_id' => $child]);
                }
            }
        });
        Audit::log('assignments.update', 'user', $child);
        return redirect()->route('parent.children.show', $child)->with('success', 'Penetapan amalan disimpan.');
    }
}
