<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Rules\Emoji;
use App\Services\FamilyService;
use App\Services\Games;
use App\Services\Notices;
use App\Services\Progress;
use App\Services\Rewards;
use App\Services\Shop;
use App\Support\Ctx;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Kedai ganjaran: urus ganjaran yang ditebus dengan GP dan jawab permohonan anak. */
class ShopController extends Controller
{
    public function index()
    {
        $fid = Ctx::familyId();
        $requests = Shop::requests($fid);
        $pick = fn (string ...$s) => array_values(array_filter($requests, fn ($r) => in_array($r['state'], $s, true)));
        $pending = $pick('pending');
        $gp = [];
        foreach ($pending as $r) {
            $gp[$r['child_id']] ??= Progress::totals((int) $r['child_id'])['gp'];
        }
        return view('parent.shop.index', [
            'items' => Shop::items($fid), 'pending' => $pending, 'gp' => $gp, 'owed' => $pick('approved'),
            'history' => $pick('given', 'rejected', 'cancelled'),
            'gamesOn' => Games::settings($fid)['on'],
            'names' => array_column(FamilyService::children($fid), 'name', 'id'),
        ]);
    }

    public function create()
    {
        return $this->form(null);
    }

    public function edit(int $item)
    {
        return $this->form($this->item($item));
    }

    private function form(?array $i)
    {
        $fid = Ctx::familyId();
        $average = Rewards::weeklyAverage($fid);
        return view('parent.shop.form', [
            'i' => $i, 'average' => $average, 'ideas' => Shop::ideas($average),
            'children' => array_values(array_filter(FamilyService::children($fid), fn ($c) => $c['is_active'] || in_array((int) $c['id'], $i['children'] ?? [], true))),
        ]);
    }

    private function item(int $id): array
    {
        return Shop::item(Ctx::familyId(), $id) ?? abort(404);
    }

    public function store(Request $request)
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $item)
    {
        return $this->save($request, $this->item($item));
    }

    private function save(Request $request, ?array $i)
    {
        $d = $request->validate([
            'name' => 'required|string|max:120',
            'icon' => ['nullable', 'string', 'max:16', new Emoji],
            'note' => 'nullable|string|max:255',
            'price' => 'required|integer|min:1|max:100000',
            'limit_per' => ['nullable', Rule::in(array_keys(Shop::LIMITS))],
            'children' => 'required|array|min:1', 'children.*' => 'integer',
        ], ['children.required' => 'Sila pilih sekurang-kurangnya seorang anak.'],
            ['name' => 'nama ganjaran', 'icon' => 'ikon', 'note' => 'penerangan', 'price' => 'harga GP', 'limit_per' => 'had', 'children' => 'anak']);
        return $this->attempt(function () use ($d, $i) {
            Shop::save(Ctx::familyId(), auth()->id(), $d, $d['children'], $i);
            return $i ? 'Ganjaran dikemas kini. Permohonan yang sedang menunggu kekal dengan harga asal.' : 'Ganjaran ditambah ke dalam kedai.';
        });
    }

    public function toggle(int $item)
    {
        $i = $this->item($item);
        return $this->attempt(fn () => Shop::toggle($i) ? 'Ganjaran dipaparkan semula di kedai.' : 'Ganjaran disembunyikan daripada kedai anak.');
    }

    public function destroy(int $item)
    {
        $i = $this->item($item);
        return $this->attempt(function () use ($i) {
            Shop::delete($i);
            return 'Ganjaran dipadam.';
        });
    }

    public function decide(Request $request, int $req)
    {
        $d = $request->validate(['action' => ['required', Rule::in(['approve', 'reject'])], 'message' => 'nullable|string|max:255'], [], ['message' => 'pesanan']);
        return $this->attempt(function () use ($d, $req) {
            $ok = $d['action'] === 'approve';
            $r = Shop::decide(Ctx::familyId(), auth()->id(), $req, $ok, $d['message'] ?? null);
            Notices::children(Ctx::familyId(), [$r['child_id']], 'shop');
            return $ok ? num($r['price']) . ' GP ditolak. Tandakan setelah ganjaran diserahkan kepada anak.' : 'Pesanan dihantar kepada anak. Tiada GP ditolak.';
        });
    }

    public function give(int $req)
    {
        return $this->attempt(function () use ($req) {
            Shop::give(Ctx::familyId(), $req);
            return 'Ganjaran ditanda telah diserahkan. Barakallahu fikum!';
        });
    }

    public function refund(int $req)
    {
        return $this->attempt(fn () => 'Tebusan dibatalkan. ' . num(Shop::refund(Ctx::familyId(), auth()->id(), $req)['price']) . ' GP dikembalikan kepada anak.');
    }

    /** Jalankan tindakan yang memulangkan mesej kejayaan; ralat domain dipaparkan kepada ibu bapa. */
    private function attempt(Closure $fn)
    {
        try {
            return redirect()->route('parent.shop')->with('success', $fn());
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->withInput()->with('danger', $e->getMessage());
        }
    }
}
