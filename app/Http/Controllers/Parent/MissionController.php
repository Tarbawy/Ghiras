<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Rules\Emoji;
use App\Services\FamilyService;
use App\Services\Missions;
use App\Services\Notices;
use App\Support\Ctx;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Misi khas: cabaran bertempoh untuk seorang anak atau dijayakan bersama. */
class MissionController extends Controller
{
    private function mission(int $id): array
    {
        $m = Missions::find(Ctx::familyId(), $id);
        abort_unless($m, 404);
        return $m;
    }

    /** Jalankan tindakan; mesej peraturan domain dipaparkan, ralat pangkalan data tidak ditelan. */
    private function attempt(callable $fn): ?string
    {
        try {
            $fn();
            return null;
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return $e->getMessage();
        }
    }

    public function index()
    {
        $fid = Ctx::familyId();
        // Misi bersama: satu baris sejarah sahaja, bukan satu baris setiap anak
        $given = [];
        foreach (Missions::given($fid) as $w) {
            $k = $w['scope'] === 'group' ? 'g' . $w['mission_id'] : $w['id'];
            $given[$k] ??= $w + ['names' => []];
            $given[$k]['names'][] = $w['child'];
        }
        return view('parent.missions.index', ['board' => Missions::board($fid), 'given' => $given, 'ideas' => Missions::ideas($fid)]);
    }

    /** Borang baharu: kosong, daripada contoh (?contoh=) atau salinan misi lama (?salin=). */
    public function create(Request $request)
    {
        $fid = Ctx::familyId();
        $from = null;
        if ($request->query('salin')) {
            $from = $this->mission($request->integer('salin'));
            $length = strtotime($from['ends_on']) - strtotime($from['starts_on']);
            $from = ['starts_on' => today_str(), 'ends_on' => date('Y-m-d', strtotime(today_str() . ' 12:00') + $length), 'is_ramadan' => 0] + $from;
            $from['tasks'] = array_map(fn ($t) => ['id' => null] + $t, $from['tasks']);
        } elseif ($request->query('contoh')) {
            $from = Missions::ideas($fid)[$request->query('contoh')] ?? null;
        }
        return $this->form(null, $from);
    }

    public function edit(int $mission)
    {
        $m = $this->mission($mission);
        return $this->form($m, $m);
    }

    private function form(?array $m, ?array $values)
    {
        $fid = Ctx::familyId();
        return view('parent.missions.form', [
            'm' => $m, 'values' => $values ?? [], 'locked' => $m && Missions::locked($m), 'awarded' => $m && Missions::awarded((int) $m['id']),
            'children' => array_values(array_filter(FamilyService::children($fid), fn ($c) => $c['is_active'] || isset($m['members'][$c['id']]))),
            'activities' => Missions::activities($fid), 'ramadan' => Missions::ramadan(),
        ]);
    }

