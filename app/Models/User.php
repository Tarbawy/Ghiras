<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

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
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->system_role === 'admin';
    }
}
