<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Auth;

/**
 * Pengguna sistem: pentadbir, ibu bapa (e-mel + kata laluan) atau anak (nama pengguna + PIN).
 * Peranan dalam keluarga disimpan dalam family_members.
 */
class User extends Authenticatable
{
    protected $fillable = ['name', 'email', 'username', 'password', 'pin_hash', 'system_role', 'avatar', 'locale', 'is_active'];

    protected $hidden = ['password', 'pin_hash', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->system_role === 'admin';
    }

    /**
     * Pengguna yang sedang log masuk menukar kata laluannya sendiri. Peranti lain dilog keluar
     * (AuthenticateSession membandingkan kata laluan); peranti ini kekal log masuk.
     */
    public function changePassword(string $password): void
    {
        $this->forceFill(['password' => $password, 'must_change_password' => false])->save();
        Auth::login($this, request()->cookies->has(Auth::guard()->getRecallerName()));
    }
}
