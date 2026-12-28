<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\ActivityForms;
use App\Services\FamilyService;
use App\Support\Audit;
use App\Support\Ctx;
use App\Support\Sql;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ActivityController extends Controller
{
    public function index()
    {
        $fid = Ctx::familyId();
        $acts = Sql::all(
            "SELECT a.*, (SELECT COUNT(*) FROM activity_assignments s WHERE s.activity_id = a.id AND s.is_active = 1) AS assigned
             FROM activities a WHERE a.family_id = ? ORDER BY a.is_active DESC, a.sort_order, a.id",
            [$fid]
        );
        $byDomain = [];
        foreach ($acts as $a) {
            $byDomain[$a['domain_id']][] = $a;
        }
        return view('parent.activities.index', ['domains' => FamilyService::domains($fid), 'byDomain' => $byDomain]);
    }

    /** Pratetap borang amalan baharu, dibuka melalui ?jenis= */
    private const PRESETS = [
        'vocab' => ['name' => 'Menghafal perkataan baharu', 'icon' => '🔤', 'domain' => 'ilmu', 'points' => 2, 'unit_label' => 'perkataan', 'per_unit' => 1],
        'reading' => ['name' => 'Membaca buku atau bahan bacaan', 'icon' => '📚', 'domain' => 'ilmu', 'points' => 10],
        'study' => ['name' => 'Mengulang kaji pelajaran', 'icon' => '✏️', 'domain' => 'ilmu', 'points' => 10],
        'quran' => ['name' => 'Membaca atau menghafal al-Quran', 'icon' => '📖', 'domain' => 'quran', 'points' => 5],
    ];

    public function create(Request $request)
    {
        $type = (string) $request->query('jenis');
        $preset = self::PRESETS[$type] ?? null;
        $fid = Ctx::familyId();
        return view('parent.activities.form', [
            'activity' => null,
            'preset' => $preset ? $preset + ['form_type' => $type, 'domain_id' => array_column(FamilyService::domains($fid), 'id', 'code')[$preset['domain']] ?? null] : [],
            'domains' => FamilyService::domains($fid),
            'children' => $this->activeChildren($fid),
            'assigned' => null,
        ]);
    }

    private function activeChildren(int $fid): array
    {
        return array_values(array_filter(FamilyService::children($fid), fn ($c) => $c['is_active']));
    }

    /** Anak yang sedang ditetapkan amalan ini. */
    private function assignedIds(int $activityId): array
    {
        return array_map('intval', array_column(Sql::all('SELECT child_id FROM activity_assignments WHERE activity_id = ? AND is_active = 1', [$activityId]), 'child_id'));
    }

    private function validated(Request $request): array
    {
        $fid = Ctx::familyId();
        $d = $request->validate([
            'name' => 'required|string|min:2|max:120',
            'icon' => ['nullable', new \App\Rules\Emoji],
            'description' => 'nullable|string|max:255',
            'domain_id' => ['required', 'integer', Rule::exists('domains', 'id')->where('family_id', $fid)],
            'kind' => ['required', Rule::in(['scheduled', 'repeatable'])],
            'points' => 'required|integer|min:1|max:500',
            'unit_label' => 'nullable|string|max:30',
            'verification' => ['required', Rule::in(['self', 'approval', 'parent'])],
            'form_type' => ['nullable', Rule::in(array_keys(ActivityForms::TYPES))],
            'photo_mode' => ['nullable', Rule::in(array_keys(ActivityForms::PHOTO_MODES))],
        ], [], ['name' => 'nama amalan', 'domain_id' => 'domain', 'points' => 'mata']);
        $d['per_unit'] = $request->boolean('per_unit') && !empty($d['unit_label']) ? 1 : 0;
        // Medan borang khas hanya diubah jika dihantar
        $d = array_filter($d, fn ($v, $k) => !in_array($k, ['form_type', 'photo_mode'], true) || $v !== null, ARRAY_FILTER_USE_BOTH);
        if (isset($d['form_type'])) {
            $d['details_required'] = $request->boolean('details_required') ? 1 : 0;
        }
        return $d;
    }

    public function store(Request $request)
    {
        $fid = Ctx::familyId();
        $d = $this->validated($request);
        $id = Sql::insert('activities', $d + ['family_id' => $fid, 'sort_order' => 1000]);
        foreach ((array) $request->input('assign', []) as $cid) {
            if (FamilyService::child($fid, (int) $cid)) {
                Sql::insert('activity_assignments', ['family_id' => $fid, 'activity_id' => $id, 'child_id' => (int) $cid]);
            }
        }
        Audit::log('activity.create', 'activity', $id);
        return redirect()->route('parent.activities')->with('success', "Amalan \"{$d['name']}\" ditambah.");
    }

    public function edit(int $activity)
    {
        $fid = Ctx::familyId();
        $a = FamilyService::activity($fid, $activity);
        abort_unless($a, 404);
        return view('parent.activities.form', ['activity' => $a, 'domains' => FamilyService::domains($fid),
            'children' => $this->activeChildren($fid), 'assigned' => $this->assignedIds($activity)]);
    }

    public function update(Request $request, int $activity)
    {
        $fid = Ctx::familyId();
        abort_unless(FamilyService::activity($fid, $activity), 404);
        $d = $this->validated($request);
        Sql::transaction(function () use ($request, $fid, $activity, $d) {
            Sql::update('activities', $d, 'id = :id AND family_id = :fid', ['id' => $activity, 'fid' => $fid]);
            $this->syncChildren($request, $fid, $activity);
        });
        Audit::log('activity.update', 'activity', $activity);
        return redirect()->route('parent.activities')->with('success', 'Amalan dikemas kini. Perubahan mata hanya berkuat kuasa untuk rekod baharu.');
    }

    /**
     * Selaraskan sasaran anak. Hanya anak yang dipaparkan dalam borang (assign_shown) disentuh, dan
     * penetapan dimatikan (bukan dipadam) supaya hari dan sasaran kuantitinya kekal jika dipilih semula.
     */
    private function syncChildren(Request $request, int $fid, int $activityId): void
    {
        $on = array_map('intval', (array) $request->input('assign', []));
        $shown = array_map('intval', (array) $request->input('assign_shown', []));
        $current = $this->assignedIds($activityId);
        foreach ($this->activeChildren($fid) as $c) {
            $cid = (int) $c['id'];
            $want = in_array($cid, $on, true);
            if (!in_array($cid, $shown, true) || $want === in_array($cid, $current, true)) {
                continue;
            }
            $existing = Sql::value('SELECT id FROM activity_assignments WHERE activity_id = ? AND child_id = ?', [$activityId, $cid]);
            if ($existing) {
                Sql::update('activity_assignments', ['is_active' => $want ? 1 : 0], 'id = :id', ['id' => $existing]);
            } else {
                Sql::insert('activity_assignments', ['family_id' => $fid, 'activity_id' => $activityId, 'child_id' => $cid]);
            }
        }
    }

    public function toggle(int $activity)
    {
        $fid = Ctx::familyId();
        $a = FamilyService::activity($fid, $activity);
        abort_unless($a, 404);
        Sql::update('activities', ['is_active' => $a['is_active'] ? 0 : 1], 'id = :id', ['id' => $activity]);
        Audit::log('activity.toggle', 'activity', $activity);
        return back()->with('success', $a['is_active'] ? 'Amalan diarkibkan. Rekod lama kekal tersimpan.' : 'Amalan diaktifkan semula.');
    }
}
