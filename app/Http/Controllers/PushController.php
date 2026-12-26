<?php

namespace App\Http\Controllers;

use App\Services\Notices;
use App\Services\Push;
use App\Support\Ctx;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Langganan notifikasi pada peranti ini, untuk ibu bapa dan anak. Sentiasa untuk pengguna yang log masuk sendiri. */
class PushController extends Controller
{
    public function key(): JsonResponse
    {
        abort_unless(Ctx::familyId(), 403);
        return response()->json(['key' => Push::publicKey()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(Ctx::familyId(), 403);
        $d = $request->validate(['endpoint' => 'required|string|max:1000', 'p256dh' => 'required|string|max:120', 'auth' => 'required|string|max:40']);
        try {
            Push::subscribe(Ctx::familyId(), (int) auth()->id(), $d['endpoint'], $d['p256dh'], $d['auth']);
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        Push::unsubscribe((int) auth()->id(), $request->validate(['endpoint' => 'required|string|max:1000'])['endpoint']);
        return response()->json(['ok' => true]);
    }

    public function test(Request $request): JsonResponse
    {
        $ok = Notices::test((int) auth()->id(), $request->validate(['endpoint' => 'required|string|max:1000'])['endpoint'], Ctx::isChild());
        return response()->json(['ok' => $ok, 'error' => $ok ? null : 'Notifikasi tidak dapat dihantar. Matikan dan hidupkan semula, kemudian cuba lagi.'], $ok ? 200 : 502);
    }
}