    public function store(Request $request)
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $mission)
    {
        return $this->save($request, $this->mission($mission));
    }

    private function save(Request $request, ?array $m)
    {
        $rules = [
            'title' => 'required|string|max:120', 'icon' => ['nullable', 'string', 'max:16', new Emoji], 'note' => 'nullable|string|max:255',
        ];
        if (!$m || !Missions::locked($m)) {
            $rules += [
                'scope' => ['required', Rule::in(['individual', 'group'])],
                'children' => 'required|array|min:1', 'children.*' => 'integer',
                'starts_on' => 'required|date_format:Y-m-d|after_or_equal:' . min($m['starts_on'] ?? '9999-12-31', date('Y-m-d', strtotime('-31 days'))) . '|before_or_equal:' . date('Y-m-d', strtotime('+18 months')),
                'ends_on' => 'required|date_format:Y-m-d|after_or_equal:starts_on',
                'bonus' => 'nullable|integer|min:0|max:1000', 'is_ramadan' => 'nullable|boolean',
                't' => 'required|array|min:1|max:' . Missions::MAX_TASKS,
                't.*.id' => 'nullable|integer', 't.*.activity_id' => 'nullable|integer',
                't.*.name' => 'nullable|string|max:120', 't.*.icon' => ['nullable', 'string', 'max:16', new Emoji],
                't.*.measure' => ['required', Rule::in(array_keys(Missions::MEASURES))],
                't.*.target' => 'nullable|integer|min:1|max:100000', 't.*.unit' => 'nullable|string|max:30',
            ];
        }
        $d = $request->validate($rules, [
            'children.required' => 'Sila pilih sekurang-kurangnya seorang anak.', 't.required' => 'Misi memerlukan sekurang-kurangnya satu tugasan.',
            'ends_on.after_or_equal' => 'Tarikh akhir mesti sama atau selepas tarikh mula.',
            'starts_on.after_or_equal' => 'Tarikh mula tidak boleh lebih 31 hari yang lalu.',
        ], ['title' => 'nama misi', 'icon' => 'ikon', 'note' => 'pesanan', 'starts_on' => 'tarikh mula', 'ends_on' => 'tarikh akhir', 'bonus' => 'bonus',
            't' => 'tugasan', 't.*.name' => 'nama tugasan', 't.*.icon' => 'ikon tugasan', 't.*.target' => 'sasaran', 't.*.unit' => 'unit']);
        $err = $this->attempt(fn () => Missions::save(Ctx::familyId(), auth()->id(), ['tasks' => $d['t'] ?? []] + $d, $d['children'] ?? [], $m));
        if ($err) {
            return back()->withInput()->with('danger', $err);
        }
        if (!$m && $d['starts_on'] <= today_str()) {
            Notices::children(Ctx::familyId(), $d['children'] ?? [], 'mission');
        }
        return redirect()->route('parent.missions')->with('success', $m ? 'Misi dikemas kini.' : 'Misi dicipta. Ceritakan kepada anak-anak supaya mereka bersemangat!');
    }

    public function stop(int $mission)
    {
        Missions::stop($this->mission($mission));
        return redirect()->route('parent.missions')->with('success', 'Misi dihentikan. Anak yang sudah mencukupkannya masih menunggu pengesahan anda.');
    }

    public function destroy(int $mission)
    {
        $m = $this->mission($mission);
        $err = $this->attempt(fn () => Missions::delete($m));
        return $err ? back()->with('danger', $err) : redirect()->route('parent.missions')->with('success', 'Misi dipadam.');
    }

    /** Kalendar misi seorang anak, dengan pembetulan bagi tugasan khas. */
    public function show(int $mission, int $child)
    {
        $m = $this->mission($mission);
        abort_unless(isset($m['members'][$child]), 404);
        return view('parent.missions.show', ['m' => $m, 'u' => Missions::forChild($m, $child), 'child' => $m['members'][$child],
            'awarded' => Missions::awarded($mission, $child)]);
    }

    public function tick(Request $request, int $mission, int $child)
    {
        $m = $this->mission($mission);
        $d = $request->validate(['task' => 'required|integer', 'date' => 'required|date_format:Y-m-d', 'status' => ['required', Rule::in(['done', 'excused', 'clear'])],
            'qty' => 'nullable|integer|min:1|max:9999'], [], ['date' => 'tarikh', 'qty' => 'jumlah']);
        abort_unless(isset($m['tasks'][(int) $d['task']]), 404);
        $err = $this->attempt(fn () => Missions::tick(Ctx::familyId(), auth()->id(), true, $child, (int) $d['task'], $d['date'], $d['status'], (int) ($d['qty'] ?? 1)));
        $to = redirect()->to(route('parent.missions.show', [$mission, $child]) . '#tugasan-' . (int) $d['task']);
        return $err ? $to->with('danger', $err) : $to->with('success', 'Rekod ' . tarikh($d['date'], false, true) . ' dikemas kini.');
    }

    public function confirm(Request $request, int $mission)
    {
        $d = $request->validate(['child_id' => 'nullable|integer', 'message' => 'nullable|string|max:255'], [], ['message' => 'kata-kata penghargaan']);
        $m = $this->mission($mission);
        $err = $this->attempt(fn () => Missions::confirm(Ctx::familyId(), auth()->id(), $mission, isset($d['child_id']) ? (int) $d['child_id'] : null, $d['message'] ?? null));
        if (!$err) {
            Notices::children(Ctx::familyId(), isset($d['child_id']) ? [$d['child_id']] : array_keys($m['members']), 'mission_done');
        }
        return $err ? back()->with('danger', $err) : redirect()->route('parent.missions')->with('success', 'Misi disahkan. Barakallahu fikum!');
    }

    public function unconfirm(Request $request, int $mission)
    {
        $d = $request->validate(['child_id' => 'nullable|integer']);
        $this->mission($mission);
        $err = $this->attempt(fn () => Missions::unconfirm(Ctx::familyId(), auth()->id(), $mission, isset($d['child_id']) ? (int) $d['child_id'] : null));
        return $err ? back()->with('danger', $err) : back()->with('success', 'Pengesahan dibatalkan dan bonusnya ditarik balik. Misi kembali ke senarai menunggu.');
    }
}
