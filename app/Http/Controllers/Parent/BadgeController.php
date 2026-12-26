<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Rules\Emoji;
use App\Services\Badges;
use App\Services\FamilyService;
use App\Services\Notices;
use App\Support\Ctx;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Lencana sahsiah, lencana ciptaan keluarga dan lencana automatik. */
class BadgeController extends Controller
{
    private function children(): array
    {
        return array_values(array_filter(FamilyService::children(Ctx::familyId()), fn ($c) => $c['is_active']));
    }

    public function index()
    {
        $fid = Ctx::familyId();
        $children = $this->children();
        foreach ($children as $c) {
            Badges::sync($fid, (int) $c['id']);
        }
        return view('parent.badges.index', ['children' => $children, 'owned' => Badges::owned($fid)]);
    }

    public function create(Request $request)
    {
        $fid = Ctx::familyId();
        return view('parent.badges.give', ['children' => $this->children(), 'badges' => Badges::givable($fid), 'pick' => (int) $request->query('anak')]);
    }

    public function give(Request $request)
    {
        $d = $request->validate(['children' => 'required|array|min:1', 'children.*' => 'integer', 'code' => 'required|string|max:32', 'note' => 'required|string|max:255'],
            ['children.required' => 'Sila pilih sekurang-kurangnya seorang anak.', 'code.required' => 'Sila pilih satu lencana.'], ['note' => 'cerita']);
        try {
            Badges::give(Ctx::familyId(), auth()->id(), $d['children'], $d['code'], $d['note']);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('danger', $e->getMessage());
        }
        Notices::children(Ctx::familyId(), $d['children'], 'badge');
        return redirect()->route('parent.badges')->with('success', 'Lencana diberi. Ceritakan kepada anak kebaikan yang anda lihat!');
    }

    public function show(int $child, string $code)
    {
        $c = FamilyService::child(Ctx::familyId(), $child);
        $b = $c ? Badges::forChild(Ctx::familyId(), $child)[$code] ?? null : null;
        abort_unless($b, 404);
        return view('parent.badges.show', ['child' => $c, 'b' => $b]);
    }

    public function change(Request $request, int $child, string $code)
    {
        $d = $request->validate(['action' => ['required', Rule::in(['up', 'dim', 'revive'])], 'note' => 'required|string|max:255'], [], ['note' => 'cerita atau sebab']);
        try {
            Badges::change(Ctx::familyId(), auth()->id(), $child, $code, $d['action'], $d['note']);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('danger', $e->getMessage());
        }
        if ($d['action'] !== 'dim') {
            Notices::children(Ctx::familyId(), [$child], 'badge');
        }
        return redirect()->route('parent.badges.show', [$child, $code])->with('success', match ($d['action']) {
            'up' => 'Lencana naik tahap. Barakallahu fih!',
            'dim' => 'Lencana kini malap. Bimbing anak supaya ia bersinar semula.',
            'revive' => 'Alhamdulillah, lencana bersinar semula!',
        });
    }

    public function undo(Request $request, int $child, string $code)
    {
        $d = $request->validate(['event' => 'required|integer']);
        try {
            $still = Badges::undo(Ctx::familyId(), $child, $code, (int) $d['event']);
        } catch (RuntimeException $e) {
            return back()->with('danger', $e->getMessage());
        }
        return ($still ? redirect()->route('parent.badges.show', [$child, $code]) : redirect()->route('parent.badges'))
            ->with('success', $still ? 'Langkah terakhir dibatalkan.' : 'Pemberian lencana dibatalkan.');
    }

    public function custom(?int $badge = null)
    {
        $list = Badges::custom(Ctx::familyId());
        $edit = $badge ? collect($list)->firstWhere('id', $badge) : null;
        abort_if($badge && !$edit, 404);
        return view('parent.badges.custom', ['list' => $list, 'edit' => $edit]);
    }

    public function saveCustom(Request $request, ?int $badge = null)
    {
        $d = $request->validate(['icon' => ['required', 'string', 'max:16', new Emoji], 'name' => 'required|string|max:60', 'description' => 'nullable|string|max:190'],
            [], ['icon' => 'ikon', 'name' => 'nama lencana', 'description' => 'maksud']);
        return $this->attempt(fn () => Badges::saveCustom(Ctx::familyId(), auth()->id(), $d, $badge), 'Lencana disimpan.');
    }

    public function removeCustom(int $badge)
    {
        return $this->attempt(fn () => Badges::removeCustom(Ctx::familyId(), $badge),
            fn ($deleted) => $deleted ? 'Lencana dipadam.' : 'Lencana disembunyikan daripada pilihan. Anak yang telah menerimanya masih memilikinya.');
    }

    public function restoreCustom(int $badge)
    {
        return $this->attempt(fn () => Badges::restoreCustom(Ctx::familyId(), $badge), 'Lencana boleh diberi semula.');
    }

    private function attempt(callable $fn, string|callable $message)
    {
        try {
            $r = $fn();
        } catch (RuntimeException $e) {
            return redirect()->route('parent.badges.custom')->with('danger', $e->getMessage());
        }
        return redirect()->route('parent.badges.custom')->with('success', is_string($message) ? $message : $message($r));
    }
}
