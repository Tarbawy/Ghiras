<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\FamilyService;
use App\Services\Messages;
use App\Services\Muhasabah;
use App\Services\Notices;
use App\Support\Audit;
use App\Support\Ctx;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Pesanan kepada anak dan balasan muhasabah. Isinya tidak direkod dalam log audit. */
class MessageController extends Controller
{
    public function index(Request $request)
    {
        $fid = Ctx::familyId();
        $kids = array_filter(FamilyService::children($fid), fn ($c) => $c['is_active']);
        $only = in_array($request->integer('anak'), array_map('intval', array_column($kids, 'id')), true) ? $request->integer('anak') : null;
        return view('parent.messages', ['kids' => $kids, 'only' => $only, 'items' => Messages::sent($fid, $only)]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['children' => 'required|array', 'children.*' => 'integer', 'kind' => ['required', Rule::in(array_keys(Messages::KINDS))],
            'body' => 'required|string|max:800'], ['children.required' => 'Pilih sekurang-kurangnya seorang anak.'], ['body' => 'pesanan', 'kind' => 'jenis pesanan']);
        try {
            $n = Messages::send(Ctx::familyId(), auth()->id(), array_map('intval', $d['children']), $d['kind'], $d['body']);
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->withInput()->with('danger', $e->getMessage());
        }
        Notices::children(Ctx::familyId(), $d['children'], 'message');
        Audit::log('message.send', null, null, ['children' => $n]);
        return redirect()->route('parent.messages')->with('success', $n > 1 ? "Pesanan dihantar kepada $n orang anak." : 'Pesanan dihantar. Anak akan melihatnya dalam app.');
    }

    public function destroy(int $message)
    {
        abort_unless(Messages::delete(Ctx::familyId(), $message), 404);
        Audit::log('message.delete', 'message', $message);
        return back()->with('success', 'Pesanan dipadam.');
    }

    public function reflections(int $child)
    {
        $c = FamilyService::child(Ctx::familyId(), $child);
        abort_unless($c, 404);
        return view('parent.children.reflections', ['child' => $c, 'items' => Muhasabah::shared(Ctx::familyId(), $child)]);
    }

    public function reply(Request $request, int $child, int $reflection)
    {
        $d = $request->validate(['reply' => 'required|string|max:500'], [], ['reply' => 'balasan']);
        abort_unless(Muhasabah::reply(Ctx::familyId(), auth()->id(), $child, $reflection, $d['reply']), 404);
        Notices::children(Ctx::familyId(), [$child], 'reply');
        return back()->with('success', 'Balasan dihantar. Anak akan melihatnya dalam app.');
    }
}
