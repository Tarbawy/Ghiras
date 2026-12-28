<?php

namespace App\Http\Middleware;

use App\Services\FamilyService;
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
        // Kata laluan sementara daripada pentadbir mesti ditukar sebelum mana-mana halaman dibuka
        if ($user->must_change_password) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'error' => 'Tukar kata laluan sementara anda dahulu.'], 403)
                : redirect()->route('password.change');
        }
        if ($role === 'child' && Ctx::isParent() && session()->has('view_child')) {
            $child = FamilyService::child($fid, (int) session('view_child'));
            if ($child) {
                return $this->viewAsChild($request, $next, $child);
            }
            session()->forget('view_child');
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

    /** Ibu bapa melihat paparan anak: baca sahaja, jadi setiap permintaan yang mengubah data ditolak di sini. */
    private function viewAsChild(Request $request, Closure $next, array $child): Response
    {
        if (!$request->isMethodSafe()) {
            $msg = 'Ini mod lihat sahaja. Untuk mengubah rekod, kembali ke akaun ibu bapa.';
            return $request->expectsJson() ? response()->json(['ok' => false, 'error' => $msg], 403)
                : redirect()->route('child.home')->with('warning', $msg);
        }
        $request->attributes->set('viewing_child', $child);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
