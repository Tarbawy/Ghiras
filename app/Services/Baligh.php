<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Hijri;
use App\Support\Sql as DB;
use Illuminate\Validation\ValidationException;

/**
 * Tarikh baligh: peribadi, hanya untuk anak itu sendiri dan ibu bapanya.
 * Hanya tarikh disimpan; tanda baligh sengaja tidak ditanya.
 */
final class Baligh
{
    /** Umur minimum mungkin baligh dan had umur baligh (tahun Hijrah, mazhab Syafii). */
    public const MIN_YEARS = 9;
    public const FULL_YEARS = 15;
    /** Umur minimum haid ialah anggaran: kurang daripada 9 tahun dengan beza di bawah 16 hari masih diterima. */
    private const TOLERANCE_DAYS = 15;

    /** @return array{date:string,adj:int}|null */
    public static function get(int $childId): ?array
    {
        $r = DB::one('SELECT baligh_date, baligh_hijri_adj FROM child_profiles WHERE user_id = ?', [$childId]);
        return $r && $r['baligh_date'] ? ['date' => $r['baligh_date'], 'adj' => (int) $r['baligh_hijri_adj']] : null;
    }

    /** Bahagian ini muncul untuk anak hanya apabila sesuai dengan umurnya. */
    public static function relevant(array $child): bool
    {
        return ($child['birth_date'] && self::earliest($child) <= today_str()) || self::get((int) $child['id']) !== null;
    }

    private static function earliest(array $child): string
    {
        $nine = Hijri::anniversary($child['birth_date'], (int) $child['birth_hijri_adj'], self::MIN_YEARS);
        return date('Y-m-d', strtotime($nine . ' -' . self::TOLERANCE_DAYS . ' days'));
    }

    public static function fullAgeDate(array $child): ?string
    {
        return $child['birth_date'] ? Hijri::anniversary($child['birth_date'], (int) $child['birth_hijri_adj'], self::FULL_YEARS) : null;
    }

    /** Terima tarikh Masihi atau Hijrah; simpan sebagai tarikh Masihi dengan pelarasan. */
    public static function save(array $child, array $in): void
    {
        $adj = (int) ($in['adj'] ?? 0);
        if ($in['calendar'] === 'hijri') {
            [$y, $m, $d] = [(int) ($in['hy'] ?? 0), (int) ($in['hm'] ?? 0), (int) ($in['hd'] ?? 0)];
            if (!Hijri::valid($y, $m, $d)) {
                throw ValidationException::withMessages(['hd' => 'Tarikh Hijrah itu tidak sah. Semak hari, bulan dan tahun.']);
            }
            $date = Hijri::toGregorian($y, $m, $d, $adj);
        } else {
            $date = (string) ($in['date'] ?? '');
            if (!valid_date($date)) {
                throw ValidationException::withMessages(['date' => 'Isi tarikh baligh.']);
            }
        }
        $error = match (true) {
            $date > today_str() => 'Tarikh baligh tidak boleh selepas hari ini.',
            $child['birth_date'] && $date < self::earliest($child) => 'Tarikh itu sebelum umur 9 tahun Hijrah, umur paling awal yang mungkin baligh. Semak semula tarikh ini dan tarikh lahir.',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['date' => $error]);
        }
        DB::update('child_profiles', ['baligh_date' => $date, 'baligh_hijri_adj' => $adj], 'user_id = :id', ['id' => $child['id']]);
    }

    public static function clear(int $childId): void
    {
        DB::update('child_profiles', ['baligh_date' => null, 'baligh_hijri_adj' => 0], 'user_id = :id', ['id' => $childId]);
    }
}
