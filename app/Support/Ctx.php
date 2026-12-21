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
        return Auth::check() ? session('role') : null;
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
