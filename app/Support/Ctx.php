<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;

/** Konteks sesi semasa: keluarga dan peranan pengguna. */
final class Ctx
{
    public static function familyId(): ?int
    {
        $f = session('fid');
        return Auth::check() && $f ? (int) $f : null;
    }

    public static function role(): ?string
    {
        if (self::viewing()) {
            return 'child';
        }
        return Auth::check() ? session('role') : null;
    }

    /**
     * Mod lihat sahaja: anak yang paparannya sedang dilihat oleh ibu bapa dalam permintaan ini.
     * Ditetapkan oleh EnsureRole pada laluan anak sahaja, selepas keluarga dan peranan disemak.
     */
    public static function viewing(): ?array
    {
        return request()->attributes->get('viewing_child');
    }

    /** Id anak pada halaman anak: anak yang log masuk, atau anak yang dilihat oleh ibu bapa. */
    public static function actorId(): int
    {
        return (int) (self::viewing()['id'] ?? Auth::id());
    }

    public static function isParent(): bool
    {
        return self::role() === 'parent' && self::familyId() !== null;
    }

    public static function isChild(): bool
    {
        return self::role() === 'child' && self::familyId() !== null;
    }

    public static function isAdmin(): bool
    {
        return Auth::user()?->system_role === 'admin';
    }

    public static function home(): string
    {
        return match (true) {
            self::isChild() => route('child.home'),
            self::isParent() => route('parent.home'),
            self::isAdmin() => route('admin.home'),
            default => route('login'),
        };
    }

    public static function family(): ?object
    {
        static $cache = [];
        $id = self::familyId();
        if (!$id) {
            return null;
        }
        return $cache[$id] ??= \Illuminate\Support\Facades\DB::table('families')->find($id);
    }
}
