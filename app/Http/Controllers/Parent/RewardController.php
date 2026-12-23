<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Rules\Emoji;
use App\Services\FamilyService;
use App\Services\Rewards;
use App\Support\Ctx;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Thawab: sasaran ganjaran perseorangan dan kumpulan. */
class RewardController extends Controller
{
    public function index()
    {
        $fid = Ctx::familyId();
        return view('parent.rewards.index', ['board' => Rewards::board($fid), 'given' => Rewards::given($fid)]);
    }

    public function create(Request $request)
    {
        return $this->form(null, $request->query('jenis') === 'kumpulan' ? 'group' : 'individual');
    }

    public function edit(int $goal)
    {
        $g = $this->goal($goal);
        return $this->form($g, $g['scope']);
    }

    private function form(?array $g, string $scope)
    {
        $fid = Ctx::familyId();
        return view('parent.rewards.form', [
            'g' => $g, 'scope' => $scope, 'locked' => $g && Rewards::locked($g),
            'children' => array_values(array_filter(FamilyService::children($fid), fn ($c) => $c['is_active'] || isset($g['members'][$c['id']]))),
            'average' => Rewards::weeklyAverage($fid),
        ]);
    }

    private function goal(int $id): array
    {
        $g = Rewards::goal(Ctx::familyId(), $id);
        abort_unless($g, 404);
        return $g;
    }

    public function store(Request $request)
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $goal)
    {
        return $this->save($request, $this->goal($goal));
    }

    private function save(Request $request, ?array $g)
    {
        $rules = [
            'title' => 'required|string|max:120',
            'reward' => 'required|string|max:190',
            'icon' => ['nullable', 'string', 'max:16', new Emoji],
            'note' => 'nullable|string|max:255',
        ];
        if (!$g || !Rewards::locked($g)) {
            $rules += [
                'scope' => ['required', Rule::in(['individual', 'group'])],
                'children' => 'required|array|min:1', 'children.*' => 'integer',
                'targets' => 'nullable|array', 'targets.*' => 'nullable|integer|min:1|max:100000',
                'target_gp' => 'required|integer|min:1|max:100000',
                'min_each' => 'nullable|integer|min:1|max:100000',
                'period' => ['required', Rule::in(array_keys(Rewards::PERIODS))],
                'days' => 'nullable|required_if:period,days|integer|min:1|max:366',
                'starts_on' => 'required|date_format:Y-m-d|after_or_equal:' . date('Y-m-d', strtotime('-31 days')) . '|before_or_equal:' . date('Y-m-d', strtotime('+1 year')),
                'ends_on' => 'nullable|required_if:period,date|date_format:Y-m-d|after_or_equal:starts_on|before_or_equal:' . date('Y-m-d', strtotime('+2 years')),
                'is_recurring' => 'nullable|boolean', 'count_deductions' => 'nullable|boolean',
            ];
        }
        $d = $request->validate($rules, [
            'children.required' => 'Sila pilih sekurang-kurangnya seorang anak.',
            'days.required_if' => 'Sila isi bilangan hari.',
            'ends_on.required_if' => 'Sila pilih tarikh akhir.',
            'ends_on.after_or_equal' => 'Tarikh akhir mesti sama atau selepas tarikh mula.',
            'starts_on.after_or_equal' => 'Tarikh mula tidak boleh lebih 31 hari yang lalu.',
        ], ['title' => 'nama sasaran', 'reward' => 'ganjaran', 'icon' => 'ikon', 'note' => 'pesanan', 'target_gp' => 'sasaran GP', 'targets.*' => 'sasaran khas anak',
            'min_each' => 'sumbangan minimum', 'days' => 'bilangan hari', 'starts_on' => 'tarikh mula', 'ends_on' => 'tarikh akhir', 'children' => 'anak']);
        $children = [];
        foreach ($d['children'] ?? [] as $cid) {
            $children[(int) $cid] = isset($d['targets'][$cid]) ? (int) $d['targets'][$cid] : null;
        }
        try {
            Rewards::save(Ctx::familyId(), auth()->id(), $d + ['icon' => null], $children, $g);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('danger', $e->getMessage());
        }
        return redirect()->route('parent.rewards')->with('success', $g ? 'Sasaran ganjaran dikemas kini.' : 'Sasaran ganjaran dicipta. Ceritakan kepada anak-anak supaya mereka bersemangat!');
    }

    public function stop(int $goal)
    {
        Rewards::stop($this->goal($goal));
        return redirect()->route('parent.rewards')->with('success', 'Sasaran dihentikan. Ganjaran yang sudah tercapai masih menunggu untuk diserahkan.');
    }

    public function destroy(int $goal)
    {
        $g = $this->goal($goal);
        try {
            Rewards::delete($g);
        } catch (RuntimeException $e) {
            return back()->with('danger', $e->getMessage());
        }
        return redirect()->route('parent.rewards')->with('success', 'Sasaran dipadam.');
    }

    public function give(Request $request, int $goal)
    {
        $d = $request->validate(['child_id' => 'nullable|integer', 'start' => 'required|date_format:Y-m-d', 'message' => 'nullable|string|max:255'], [], ['message' => 'kata-kata penghargaan']);
        $this->goal($goal);
        try {
            Rewards::give(Ctx::familyId(), auth()->id(), $goal, isset($d['child_id']) ? (int) $d['child_id'] : null, $d['start'], $d['message'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('danger', $e->getMessage());
        }
        return back()->with('success', 'Ganjaran direkodkan sebagai telah diserahkan. Barakallahu fikum!');
    }

    public function ungive(int $award)
    {
        try {
            Rewards::ungive(Ctx::familyId(), $award);
        } catch (RuntimeException $e) {
            return back()->with('danger', $e->getMessage());
        }
        return back()->with('success', 'Penyerahan dibatalkan. Ganjaran kembali ke senarai menunggu.');
    }
}
