<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Templat sistem (family_id NULL) yang disalin kepada setiap keluarga baharu. */
class TemplateSeeder extends Seeder
{
    public const DOMAINS = [
        // code, name, icon, color, weight
        ['ibadah', 'Ibadah', '🕌', '#059669', 25],
        ['quran', 'Al-Quran', '📖', '#0d9488', 15],
        ['akhlak', 'Akhlak dan Adab', '🤝', '#f59e0b', 15],
        ['ilmu', 'Ilmu dan Pembelajaran', '📚', '#3b82f6', 15],
        ['tanggungjawab', 'Tanggungjawab', '🏠', '#8b5cf6', 10],
        ['kebersihan', 'Kebersihan dan Pengurusan Diri', '🧹', '#06b6d4', 5],
        ['kesihatan', 'Kesihatan dan Fizikal', '🏃', '#ef4444', 5],
        ['kebajikan', 'Kebajikan dan Sosial', '❤️', '#ec4899', 5],
        ['digital', 'Disiplin Digital', '📱', '#64748b', 5],
    ];

    public const ACTIVITIES = [
        // domain, name, icon, kind, points, unit_label, per_unit, verification
        ['ibadah', 'Solat Subuh', '🌅', 'scheduled', 10, null, false, 'self'],
        ['ibadah', 'Solat Zuhur', '☀️', 'scheduled', 10, null, false, 'self'],
        ['ibadah', 'Solat Asar', '🌤️', 'scheduled', 10, null, false, 'self'],
        ['ibadah', 'Solat Maghrib', '🌇', 'scheduled', 10, null, false, 'self'],
        ['ibadah', 'Solat Isyak', '🌙', 'scheduled', 10, null, false, 'self'],
        ['ibadah', 'Solat berjemaah', '🤲', 'repeatable', 5, null, false, 'self'],
        ['ibadah', 'Zikir pagi dan petang', '📿', 'scheduled', 5, null, false, 'self'],
        ['quran', 'Membaca al-Quran', '📖', 'scheduled', 5, 'halaman', true, 'self'],
        ['quran', 'Menghafaz al-Quran', '🧠', 'scheduled', 5, 'ayat', true, 'approval'],
        ['quran', 'Murajaah hafazan', '🔁', 'scheduled', 5, null, false, 'self'],
        ['akhlak', 'Bercakap benar dan sopan', '💬', 'scheduled', 5, null, false, 'self'],
        ['akhlak', 'Menyalami ibu bapa', '🤝', 'scheduled', 5, null, false, 'self'],
        ['ilmu', 'Membaca buku', '📚', 'repeatable', 10, '20 minit', true, 'self'],
        ['ilmu', 'Mengulang kaji / kerja sekolah', '✏️', 'scheduled', 10, null, false, 'approval'],
        ['tanggungjawab', 'Mengemas tempat tidur', '🛏️', 'scheduled', 5, null, false, 'self'],
        ['tanggungjawab', 'Membantu ibu bapa', '🧺', 'repeatable', 10, 'tugasan', true, 'approval'],
        ['kebersihan', 'Mandi dan berpakaian kemas', '🚿', 'scheduled', 5, null, false, 'self'],
        ['kebersihan', 'Memberus gigi sebelum tidur', '🪥', 'scheduled', 5, null, false, 'self'],
        ['kesihatan', 'Bersukan', '🏃', 'repeatable', 10, '30 minit', true, 'self'],
        ['kesihatan', 'Tidur awal', '😴', 'scheduled', 5, null, false, 'parent'],
        ['kebajikan', 'Bersedekah', '💝', 'repeatable', 10, null, false, 'self'],
        ['kebajikan', 'Membantu orang lain', '🫶', 'repeatable', 10, null, false, 'approval'],
        ['digital', 'Mematuhi had masa peranti', '📵', 'scheduled', 10, null, false, 'parent'],
        ['ilmu', 'Menghafal perkataan baharu', '🔤', 'scheduled', 2, 'perkataan', true, 'self'],
    ];

    /** Borang khas & gambar bukti: nama amalan => [form_type, photo_mode]. Selain ini: umum, tanpa gambar. */
    public const FORMS = [
        'Membaca al-Quran' => ['quran', 'off'],
        'Menghafaz al-Quran' => ['quran', 'off'],
        'Murajaah hafazan' => ['quran', 'off'],
        'Membaca buku' => ['reading', 'off'],
        'Mengulang kaji / kerja sekolah' => ['study', 'off'],
        'Menghafal perkataan baharu' => ['vocab', 'off'],
        'Mengemas tempat tidur' => ['general', 'optional'],
        'Membantu ibu bapa' => ['general', 'optional'],
        'Membantu orang lain' => ['general', 'optional'],
        'Bersukan' => ['general', 'optional'],
    ];

    public function run(): void
    {
        $now = now();
        $ids = [];
        foreach (self::DOMAINS as $i => [$code, $name, $icon, $color, $weight]) {
            $existing = DB::table('domains')->whereNull('family_id')->where('code', $code)->value('id');
            $data = ['name' => $name, 'icon' => $icon, 'color' => $color, 'weight' => $weight, 'sort_order' => $i + 1, 'updated_at' => $now];
            if ($existing) {
                DB::table('domains')->where('id', $existing)->update($data);
                $ids[$code] = $existing;
            } else {
                $ids[$code] = DB::table('domains')->insertGetId($data + ['family_id' => null, 'code' => $code, 'created_at' => $now]);
            }
        }
        foreach (self::ACTIVITIES as $i => [$domain, $name, $icon, $kind, $points, $unit, $perUnit, $verification]) {
            $exists = DB::table('activities')->whereNull('family_id')->where('name', $name)->exists();
            if ($exists) {
                continue;
            }
            DB::table('activities')->insert([
                'family_id' => null, 'domain_id' => $ids[$domain], 'name' => $name, 'icon' => $icon, 'kind' => $kind,
                'points' => $points, 'unit_label' => $unit, 'per_unit' => $perUnit, 'verification' => $verification,
                'form_type' => self::FORMS[$name][0] ?? 'general', 'photo_mode' => self::FORMS[$name][1] ?? 'off',
                'sort_order' => ($i + 1) * 10, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        foreach (['allow_registration' => '1'] as $k => $v) {
            if (!DB::table('settings')->whereNull('family_id')->where('skey', $k)->exists()) {
                DB::table('settings')->insert(['family_id' => null, 'skey' => $k, 'svalue' => $v, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }
}
