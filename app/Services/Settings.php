<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Sql as DB;

final class Settings
{
    /** Nilai lalai tetapan keluarga. */
    public const FAMILY_DEFAULTS = [
        'deductions_enabled' => '0',   // potongan mata (pilihan ibu bapa)
        'streak_threshold'   => '80',  // % pencapaian harian minimum untuk dikira konsisten
        'daily_bonus'        => '20',  // bonus semua amalan sasaran selesai
        'streak7_bonus'      => '50',  // konsisten 7 hari
        'streak30_bonus'     => '200', // konsisten 30 hari
        'backfill_days'      => '1',   // berapa hari ke belakang anak boleh merekod
        'muhasabah_reminder' => '1',
        'remind_child'       => '1',   // peringatan malam kepada anak yang belum menanda amalan
        'remind_child_at'    => '20:30',
        'remind_parent'      => '1',   // ringkasan malam kepada ibu bapa jika ada yang menunggu
        'remind_parent_at'   => '21:30',
        'quran_audio_days'   => '30',  // rakaman bacaan al-Quran dipadam selepas disemak; 0 = jangan padam
        'games_on'           => '1',   // 0 = ibu bapa menutup semua permainan dalam kedai (Games) buat sementara
        'party_on'           => '1',   // permainan bersama adik-beradik (Together)
        'party_from'         => '08:00',
        'party_until'        => '21:00',
        'party_cap'          => '20',  // GP paling banyak sehari daripada permainan bersama bagi setiap anak; 0 = tiada GP
        'party_team'         => '12',  // GP setiap anak apabila misi bersama berjaya
        'party_win'          => '8',   // GP pemenang perlawanan
        'party_join'         => '3',   // GP anak yang menyertai dengan bersungguh-sungguh
        'party_closed'       => '',    // kod permainan bersama yang ditutup untuk anak, dipisahkan koma
        'quiz_sirah_off'     => '',    // kod soalan sirah yang ditutup, dipisahkan koma
    ];

    private static array $cache = [];

    public static function flush(): void
    {
        self::$cache = [];
    }

    /** Pendaftaran keluarga baharu dibuka hanya jika dibenarkan oleh .env DAN tetapan pentadbir. */
    public static function registrationOpen(): bool
    {
        return (bool) config('ghiras.allow_registration') && self::get(null, 'allow_registration', '1') === '1';
    }

    public static function get(?int $familyId, string $key, ?string $default = null): ?string
    {
        $ck = ($familyId ?? 0) . ':' . $key;
        if (!array_key_exists($ck, self::$cache)) {
            $v = $familyId === null
                ? DB::value('SELECT svalue FROM settings WHERE family_id IS NULL AND skey = ?', [$key])
                : DB::value('SELECT svalue FROM settings WHERE family_id = ? AND skey = ?', [$familyId, $key]);
            self::$cache[$ck] = $v;
        }
        return self::$cache[$ck] ?? $default ?? (self::FAMILY_DEFAULTS[$key] ?? null);
    }

    public static function int(?int $familyId, string $key): int
    {
        return (int) self::get($familyId, $key);
    }

    public static function set(?int $familyId, string $key, string $value): void
    {
        if ($familyId === null) {
            $exists = DB::value('SELECT id FROM settings WHERE family_id IS NULL AND skey = ?', [$key]);
            if ($exists) {
                DB::run('UPDATE settings SET svalue = ? WHERE id = ?', [$value, $exists]);
            } else {
                DB::insert('settings', ['family_id' => null, 'skey' => $key, 'svalue' => $value]);
            }
        } else {
            DB::run(
                'INSERT INTO settings (family_id, skey, svalue) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)',
                [$familyId, $key, $value]
            );
        }
        self::$cache[($familyId ?? 0) . ':' . $key] = $value;
    }
}
