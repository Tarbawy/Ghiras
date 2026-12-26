<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Sql as DB;
use Illuminate\Support\Facades\Hash;

final class FamilyService
{
    /** Kod keluarga tanpa aksara mengelirukan (0/O, 1/I/L). */
    public static function generateCode(): string
    {
        $chars = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $chars[random_int(0, strlen($chars) - 1)];
            }
        } while (DB::value('SELECT id FROM families WHERE code = ?', [$code]));
        return $code;
    }

    /**
     * Cipta keluarga baharu beserta akaun ibu/bapa pertama, dan salin templat domain & amalan.
     * @return array{family_id:int,user_id:int}
     */
    public static function create(string $familyName, string $parentName, string $email, string $password, string $relation): array
    {
        return DB::transaction(function () use ($familyName, $parentName, $email, $password, $relation) {
            $fid = DB::insert('families', ['name' => $familyName, 'code' => self::generateCode()]);
            $uid = DB::insert('users', [
                'name' => $parentName,
                'email' => mb_strtolower($email),
                'password' => Hash::make($password),
                'avatar' => $relation === 'ibu' ? '🧕' : '🧔',
            ]);
            DB::insert('family_members', ['family_id' => $fid, 'user_id' => $uid, 'role' => 'parent', 'relation' => $relation]);
            self::copyTemplates($fid);
            return ['family_id' => $fid, 'user_id' => $uid];
        });
    }

    /** Cipta keluarga baharu dengan pengguna sedia ada (cth. pentadbir) sebagai ibu/bapa. */
    public static function createForUser(string $familyName, int $userId, string $relation): int
    {
        return DB::transaction(function () use ($familyName, $userId, $relation) {
            $fid = DB::insert('families', ['name' => $familyName, 'code' => self::generateCode()]);
            DB::insert('family_members', ['family_id' => $fid, 'user_id' => $userId, 'role' => 'parent', 'relation' => $relation]);
            self::copyTemplates($fid);
            return $fid;
        });
    }

    /** Keluarga pertama yang aktif di mana pengguna ini ialah ibu/bapa. */
    public static function parentFamilyOf(int $userId): ?int
    {
        $id = DB::value(
            "SELECT fm.family_id FROM family_members fm JOIN families f ON f.id = fm.family_id
             WHERE fm.user_id = ? AND fm.role = 'parent' AND f.is_active = 1 ORDER BY fm.id LIMIT 1",
            [$userId]
        );
        return $id ? (int) $id : null;
    }

    public static function copyTemplates(int $fid): void
    {
        $map = [];
        foreach (DB::all('SELECT * FROM domains WHERE family_id IS NULL ORDER BY sort_order') as $d) {
            $map[$d['id']] = DB::insert('domains', [
                'family_id' => $fid, 'code' => $d['code'], 'name' => $d['name'], 'icon' => $d['icon'],
                'color' => $d['color'], 'weight' => $d['weight'], 'sort_order' => $d['sort_order'],
            ]);
        }
        foreach (DB::all('SELECT * FROM activities WHERE family_id IS NULL AND is_active = 1 ORDER BY sort_order') as $a) {
            if (!isset($map[$a['domain_id']])) {
                continue;
            }
            DB::insert('activities', [
                'family_id' => $fid, 'domain_id' => $map[$a['domain_id']], 'name' => $a['name'], 'icon' => $a['icon'],
                'description' => $a['description'], 'kind' => $a['kind'], 'points' => $a['points'],
                'unit_label' => $a['unit_label'], 'per_unit' => $a['per_unit'], 'verification' => $a['verification'],
                'form_type' => $a['form_type'], 'details_required' => $a['details_required'], 'photo_mode' => $a['photo_mode'],
                'sort_order' => $a['sort_order'],
            ]);
        }
    }

    public static function children(int $fid): array
    {
        return DB::all(
            'SELECT u.id, u.name, u.username, u.avatar, u.is_active, cp.birth_date, cp.birth_hijri_adj, cp.gender, cp.daily_note, cp.quran_limit
             FROM family_members fm
             JOIN users u ON u.id = fm.user_id
             JOIN child_profiles cp ON cp.user_id = u.id
             WHERE fm.family_id = ? AND fm.role = "child"
             ORDER BY cp.sort_order, cp.birth_date, u.id',
            [$fid]
        );
    }

    public static function parents(int $fid): array
    {
        return DB::all(
            'SELECT u.id, u.name, u.email, u.avatar, u.pin_hash IS NOT NULL AS has_pin, fm.relation
             FROM family_members fm JOIN users u ON u.id = fm.user_id
             WHERE fm.family_id = ? AND fm.role = "parent" AND u.is_active = 1 ORDER BY fm.id',
            [$fid]
        );
    }

    /** Dapatkan anak milik keluarga ini sahaja (pengasingan data). */
    public static function child(int $fid, int $childId): ?array
    {
        return DB::one(
            'SELECT u.*, cp.birth_date, cp.birth_hijri_adj, cp.gender, cp.daily_note, cp.sort_order, cp.quran_limit
             FROM family_members fm
             JOIN users u ON u.id = fm.user_id
             JOIN child_profiles cp ON cp.user_id = u.id
             WHERE fm.family_id = ? AND fm.role = "child" AND u.id = ?',
            [$fid, $childId]
        );
    }

    public static function domains(int $fid): array
    {
        return DB::all('SELECT * FROM domains WHERE family_id = ? ORDER BY sort_order, id', [$fid]);
    }

    public static function activity(int $fid, int $id): ?array
    {
        return DB::one('SELECT * FROM activities WHERE family_id = ? AND id = ?', [$fid, $id]);
    }
}
