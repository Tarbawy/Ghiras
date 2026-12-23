<?php

namespace App\Http\Controllers;

use App\Services\Baligh;
use App\Services\FamilyService;
use App\Services\Growth;
use App\Support\Audit;
use App\Support\Ctx;
use App\Support\Sql;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Jejak Tumbesaran untuk anak (dirinya sendiri) dan ibu bapa (anak dalam keluarganya).
 * Laluan ibu bapa membawa {child}; laluan anak tidak, jadi anak sentiasa merujuk dirinya sendiri.
 */
class GrowthController extends Controller
{
    private function child(Request $request): array
    {
        $id = Ctx::isParent() ? (int) $request->route('child') : (int) auth()->id();
        $c = FamilyService::child(Ctx::familyId(), $id);
        abort_unless($c, 404);
        return $c;
    }

    private function url(array $c, string $name, array $params = []): string
    {
        return Ctx::isParent() ? route("parent.children.$name", ['child' => $c['id']] + $params) : route("child.$name", $params);
    }

    public function index(Request $request)
    {
        $c = $this->child($request);
        $parent = Ctx::isParent();
        $records = Growth::records((int) $c['id']);
        $edit = $request->integer('ubah') ? Growth::find(Ctx::familyId(), (int) $c['id'], $request->integer('ubah')) : null;
        if ($edit && !Growth::canEdit($edit, (int) auth()->id(), $parent)) {
            $edit = null;
        }
        return view($parent ? 'parent.children.growth' : 'child.growth', [
            'c' => $c, 'records' => $records, 'edit' => $edit, 'isParent' => $parent,
            'ages' => Growth::ages($c), 'showPrivate' => $parent || Baligh::relevant($c),
            'analysis' => $parent ? Growth::analysis($c, $records) : null,
            'url' => fn (string $name, array $p = []) => $this->url($c, $name, $p),
        ]);
    }

    public function store(Request $request)
    {
        $c = $this->child($request);
        $fields = Growth::NUMBERS + Growth::TEXTS;
        // Terima "132,5" seperti "132.5"
        $request->merge(array_map(fn ($v) => is_string($v) ? str_replace(',', '.', trim($v)) : $v, $request->only(array_keys(Growth::NUMBERS))));
        $rules = ['record_id' => 'nullable|integer', 'note' => 'nullable|string|max:255',
            'measured_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', ...($c['birth_date'] ? ['after_or_equal:' . $c['birth_date']] : [])]];
        foreach (Growth::NUMBERS as $k => [, , $min, $max]) {
            $rules[$k] = "nullable|numeric|between:$min,$max";
        }
        foreach (Growth::TEXTS as $k => [, , $max]) {
            $rules[$k] = "nullable|string|max:$max";
        }
        $d = $request->validate($rules, ['measured_on.before_or_equal' => 'Tarikh ukuran tidak boleh selepas hari ini.', 'measured_on.after_or_equal' => 'Tarikh ukuran tidak boleh sebelum tarikh lahir.'],
            array_map(fn ($f) => mb_strtolower($f[0]), $fields) + ['measured_on' => 'tarikh ukuran', 'note' => 'catatan']);
        $id = isset($d['record_id']) ? (int) $d['record_id'] : null;
        unset($d['record_id']);
        try {
            Growth::save(Ctx::familyId(), (int) $c['id'], (int) auth()->id(), Ctx::isParent(), $d, $id);
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->withInput()->with('danger', $e->getMessage());
        }
        return redirect()->to($this->url($c, 'growth'))->with('success', $id ? 'Ukuran dibetulkan.' : 'Ukuran direkodkan. Alhamdulillah!');
    }

    public function destroy(Request $request)
    {
        $c = $this->child($request);
        $r = Growth::find(Ctx::familyId(), (int) $c['id'], (int) $request->route('record'));
        abort_unless($r && Growth::canEdit($r, (int) auth()->id(), Ctx::isParent()), 404);
        Sql::run('DELETE FROM child_measurements WHERE id = ?', [$r['id']]);
        Audit::log('growth.delete', 'child_measurement', (int) $r['id']);
        return redirect()->to($this->url($c, 'growth'))->with('success', 'Rekod ukuran dipadam.');
    }

    public function baligh(Request $request)
    {
        $c = $this->child($request);
        abort_unless(Ctx::isParent() || Baligh::relevant($c), 404);
        $b = Baligh::get((int) $c['id']);
        return view('growth.baligh', ['c' => $c, 'b' => $b, 'isParent' => Ctx::isParent(), 'full' => Baligh::fullAgeDate($c),
            'ages' => $b ? Growth::ages($c, $b['date']) : null, 'url' => fn (string $name, array $p = []) => $this->url($c, $name, $p)]);
    }

    public function saveBaligh(Request $request)
    {
        $c = $this->child($request);
        abort_unless(Ctx::isParent() || Baligh::relevant($c), 404);
        $d = $request->validate(['calendar' => ['required', Rule::in(['masihi', 'hijri'])], 'date' => 'nullable|date_format:Y-m-d',
            'hd' => 'nullable|integer', 'hm' => 'nullable|integer', 'hy' => 'nullable|integer', 'adj' => ['nullable', Rule::in(['-1', '0', '1'])]]);
        Baligh::save($c, $d);
        Audit::log('growth.private_save', 'user', (int) $c['id']);
        return redirect()->to($this->url($c, 'baligh'))->with('success', 'Tarikh disimpan.');
    }

    public function clearBaligh(Request $request)
    {
        $c = $this->child($request);
        Baligh::clear((int) $c['id']);
        Audit::log('growth.private_clear', 'user', (int) $c['id']);
        return redirect()->to($this->url($c, Ctx::isParent() || Baligh::relevant($c) ? 'baligh' : 'growth'))->with('success', 'Tarikh dipadam.');
    }
}
