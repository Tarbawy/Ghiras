<?php

namespace App\Http\Middleware;

use App\Support\Ctx;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Pastikan pengguna mempunyai peranan yang betul: parent | child | admin. */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        if (!Auth::check()) {
            return redirect()->route('login');
        }
        $user = Auth::user();
        // Akaun atau keluarga dinyahaktifkan → log keluar
        $fid = Ctx::familyId();
        if (!$user->is_active || ($fid && !DB::table('families')->where('id', $fid)->value('is_active'))) {
            Auth::logout();
            $request->session()->invalidate();
            return redirect()->route('login')->with('danger', 'Akaun tidak aktif.');
        }
        $ok = match ($role) {
            'parent' => Ctx::isParent(),
            'child' => Ctx::isChild(),
            'admin' => Ctx::isAdmin(),
            default => false,
        };
        if (!$ok) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'error' => 'Akses ditolak.'], 403);
            }
            // App Ghiras Anak: kekal dalam skop /anak/ supaya anak boleh memilih profilnya
            if ($role === 'child') {
                return redirect()->route('kids.entry');
            }
            return redirect(Ctx::home());
        }
        return $next($request);
    }
}
